# Existing ERP ("Sors ERP") — Read-only Assessment

> Observed 14 Nov 2026 at `erp.techdiversitybd.com`, logged in as a full-access user, **read-only** (page views and GET requests for page data; no forms submitted, nothing changed).
> Built by an outside vendor. Purpose: reference for an internship project that re-implements and improves the feature set **with original code** — no vendor code, UI assets or branding copied.

## 1. Platform

| Aspect | Finding |
|---|---|
| Stack | Laravel + Inertia.js + Vue 3 (Vite build), behind Cloudflare |
| Tenancy | Multi-tenant SaaS; Techdiversity is tenant #1 ("Tenant Admin" role, tenant impersonation support) |
| Localization | BDT ৳, lakh formatting (1,00,000.00), Asia/Dhaka, Mushak VAT forms in Bangla + English |
| Branches | Corporate Branch, Flagship Store, RMA service center, SD Uttara Office, Uttara (5); 4 warehouses; 3 POS outlets, 5 counters |
| Storefront | Headless: "Frontend Control" module + `/api/v1/*` feeds a new site at `techdiversity-cvd.pages.dev` (WooCommerce site still live) |
| Size | 35 permission modules, ~344 screens, 2,060 permissions |
| Live data (approx.) | 2,180 items · 25,048 customers · 19,445 direct invoices · 6,662 serial numbers · 41 sales orders · 37 website orders · 63 POS sessions · 35 RMA requests · 8 HRM employees · 23 users |

The invoice and customer volumes look like historical data from the "Data Migration → Historical Import" tool (14 steps). The order, website-order and HRM counts suggest those modules are lightly used so far.

## 2. Modules and notable features

| Module | Highlights |
|---|---|
| Item | Variants, brands, attribute sets, specification/shipping/Q&A templates, promotions, packages, units, barcode templates, AI item builder, competitor **Price Watch**; flags: POS/e-commerce availability, serialized, track inventory, returnable |
| Customer | Customer types (Corporate, Retail, Reviewer, Social Media, TD Director, TD Employee, Website, Wholesale), loyalty, credit limit/balance, **phone_normalized**, BIN, VAT registration type, Mushak flag |
| Inventory | Warehouses + bins, stock operations (transfers between branches/warehouses: requested → approved → shipped → received), adjustments, valuation, auto replenishment, serials, batch/expiry, aging, stock verification |
| POS | Outlets, counters, check-in, sessions, end-of-day with cash/card/mobile split and variance, Z-reports, held bills, layaways, shift and cash handovers, customer display |
| Sale | Direct invoice (COD flag, coupon/referral/loyalty discounts, journal link, multi-currency), quotation, order (with marketing attribution: channel, campaign, referrer, landing page), delivery challan, returns/refunds/store credit, instalment plans, invoice templates |
| Purchase | Suppliers, requisition, PO, receipt, bills, returns, supplier credit, refunds |
| Accounting | Chart of accounts, journals (recurring), periods + period lock, cost centers, multi-currency, account mapping, aged AR/AP, bank reconciliation, cheques, statements, budgets (alert threshold), tax, **Mushak 6.1–6.10 and 9.1**, MFS providers, payment gateways |
| HRM | Recruitment, onboarding, performance, training, attendance (biometric devices, WFH, overtime), leave with approval workflow, payroll (tax slabs, salary advances), disciplinary actions |
| RMA | Requests (return/exchange/repair/refund), warranty validation, workflow stages, technicians, support- and manager-level approvals, RMA stock buckets (pending inspection … scrap), vendor claims, warranty types |
| Pricing | Price tiers by customer type, item pricing, history, bulk updates |
| Expense | Branch expenses (110 categories), approval workflows (amount ranges, levels, timeout, delegation) |
| Product Booking | Reservations: hold / layaway / special order / backorder with deposits |
| Courier | Couriers (Steadfast configured), shipments with 10 statuses, pickups, payments — no shipments recorded yet |
| Marketing | Campaigns (email/SMS/push/social), flash sales, loyalty points, abandoned carts |
| Frontend Control | Pages, homepage sections, banners, blog, online products, reviews, **pre-orders with deposits**, financing & EMI, **PC/keyboard builders**, website orders, delivery, wishlists, API docs |
| Other | Reports (13 categories, builder, scheduler, AI reports), BI widgets/KPIs, SMS (templates, triggers), social inbox, assets, files, notification rules (22 events → roles/users/branches), activity & security log, webhooks, integrations catalog (QuickBooks, Stripe, Slack, Google Workspace, Shopify, GA4, Meta Ads, OpenAI, Anthropic, Zapier) |

## 3. Strengths to keep

- Wide functional coverage and real Bangladesh localization (Mushak, MFS, lakh formatting, BIN, VAT registration types).
- Serial numbers linked to purchase document, supplier, sale, warehouse and warranty expiry — a solid base for RMA.
- Role builder is a module × screen × action matrix with extras (approve, export, convert, cancel), 9 job templates and an "Employee self-service" add-on.
- Marketing attribution on orders (channel, campaign, landing page).
- Configurable expense approval workflows; notification rules routed by role, user and branch.

## 4. Weaknesses and improvement opportunities

| # | Area | Observation | Improvement for the new system |
|---|---|---|---|
| W1 | Data-level access | Permissions have a `data_scope` column, but every Manager permission is `all` and the role builder doesn't expose scope; only a per-user branch filter exists | Real own/department/branch/all scopes on each permission (spec §8) |
| W2 | Over-privilege | Sales, Website Executive, CXO and Finance roles have ~1,455–1,460 of 2,060 permissions; the "over-privileged" check reports none | Least-privilege templates, SoD rules, quarterly access review |
| W3 | Role hygiene | Test roles (`ZZTACL… Viewer`) live in production; 3 "default" roles including Finance; typos ("ececutive", "Depertment") | Protected role lifecycle, a single default "Employee" base role |
| W4 | Permission naming | Mixed conventions: `view_customers`, `chart-of-accounts.read`, `sale_return_view`, `hrm.x.view` | One `module.resource.action` convention, generated from code |
| W5 | Authentication | 0 of 15 users checked have 2FA; no last-login recorded for any of them | Mandatory MFA for privileged roles; login tracking |
| W6 | Approvals | Separate mechanisms per module (expense workflows, leave workflow, RMA support/manager approval, "Approval Limits" — currently empty) | One approval engine for all request types (spec §9) |
| W7 | Collaboration | No task or project management; no inter-department request intake | Task engine + department boards (spec FR-TSK) |
| W8 | Website operations | Frontend Control manages content, but there's no bug, deployment or downtime tracking | Website ops module (spec FR-WEB) |
| W9 | Marketing depth | Campaigns lack a content calendar, influencer tracking, budget requests to Finance and ROI from spend | Spec FR-MKT |
| W10 | Integration secrets | The integrations screen sends a `secrets` field to the browser (current values are 4–5-character placeholders) | Secrets never leave the server; write-only fields |
| W11 | Breadth vs depth | ~344 screens but many modules look lightly used (courier 0 shipments, 1 campaign, 8 employees) | Fewer, deeper workflows; usability first |
| W12 | Sales order path | 41 orders vs 19k direct invoices — order → fulfillment flow likely bypassed | A clear order → pick/pack → ship → invoice flow (spec FR-SAL) |

*These are first-pass observations from screen data, not code; confirm each before relying on it.*
