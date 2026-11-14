# TD ERP — Internship Project Specification

| | |
|---|---|
| **Project** | A focused re-implementation of the core of Tech Diversity's outsourced ERP (Sors ERP), with stronger access control, approvals and inventory integrity |
| **Builder** | One developer, working daily |
| **Duration** | 4 weeks |
| **Stack** | Laravel + Inertia.js + Vue 3 (TypeScript) + PostgreSQL, run with Docker |
| **Data** | Synthetic seed data only — no company data |
| **Deployment** | Local Docker first; then a public demo on a free hosting tier |
| **Assessed by** | Written report (this spec feeds it directly) |
| **Related docs** | [existing_erp_assessment.md](existing_erp_assessment.md) — what Sors ERP does and where it falls short · [docs/enterprise_vision_spec.md](docs/enterprise_vision_spec.md) — the full company-wide ERP vision (future work) |

> **Ground rules:** all code is original — no vendor code, UI assets or branding copied. The demo uses a neutral product name and fake data. Supervisor permission to build this project has been given.

---

## 1. Goal

Build a working, well-tested ERP core that does fewer things than Sors ERP but does them **properly**, and show it with measurable comparisons in the report.

**One-sentence pitch:** *A multi-branch inventory system where every stock change is traceable, every sensitive action needs the right person's approval, and every user sees only the data their role and scope allow.*

### 1.1 Improvements over Sors ERP (the report's core argument)

| # | Weakness found in Sors ERP | What this project does instead | How it is demonstrated |
|---|---|---|---|
| I-1 | Permissions have a `data_scope` field that is always "all" and can't be set in the UI | Each role permission has a real scope: **own · department · branch · all**, enforced in queries | Automated tests: a branch user can't list or open another branch's records |
| I-2 | Several roles hold ~70% of all permissions; the over-privilege check reports nothing | Least-privilege role templates + an "over-privileged role" report + segregation-of-duties rules | Report screenshot + test that blocks a forbidden permission combination |
| I-3 | Inconsistent permission names (`view_customers`, `chart-of-accounts.read`, …) | One convention, `module.resource.action`, generated from a single registry in code | Registry file + a test that every route declares a registered permission |
| I-4 | No user has two-factor login enabled | TOTP two-factor login, **mandatory** for admin and approver roles | Demo: an admin is forced through MFA setup |
| I-5 | Four separate approval mechanisms (expense, leave, RMA, approval limits) | **One approval engine** with configurable multi-step policies, amount thresholds, SLAs and "no self-approval" | The same engine approves stock adjustments and transfers; tests for routing rules |
| I-6 | Stock quantities can be adjusted per operation; history is spread out | **Append-only stock ledger**: quantities change only through posted documents; nightly integrity check | Test: ledger sum always equals stock level; posted movements can't be edited |
| I-7 | No task management or inter-department requests | Simple task engine (assign, due date, status, comments) linked to records | Demo: a transfer discrepancy creates a follow-up task |
| I-8 | Integration screen sends a `secrets` field to the browser | Secrets are write-only and never serialized to the client | Test asserting no secret appears in any page payload |
| I-9 | ~344 screens; many modules barely used | ~25 screens with complete, usable workflows | Usability walkthrough in the report |

---

## 2. Scope

### 2.1 In scope (MoSCoW)

| Priority | Feature |
|---|---|
| **Must** | Login, logout, password reset, TOTP two-factor login |
| **Must** | Organization: branches, departments, stock locations (warehouse, showroom, defective, in-transit), employees linked to users |
| **Must** | RBAC: roles, permission registry, scoped role permissions (own/department/branch/all), user role assignments per branch, admin UI, permission preview ("what can this user do?") |
| **Must** | Audit log: append-only record of logins, permission changes, approvals and every stock posting |
| **Must** | Catalog: brands, categories, products, variants (SKUs), barcodes |
| **Must** | Inventory: stock ledger, stock levels per location, opening stock and goods receipts, transfers (request → approve → dispatch → receive), adjustments with reason and approval |
| **Must** | Approval engine: policies by request type and amount, sequential steps, approve/reject/return, no self-approval, history |
| **Must** | Dashboard per role; synthetic seed data; Docker setup; automated tests |
| **Should** | Serial numbers (capture on receipt, track through transfers) |
| **Should** | Stock counts with variance approval |
| **Should** | In-app notifications (approval needed, approved/rejected, low stock) |
| **Should** | Simple tasks linked to records |
| **Should** | Reports: stock on hand, movement history, valuation (moving average), Excel export |
| **Could** | Barcode label printing (PDF), approval delegation, email notifications, SLA reminders |
| **Won't (future work)** | Sales/POS, purchasing, finance, RMA, HR, website sync, multi-tenancy — see the enterprise vision spec |

