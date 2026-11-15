# TD ERP — baseline

A re-implementation of the core of an existing ERP (access control, item catalog, inventory) built with
**Laravel 12 + Inertia 2 + Vue 3 (TypeScript) + PostgreSQL**, running in Docker.
All code is original and all data is synthetic.

This is the **baseline (v0)**: it reproduces how the existing system behaves — *including its weaknesses* — so each
improvement can be built as a separate change and compared in the report. See
[project_spec.md](project_spec.md) (plan), [existing_erp_assessment.md](existing_erp_assessment.md) (what was observed),
and [docs/enterprise_vision_spec.md](docs/enterprise_vision_spec.md) (long-term vision).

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

After changing frontend code, rebuild with the `npm run build` command above. For hot reload use
`docker compose --profile dev up vite` (can be heavy in the browser on Windows).

## Test it

```bash
docker compose exec app php artisan test        # uses the separate `erp_test` database
docker compose run --rm vite npx vue-tsc --noEmit   # TypeScript check
```

## What the baseline contains

| Area | Screens |
|---|---|
| ACL | Role management (module × screen × action matrix), user management, audit log |
| Item | Categories, brands, items with variants |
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
