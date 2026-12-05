# TD ERP: Item module with Item Quality

A re-implementation of the core of an existing ERP ("Sors ERP"), built with
**Laravel 12 + Inertia 2 + Vue 3 (TypeScript) + PostgreSQL**, running in Docker. All code is original.

The internship report focuses on the **Item module**. It has two parts:

1. **Baseline.** The module reproduces how Sors behaves, *including its weaknesses* (৳0 items can go live, there is no review step, and so on). Tests pin those weaknesses, so the comparison is fair.
2. **Item Quality.** A port of CQARS: editable rules, a stored quality score, an issue lifecycle, duplicate detection, a review workflow with a second approver and a publish gate, reasons and approval for price changes, and shared counts. Set `QUALITY_PUBLISH_GATE=false` to switch back to Sors behaviour.

**Data:** the demo seed uses the shop's real brand list and 20 real keyboard and mouse listings (names and prices). All other products, and all evaluation data, are invented.

Documentation index: [docs/README.md](docs/README.md). Current status: [docs/HANDOFF.md](docs/HANDOFF.md). Report: [report/](report/).

## Project structure

```
app/
  Quality/            Item Quality: Validator, ItemSnapshot, Scorer, QualityChecker, IssueService,
                      DuplicateFinder, ReviewWorkflow, PriceChangeGate, QualityReport
  Evaluation/         SyntheticCatalog: defect / decoy / blind-spot generator for quality:evaluate
  Services/           ApprovalService, StockService, InvoiceService, ReceivingService
  Support/            ModuleRegistry (permissions), CatalogCounts (shared counts), ItemOptions
  Http/Controllers/Modules/<Module>/   thin controllers per ERP module (Item, Inventory, Sale, ...)
  Console/Commands/   quality:check, quality:evaluate, stock:verify
  Models/             Eloquent models
config/quality.php    publish gate switch, price-approval percentage
database/
  migrations/         schema, dated in build order
  seeders/            ACL, catalogue and inventory, sales and purchasing, default quality rules
resources/js/pages/   Vue pages, one folder per module (item/, inventory/, ...)
routes/               web.php (screens), console.php (nightly quality:check at 02:00)
tests/
  Feature/Baseline/   baseline behaviour, including pinned Sors weaknesses
  Feature/Quality/    Item Quality features through HTTP
  Unit/Quality/       Validator rule types
docs/                 design notes, requirements, evaluation results (see docs/README.md)
report/               LaTeX internship report
docker/, docker-compose.yml   local environment
```

## Item Quality commands

```bash
docker compose exec app php artisan quality:check                 # re-check every item (also runs nightly)
docker compose exec -T app php artisan quality:evaluate --seed=2026   # evaluation; rolled back, changes nothing
```

## Run it

Requires Docker Desktop.

```bash
docker compose up -d --build                         # app (:8000), queue worker, PostgreSQL
docker compose exec app php artisan migrate:fresh --seed
docker compose run --rm vite sh -c "npm install && npm run build"   # compile the frontend once
```

Open http://localhost:8000 and sign in with a demo account (password for all: `password`):

| Email | Role | Scope |
|---|---|---|
| admin@demo.test | Administrator (full access) | all branches |
| manager@demo.test | Manager | Head Office |
| manager.fs@demo.test / manager.ut@demo.test | Manager | Flagship / Uttara |
| warehouse.fs@demo.test / warehouse.ut@demo.test | Warehouse Staff | Flagship / Uttara |
| staff.fs@demo.test | Staff (view only) | Flagship |
| supervisor.fs@demo.test | Sales Supervisor (approves returns up to ৳20,000) | Flagship |
| cashier.fs@demo.test / cashier.ut@demo.test | Cashier (POS only) | Flagship / Uttara |
| purchasing@demo.test | Purchasing | Head Office |
| moderator@demo.test | Website Moderator (publishes own items without a second approver) | Head Office |

After changing frontend code, rebuild with the `npm run build` command above. For hot reload use
`docker compose --profile dev up vite` (can be heavy in the browser on Windows).

## Test it

```bash
docker compose exec app php artisan test        # uses the separate `erp_test` database
docker compose run --rm vite npx vue-tsc --noEmit   # TypeScript check
```

## What the application contains

| Area | Screens |
|---|---|
| ACL | Role management (module × screen × action matrix), user management, audit log |
| Item | Categories, brands, units, attribute sets, specification templates, items (content, images, specs, variants, history) |
| Item Quality | Quality rules, quality issues queue, review and publish on the item page, price-change approvals, quality dashboard with CSV export |
| Inventory | Stock summary, warehouses, stock adjustments, transfers (request → approve → ship → receive), serial numbers, stock ledger |
| Customer | Customers (credit limit, balance, +880 phone matching, purchase history), customer types |
| Sale | Invoices (take stock out, partial payments, credit limit, cancel), returns & refunds (request → approve restocks) |
| Purchase | Suppliers, requisitions, purchase orders (draft → approved → received), goods receipts (add stock, partial allowed) |
| POS | Outlets, counters, cash sessions (open / close with variance), terminal (scan, split payments), end-of-day report |

Permissions are `module.screen.action` slugs generated from [app/Support/ModuleRegistry.php](app/Support/ModuleRegistry.php)
and enforced on the server by the `permission` middleware on every route.

## Known baseline weaknesses (to be fixed one by one)

Each is pinned by a test named `test_baseline_*` in `tests/Feature/Baseline/`; flip the assertion when you fix it.

| ID | Weakness | Improvement |
|---|---|---|
| ~~W1~~ | ~~Permissions have a `data_scope` that is always `all`~~ | **Fixed (I-1)**: own / branch / all scope per role grant, see [docs/improvements/I-1-data-scopes.md](docs/improvements/I-1-data-scopes.md) |
| W5 | No two-factor login | TOTP, mandatory for privileged roles |
| W6 | A requester can approve their own transfer; no approval engine | **Partly fixed (I-3)**: engine built and applied to sale returns; transfers and purchase orders not yet wired, see [docs/improvements/I-3-approvals.md](docs/improvements/I-3-approvals.md) |
| ~~W-ledger~~ | ~~Stock is a mutable quantity row; no movement history~~ | **Fixed (I-2)**: append-only ledger + `php artisan stock:verify`, see [docs/improvements/I-2-stock-ledger.md](docs/improvements/I-2-stock-ledger.md) |
| W2 | Over-privilege is not detected | Least-privilege report and templates |
| W6b | Returns and purchase orders can be approved by the person who raised them | **Returns fixed (I-3)**; purchase orders still open |
| W7 | Invoices and receipts change stock directly, no serial numbers captured at sale or receipt | Ledger postings and serial capture |