### 2.2 Cut rule

If the project falls behind, drop **Could** items first, then **Should** items from the bottom of the list up. **Must** items are never traded for new features.

---

## 3. Users and roles (demo seed)

| Role | Scope | Can |
|---|---|---|
| Super Admin | All | Configure users, roles, policies; view audit log. MFA required |
| Director | All | View everything; final approval for high-value adjustments. MFA required |
| Branch Manager | Own branch | Approve transfers and adjustments for their branch; view branch stock and reports. MFA required |
| Warehouse Staff | Assigned locations | Receive stock, dispatch and receive transfers, request adjustments, do counts |
| Sales Viewer | Own branch | Look up stock availability (quantities only, no cost) |
| Auditor | All, read-only | Read stock, ledger and audit log; export |

Seeded data: 3 branches, 6 locations, 6 departments, ~12 users (one per role per branch where relevant), ~40 brands, ~200 products / ~500 SKUs with realistic tech-retail names and prices in BDT, plus opening stock and a few weeks of movements.

**Segregation-of-duties rules enforced:** nobody approves their own request · the person who counts stock can't approve the count variance · a user can't grant roles to themselves.

---

## 4. Key workflows

**Stock transfer**

```mermaid
flowchart LR
  A["Branch requests transfer"] --> B{"Source manager approves?"}
  B -->|no| Z["Rejected with reason"]
  B -->|yes| C["Warehouse dispatches<br/>stock moves to In-Transit"]
  C --> D["Destination receives"]
  D --> E{"Quantity matches?"}
  E -->|yes| F["Closed"]
  E -->|no| G["Closed with variance<br/>task created for follow-up"]
```

**Stock adjustment (uses the approval engine)**

```mermaid
flowchart LR
  A["Staff records adjustment<br/>reason · photo"] --> B{"Branch manager"}
  B -->|reject| Z["Rejected"]
  B -->|approve| C{"Value above threshold?"}
  C -->|no| P["Posted to ledger"]
  C -->|yes| D{"Director"}
  D -->|approve| P
  D -->|reject| Z
```

Default policy (configurable in the UI): adjustments up to BDT 10,000 need the branch manager; above that, the Director as well.

---

## 5. Architecture

- **One Laravel application** organized into modules: `Platform` (auth, RBAC, audit), `Organization`, `Workflow` (approvals, tasks, notifications), `Catalog`, `Inventory`. Modules talk through service classes and events, not each other's models.
- **Inertia + Vue 3 (TypeScript)** pages; a component library for tables and forms (PrimeVue or shadcn-vue — pick in week 1).
- **PostgreSQL** for constraints (CHECK, partial unique indexes, deferred triggers) and **Redis** optional (queue/cache; the database queue is fine for the demo).
- **Authorization in the backend only:** every route declares a permission; data scope is applied as a query scope; the Vue app gets a permission list only to hide buttons.
- **Stock posting service:** locks the stock-level row, writes the ledger movement and updates the level in one transaction; refuses negative stock.
- **Packages (to confirm in week 1):** Laravel's Vue starter kit (auth), Laravel Fortify (TOTP 2FA), spatie/laravel-permission for role/permission storage **extended** with a `data_scope` on the role–permission link, Pest for tests, Laravel Pint and Larastan for code quality.

---

## 6. Data model

A subset of the enterprise schema (full DDL in `docs/enterprise_vision_spec.md` §15.4).

| Area | Tables |
|---|---|
| Organization | `branches`, `departments`, `stock_locations`, `employees`, `users` |
| Access | `roles`, `permissions`, `role_has_permissions` (+ `data_scope`), `model_has_roles` (+ branch scope), `audit_logs` |
| Workflow | `approval_policies`, `approval_policy_steps`, `approval_requests`, `approval_actions`, `tasks`, `task_comments`, `notifications` |
| Catalog | `brands`, `categories`, `products`, `product_variants`, `product_barcodes` |
| Inventory | `stock_movements` (append-only), `stock_levels`, `goods_receipts` + lines, `stock_transfers` + lines, `stock_adjustments` + lines, `stock_counts` + lines, `serial_numbers`, `variant_costs` |

Integrity rules: quantities change only via `stock_movements`; posted documents are immutable; `CHECK (qty_on_hand >= 0)`; unique SKU and barcode; transfer source ≠ destination; approval actor ≠ requester (trigger).

---

## 7. Four-week plan

Assumes daily work, ~6 days a week. Each week ends with a working, committed increment and the matching report notes.

| Week | Build | Done when | Report work |
|---|---|---|---|
| **1 — Foundation** | Repo, Docker (Laravel Sail or compose), PostgreSQL, CI with tests; auth + TOTP 2FA; organization masters; permission registry; roles with data scopes; admin UI; audit log | A Branch Manager logs in with 2FA and sees only their branch's data in a test listing | Ch. 1 Introduction · Ch. 2 Analysis of Sors ERP (from the assessment) |
| **2 — Catalog and stock** | Brands, categories, products, variants, barcodes; stock locations; posting service and ledger; opening stock and goods receipts; stock levels and availability lookup; serial numbers (Should) | Receiving 10 units creates ledger rows and correct stock levels; editing a posted movement is impossible | Ch. 3 Requirements (from §1–§3) |
| **3 — Workflows** | Approval engine + policy UI; adjustments and transfers through approvals; stock counts (Should); notifications and tasks (Should); role dashboards | A high-value adjustment routes Branch Manager → Director; self-approval is blocked | Ch. 4 Design (architecture, data model, RBAC, approval engine) |
| **4 — Quality and delivery** | Seed data; reports and Excel export (Should); integrity check command; test hardening; security pass (no secrets in payloads, rate limits); README; deploy demo | All Must tests green; demo runs from one `docker compose up`; public demo online | Ch. 5 Implementation · Ch. 6 Testing · Ch. 7 Evaluation vs Sors ERP · Ch. 8 Conclusion and future work |

**Buffer:** the last 2 days of week 4 are reserved for fixes and the report — don't plan features into them.

---

## 8. Testing

| Type | What |
|---|---|
| Authorization matrix | Every route × every seeded role → expected allow/deny |
| Data scope | Users only ever see their own branch/location/records according to scope |
| Ledger invariants | Sum of movements = stock level for every SKU and location; no negative stock; posted rows immutable |
| Approval engine | Routing by amount, no self-approval, reject needs a reason, re-approval when the amount changes |
| Security | 2FA enforcement for privileged roles, login throttling, no secrets in Inertia props, CSRF |
| Feature/E2E | Receive → transfer → receive with variance → task; adjustment approval chain |

Target: all Must features covered by Pest feature tests; the report quotes test counts and coverage.

---

## 9. Demo deployment (after local)

- The app is a single Docker image + PostgreSQL. Free options that run Docker images or PHP apps, plus a free managed PostgreSQL, exist (e.g. Render, Koyeb, Fly.io, Neon, Supabase). Free tiers change often — confirm limits (sleeping instances, database expiry) at deploy time.
- **Demo safety:** synthetic data only; one-click demo accounts per role shown on the login page; a scheduled job resets the database nightly; 2FA can be pre-enrolled for demo admin accounts with a shared demo TOTP secret documented for testers.
- Use a neutral product name, not Tech Diversity's or the vendor's branding.

---

## 10. Report outline

1. **Introduction** — context, problem, objectives, scope.
2. **Analysis of the existing system** — Sors ERP modules, strengths, weaknesses W1–W12 (from the assessment).
3. **Requirements** — users and roles, functional (§2), non-functional (security, integrity, performance).
4. **Design** — architecture, data model and ERD, RBAC with data scopes, approval engine, stock ledger.
5. **Implementation** — key code decisions, screenshots of main workflows.
6. **Testing** — strategy, results, coverage.
7. **Evaluation** — improvement table I-1…I-9 with evidence; limitations.
8. **Conclusion and future work** — the enterprise roadmap (sales/POS, finance, RMA, website sync).

---

## 11. Open questions

| # | Question | Default if unanswered |
|---|---|---|
| O-1 | How experienced are you with Laravel, Vue and Docker? (Affects whether week 1 needs extra setup time.) | Some experience |
| O-2 | Start date and submission deadline? | Start now, 4 weeks |
| O-3 | If you finish early, which next: serial numbers and counts polish, or a small Sales module (invoice that deducts stock)? | Polish first |
| O-4 | PrimeVue or shadcn-vue for the UI? | PrimeVue (richer data tables) |
