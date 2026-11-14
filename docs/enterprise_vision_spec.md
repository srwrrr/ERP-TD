# Tech Diversity ERP — Project Specification

| | |
|---|---|
| **Project** | Integrated Enterprise Resource Planning (ERP) system |
| **Company** | Tech Diversity Ltd · [techdiversitybd.com](https://techdiversitybd.com/) · Dhaka, Bangladesh |
| **Version** | 0.1 — draft for management review (not yet a requirements baseline) |
| **Date** | 14 November 2026 |
| **Audience** | Directors and management, department heads, the ERP product owner and development team |
| **Next step** | Management answers §26 → revision to v0.2 (requirements baseline) → detailed database and UX design → development |

> **Status: planning only — no code has been written.** Statements marked ✔ were observed on the live website on 14 Nov 2026. Everything marked **A-nn** is an assumption to be confirmed. All monetary thresholds are illustrative placeholders until management sets them (Q-39).

### How to read this document

| Marker | Meaning |
|---|---|
| ✔ | Observed on the live website or its public REST index (14 Nov 2026) |
| **A-nn** | Working assumption — not confirmed; please correct (§2.8) |
| **Q-nn** | Question for management (§26). ★ = needed before design can be finalized |
| **D-nn** | Decision required, with a recommendation (§25) |
| **Ph1 … Ph5** | Delivery phase (§20). **MVP = Phase 1 + Phase 2** |
| **Future** | Valuable, but deliberately outside the planned phases |

### Deliverables index

| # | Requested deliverable | Section |
|---|---|---|
| 1 | Business Requirements Document (BRD) | §2, §3, §4, §5 |
| 2 | Functional Requirements Specification (FRS) | §11 |
| 3 | Non-Functional Requirements | §12 |
| 4 | Complete ERP module breakdown | §6 |
| 5 | Department-wise feature breakdown | §4.2 |
| 6 | User roles and permissions matrix | §8.6 |
| 7 | Approval workflow diagrams | §9.3 |
| 8 | System architecture diagram | §14.1 |
| 9 | Database ER diagrams | §15.2 |
| 10 | Preliminary database schema | §15.3, §15.4 |
| 11 | Navigation and sitemap | §18 |
| 12 | Dashboard layouts by role | §19 |
| 13 | Integration architecture | §16 |
| 14 | Security architecture | §17 |
| 15 | Development roadmap | §20 |
| 16 | MVP feature list | §21 |
| 17 | Testing strategy | §22 |
| 18 | Deployment and maintenance plan | §23 |

### Contents

- Part A — Discovery and business requirements
  - [1. Executive summary](#1-executive-summary)
  - [2. Understanding of the business](#2-understanding-of-the-business)
  - [3. Business requirements (BRD)](#3-business-requirements-brd)
  - [4. Departments and responsibilities](#4-departments-and-responsibilities)
  - [5. Gaps and missing processes](#5-gaps-and-missing-processes)
- Part B — Solution design
  - [6. ERP module structure](#6-erp-module-structure)
  - [7. How modules communicate](#7-how-modules-communicate)
  - [8. Roles and permissions (RBAC)](#8-roles-and-permissions-rbac)
  - [9. Workflow and approval engine](#9-workflow-and-approval-engine)
  - [10. Notifications and communication](#10-notifications-and-communication)
  - [11. Functional requirements (FRS)](#11-functional-requirements-frs)
  - [12. Non-functional requirements (NFR)](#12-non-functional-requirements-nfr)
- Part C — Technical architecture
  - [13. Architecture decisions](#13-architecture-decisions)
  - [14. System architecture](#14-system-architecture)
  - [15. Data architecture and schema](#15-data-architecture-and-schema)
  - [16. Integration architecture](#16-integration-architecture)
  - [17. Security architecture](#17-security-architecture)
- Part D — User experience
  - [18. Navigation and sitemap](#18-navigation-and-sitemap)
  - [19. Dashboards by role](#19-dashboards-by-role)
- Part E — Delivery
  - [20. Development roadmap](#20-development-roadmap)
  - [21. MVP feature list](#21-mvp-feature-list)
  - [22. Testing strategy](#22-testing-strategy)
  - [23. Deployment and maintenance](#23-deployment-and-maintenance)
  - [24. Risks and bottlenecks](#24-risks-and-bottlenecks)
- Part F — Decisions and questions
  - [25. Decisions required](#25-decisions-required)
  - [26. Questions for management](#26-questions-for-management)
  - [27. Next steps](#27-next-steps)
- [Appendix A. Glossary](#appendix-a-glossary)
- [Appendix B. Research evidence and sources](#appendix-b-research-evidence-and-sources)

---

# Part A — Discovery and business requirements

## 1. Executive summary

**What we are building.** One integrated ERP for Tech Diversity Ltd — a Dhaka-based retailer, online store, importer and brand distributor of computer hardware and gaming accessories. It covers inventory, procurement and imports, sales (retail, online, wholesale), finance, warranty/RMA, customer support, marketing, website operations, HR and internal collaboration, and connects to the existing WooCommerce website.

**What we learned from the website and public sources**

- **Tech Diversity is more than a shop.** It has two retail branches (Multiplan Center, Uttara), a corporate office handling **wholesale and online orders**, a **dedicated RMA service center**, and it states that it is the **official Ajazz distributor in Bangladesh**. The ERP therefore needs dealer (B2B) and distributor-level warranty flows, not just a point-of-sale.
- **The catalogue is deep and fast-moving:** about 50 brands of keyboards, mice, headsets, gamepads, PC components, laptops and monitors, mostly as **variants** (colours, switch types), plus **bundles** ("Combo Packs") and **build-to-order** offerings (Desktop builds, "Keyboard Builder").
- **The website runs WordPress 7.0.3 + WooCommerce** behind Cloudflare, with the WooCommerce REST API and webhooks available. **Stock, price and order synchronization is feasible from day one** once API keys are issued. Pre-orders run as WooCommerce backorders with a deposits plugin; SSLCommerz and an EMI calculator are present.
- **Bangladesh specifics shape the design:** Mushak VAT documents, TDS/VDS withholding, LC/TT imports with landed cost, cash-on-delivery through couriers with remittance reconciliation, bKash/Nagad, phone-number-first customers, a July–June fiscal year, and the Personal Data Protection Ordinance 2025.

**Key recommendations**

1. **Modular monolith, not microservices** — one deployable application with strictly separated modules and one PostgreSQL database (§13).
2. **Stack:** Laravel (PHP) JSON API + React/TypeScript single-page app + PostgreSQL + Redis, containerized, behind Cloudflare (§13.3). Chosen for fit with the in-house WordPress/PHP skills (A-09), Bangladesh's hiring pool and batteries-included tooling.
3. **The ERP is the system of record** for SKUs, prices, stock, customers, orders and invoices; **WooCommerce stays the storefront** and owns web content (descriptions, images, SEO) (§16).
4. **Integrity by design:** an immutable stock ledger with serial-number tracking, and a real double-entry general ledger posted automatically from operational documents (§15).
5. **Access = permission × data scope × field masking × segregation of duties**, configurable by the Super Administrator without code changes and always enforced in the backend (§8).
6. **One approval engine and one task engine** shared by every module, so all departments collaborate the same way (§9, §11).
7. **Re-sequenced roadmap** (§20): Foundation and collaboration → **Retail core (MVP go-live, ideally on 1 July 2027 — the start of FY 2027-28)** → Customer and service operations → Department operations and finance depth → HR, payroll and analytics. Indicative duration 14–16 months with about four developers, to be re-estimated once §26 is answered.

**The ten answers needed first** (full list in §26)

| # | Question |
|---|---|
| Q-01 | Is a custom build a firm decision, or should an open-source ERP be evaluated first? |
| Q-02 | Who builds and runs the system (team size and skills), and who is the product owner? |
| Q-03 | What are the three most painful problems today? |
| Q-06 | Headcount per department and location; number of ERP users. |
| Q-11 | Revenue split by channel (website, branches, social/phone, dealers, corporate, marketplaces). |
| Q-21 | How inventory is tracked today; number of active SKUs; barcode coverage. |
| Q-22 | Which products need serial numbers, captured at receipt or at sale? |
| Q-29 | How warranty claims arrive and are tracked today; volumes and promised turnaround. |
| Q-35 / Q-36 | Current accounting system; VAT registration model and who prepares Mushak returns. |
| Q-39 | Approval authority: amount limits for expenses, purchases, payments, refunds, discounts and write-offs. |

---

## 2. Understanding of the business

### 2.1 Business profile

| Item | Finding | Basis |
|---|---|---|
| Legal name | Tech Diversity Ltd (a limited company) | Website name ✔ |
| Tagline | "Your Need Our Responsibility" | ✔ |
| Age | Facebook handle `techdiversity2020` and 2021 website uploads suggest operations since about 2020 | ✔ (inference) |
| Business model | Retail + e-commerce + wholesale + import/distribution | ✔ "Corporate Office — Wholesale / Online Order"; distributor claim |
| Distribution | States it is the **official distributor of Ajazz in Bangladesh** | Own product page (search result, Appendix B) |
| Core segment | Gaming peripherals and mechanical-keyboard enthusiasts, plus PC components, laptops, monitors, networking and office equipment | ✔ menus |
| Customer touchpoints | Website, two showrooms, hotline, WhatsApp, Facebook, Instagram, YouTube channel for reviews and tutorials ("TD Studio") | ✔ |
| Time zone | Asia/Dhaka (UTC+6) | ✔ WordPress configuration |

### 2.2 Locations

| Proposed code | Site | Published address | Role |
|---|---|---|---|
| MPC | Multiplan Center branch | Ground Floor, Shop 132, New Elephant Rd, Dhaka-1205 | Retail showroom ✔ |
| UTR | Uttara branch | House 14 (Shamoly Housing), Road 5/A, Sector 5, Uttara, Dhaka-1230 | Retail branch ✔ (size and format unknown) |
| CORP | Corporate office | 11th Floor, Suite 1110 (building name not captured) | Wholesale and online order desk ✔; management, finance, HR, marketing and web teams (A-04) |
| RMAC | RMA service center | 11th Floor, Suite 1104-B (A-04: same building as the corporate office) | Warranty service ✔ |
| — | "Bari/DAG-1142, Road-5/a Dolipara, Turag, Dhaka-1230" | — | Unknown. Shares "Road 5/A, 1230" with the Uttara address — possibly the trade-licence address of the same premises, or a warehouse (Q-08) |

Where stock is physically held — branches only, the corporate office, or a separate godown — is not published (Q-08).

### 2.3 Sales channels

| Channel | Evidence | ERP implications |
|---|---|---|
| Website (WooCommerce) | ✔ SSLCommerz logo; EMI calculator; pre-orders via backorders; deposits plugin; order tracking page | Automatic order import; gateway settlement reconciliation; customer deposits as liabilities; pre-order queue |
| Walk-in retail (MPC, UTR) | ✔ two showrooms | POS, cash drawers, day-end close, branch stock |
| Wholesale and distribution | ✔ "Wholesale / Online Order" office; Ajazz distributorship | Dealer price lists, credit limits, statements, dealer warranty claims |
| Corporate / B2B | Assumed (A-06) | Quotations, VAT invoices with buyer BIN, customer-side VAT/tax withholding |
| Social and messaging (Facebook, Instagram, WhatsApp, phone) | ✔ channels exist; orders through them assumed | Manual order entry with source attribution; COD confirmation |
| Marketplaces (e.g., Daraz) | Unknown | Q-11 |

### 2.4 Products and brands

- **Categories ✔:** PC components (casing, graphics card, liquid cooler, processor, RAM, SSD), desktops, laptops and laptop accessories, monitors, keyboards, mice, headphones, gamepads, mousepads, keyboard accessories (switches, keycaps, stabilizers, lubing kits, dust covers, wrist rests), cables and adapters, hubs and docks, microphones, speakers, networking, printers (label, laser, POS) and toner, gadgets (earphones, power banks, stream decks, vacuum cleaners), combo packs and organizers.
- **Brands ✔ (about 50):** 8BitDo, Ajazz, Akko, ATK, Attack Shark, Aula, Dareu, Darmoshark, EasySMX, Fantech, GameSir, Glorious, HyperX, Keychron, Lamzu, Lemokey, Leobog, Lingbao, Logitech, MCHOSE, Onikuma, Pulsar, Razer, Redragon, Royal Kludge, SteelSeries, Thunderobot, VGN/VXE, Yunzii and others.

Observations that matter for the ERP:

- **Brand is encoded inside the category tree** ("Ajazz Keyboard" under "Keyboard", "Razer Mouse" under "Mouse"). The ERP will model Brand and Category separately and map both to website categories.
- **Most products are variable** (16 of the 20 products sampled on the homepage) — colour and switch variants. Each variant is a separately stocked SKU.
- **Product badges** come from a WooCommerce attribute (`pa_label`) with codes **TD, TG, THO, TSO, TDH, MM, EE, HD, MO**. "MM" appears only on mice and matches a "Mouse Madness" campaign page, so these may be campaign tags — or they may be stock-location codes maintained by hand (Q-17). Either way, the ERP should generate them rather than staff typing them.
- **Campaign landing pages** exist ("Matha Gorom 11.11 offer", "Mouse Madness"), built in Elementor — a recurring Marketing → Website workflow.
- **Bundles and build-to-order:** "Combo Packs", "Desktop" builds and a "Keyboard Builder" page imply kitting and assembly orders that consume component stock.

### 2.5 Website platform findings

| Component | Finding ✔ | Relevance to the ERP |
|---|---|---|
| Commerce platform | WordPress 7.0.3 + WooCommerce; REST namespaces `wc/v3`, `wc/store/v1`, `wc-analytics` exposed | Full integration via WooCommerce REST API v3 (products, variations, stock, orders, customers, refunds, coupons) and webhooks |
| Theme and builder | Custom "tech-diversity" theme built on WoodMart; Elementor 4.4 and Elementor Pro | Banners and landing pages stay in Elementor; the ERP tracks requests and approvals, not page content |
| Edge and cache | Cloudflare (WAF/CDN) + LiteSpeed Cache | ERP API traffic must be allow-listed; every stock update purges product-page cache → push only changed SKUs, in batches |
| Security plugins | Wordfence (+ login security), an activity-log plugin | ERP server IP must be allow-listed; store API keys carry write access → least-privilege integration user |
| SEO and feeds | Rank Math Pro; CTX Feed (Google/Facebook product catalog feeds) | Prices and stock pushed to WooCommerce flow on to ad catalogs automatically |
| Tracking | Server-side Google Tag Manager | Source for GA4/Meta conversion data in marketing ROI (Ph5) |
| Payments | SSLCommerz ✔; policies mention bKash, Nagad and cards | Gateway and MFS settlement reconciliation |
| Pre-orders | Backorders displayed as "Pre-order"; "Deposits for WooCommerce" plugin | Pre-order SKUs, deposits (customer advances), 60-day delivery promise |
| EMI | EMI calculator popup plugin on product pages | EMI bank fees and settlements in Finance (Q-13) |
| Point of sale | WooCommerce's POS catalog endpoint is present (core feature) | Whether branches use WooCommerce POS is unknown (Q-12) |
| Other | Wishlist, compare, order tracking page, reviews, Keyboard Builder | The order tracking page can show ERP fulfillment status pushed into WooCommerce |
| Payment and courier plugins | Not identifiable from public pages | Q-13, Q-15 |

### 2.6 Published customer policies (to confirm)

These come from search-engine results showing copies of the site's policy pages hosted on `*.pages.dev` (Appendix B). They must be confirmed against the live site, but they already define rules the ERP must enforce.

| Policy | As published | ERP rule (configurable) |
|---|---|---|
| Damaged on arrival | Full refund or replacement, resolved in 7–10 working days | DOA window and SLA timer on returns |
| Customer-caused damage | Not eligible for warranty or replacement | Inspection outcome "void" with reason codes |
| Pre-orders | Full refund if not delivered within 60 days | Pre-order SLA alert at day 45; refund workflow at day 60 |
| Refund timing | bKash/Nagad 3–5 working days; cards 7–10 working days | Refund SLA by payment method |
| Returns | Unused items within 7 days of delivery (version dated 2024-01-15) | Return-window check at return request |
| Warranty claims | Invoice or order ID required; paid repair offered out of warranty | Warranty lookup by invoice/serial; paid-repair quotes |

### 2.7 Research method and limits

- The site's `robots.txt` **blocks AI crawlers** (including Anthropic's). It was read alongside the first requests — the homepage and the public REST index, used for platform fingerprinting — and once the block was seen, no further pages were fetched.
- Policy and company details come from search-engine results, not from crawling the site.
- Checkout, payment and courier plugins are not visible from public pages.
- Internal operations (headcount, current tools, volumes, approval practice) are unknown — hence the assumptions below and the questions in §26.

### 2.8 Working assumptions

| ID | Assumption | Confirm via |
|---|---|---|
| A-01 | One legal entity (Tech Diversity Ltd) with one VAT BIN under central registration covering all branches | Q-07, Q-36 |
| A-02 | Roughly 40–80 employees and 30–60 ERP users at launch | Q-06 |
| A-03 | Today's tools are a mix of spreadsheets, chat, a standalone billing tool and/or accounting software — no integrated ERP | Q-12, Q-21, Q-35 |
| A-04 | Stock sits at both branches and at the corporate office/store room; the corporate office and RMA center share a building | Q-08 |
| A-05 | Several thousand active SKUs including variants; most, but not all, carry manufacturer barcodes | Q-21 |
| A-06 | Corporate/B2B buyers exist besides dealers; COD is a major online payment method; one or more of Pathao, Steadfast and RedX are used | Q-11, Q-15 |
| A-07 | Most gaming brands are imported directly (largely from China) by TT and/or LC; some brands are bought from local distributors | Q-24 |
| A-08 | Warranty is validated by invoice and/or serial; the RMA center handles both customer and dealer claims | Q-29, Q-30 |
| A-09 | The in-house website team works in WordPress/PHP and will take part in ERP development | Q-02, Q-47 |
| A-10 | An English UI is acceptable for staff; Bangla is needed on some customer documents and SMS | — |
| A-11 | The fiscal year runs July–June | Q-41 |
| A-12 | VAT returns are prepared with a consultant; statutory accounts are audited externally | Q-35, Q-36 |
| A-13 | Branches have broadband, but outages and power cuts happen | Q-52 |
| A-14 | Directors want company-wide visibility; department managers should not see company-level financials | Q-42 |

---

## 3. Business requirements (BRD)

### 3.1 Problem statement

The likely problems below are typical for a multi-channel Bangladeshi tech retailer of this size. **Q-03 asks management to confirm and rank them.**

1. **No single stock truth:** branch, store-room and website stock diverge; online orders oversell; staff phone each other to find stock.
2. **Duplicate data entry:** website, phone and Facebook orders are re-keyed; prices are updated separately in the shop and on the website.
3. **Warranty cases are hard to track:** customers call to ask for status; supplier claims and replacement costs are not measured.
4. **Approvals happen in chat or on paper:** no audit trail, slow turnaround, unclear authority.
5. **Limited financial visibility:** margin by product, branch, channel or campaign is hard to see; COD and gateway settlements are reconciled by hand.
6. **Marketing spend vs results is unclear**, and requests to the website team are untracked.
7. **Weak access control:** shared logins or spreadsheets expose cost prices, customer lists and salaries.

### 3.2 Business objectives and success measures

| ID | Objective | Success measure (targets to confirm) |
|---|---|---|
| BO-01 | One trusted stock position across all locations and the website | ≥ 98% accuracy at cycle counts; no oversell caused by sync errors |
| BO-02 | Faster, error-free order processing on every channel | 100% of website orders imported automatically; order-to-dispatch < 24 h inside Dhaka |
| BO-03 | Transparent warranty service | 100% of cases tracked; turnaround measured and reduced from baseline; customers notified at key stages |
| BO-04 | Financial control | Daily cash close at every branch; month-end close ≤ 7 working days; monthly budget vs actual per department |
| BO-05 | Governed approvals | 100% of purchases, expenses, refunds and stock adjustments approved in-system; median approval time < 24 h |
| BO-06 | Accountable collaboration | All inter-department requests tracked as tasks; overdue work visible to managers |
| BO-07 | Compliance | VAT registers and Mushak documents produced from system data |
| BO-08 | Security and least privilege | Every user has role-based access only; all sensitive actions audited; MFA for privileged users |
| BO-09 | Ready for growth | A new branch, warehouse or department can be added by configuration within one day |

### 3.3 Scope

**In scope:** the twelve modules in the brief (Administration, Website, Marketing, Finance, Inventory, Procurement, Sales, CRM/Support, Warranty/RMA, HR, Tasks, Reporting), plus three modules this document adds — **Platform services** (identity, RBAC, audit, notifications, files, numbering), **Product Catalog and Pricing** (shared master data) and an **Integration Hub**.

**Out of scope for the planned phases:**

- Rebuilding the customer-facing website (WooCommerce stays).
- Native mobile apps (responsive web and installable PWAs instead).
- Direct e-filing with NBR systems (the ERP produces workpapers; filing stays manual).
- Manufacturing beyond simple assembly and kitting.
- Multi-company consolidation (the schema is ready for more than one legal entity; consolidation is Future).
- A separate BI/data warehouse (Future; reporting runs on a read replica first).

### 3.4 Stakeholders

| Stakeholder | Role in the project |
|---|---|
| Managing Director / Directors | Executive sponsor; final approver of scope, budget and policies |
| ERP product owner (to be named, Q-02) | Owns the backlog and makes day-to-day scope decisions |
| Department heads | Define processes and approval rules; sign off UAT for their area |
| Department champions (one per department) | Super-users: test, train colleagues, first-line support |
| Development team (in-house and/or partner) | Build, test, deploy and maintain |
| System administrator | Users, roles, settings, integrations, backups |
| External VAT consultant and auditor | Validate VAT documents, chart of accounts and posting rules |
| Couriers, payment providers, SMS provider | Provide API access and settlement files |
| Customers and dealers | Indirect users (receipts, SMS, warranty status) |

### 3.5 Constraints

- The website must keep trading throughout; integration cannot disrupt checkout.
- Small in-house team (A-09) — complexity must be justified by business value.
- Operating costs must stay modest (hosting in the low hundreds of US dollars per month — §23.9).
- Branch connectivity and power are not fully reliable (A-13).
- Bangladeshi regulation (VAT and SD Act 2012 and Rules, Income Tax Act 2023, Labour Act 2006 as amended, PDPO 2025) — rates and forms change with each June budget, so they must be configuration, not code.

### 3.6 Bangladesh-specific requirements

| Area | Requirement | Design response | Validate with |
|---|---|---|---|
| Currency and formats | BDT (৳) base currency, 2 decimals; optional lakh/crore grouping (1,00,000); amount in words on invoices ("Taka … only"); DD/MM/YYYY; Asia/Dhaka | `NUMERIC` money columns; locale-aware formatting; amount-in-words helper; timestamps stored in UTC | Finance |
| Fiscal year | July–June income year (A-11) | Configurable fiscal years and periods; all reports by FY | Auditor |
| VAT documents | Mushak 6.3 tax invoice; 6.1 / 6.2 / 6.2.1 purchase and sales registers; 6.5 transfer challan; 6.7 / 6.8 credit and debit notes; 6.6 VDS certificate; 6.10 large-transaction statement; monthly return 9.1 | VAT codes per product with effective dates; registers and print formats generated from postings; return workpaper | VAT consultant |
| VAT software rules | Issuing Mushak 6.3 electronically from in-house software may have to meet NBR requirements for VAT software | Compliance gate before go-live (R-07, Q-36) | VAT consultant |
| Rates | VAT, SD, AT and AIT rates differ by goods and stage and change by budget/SRO | Rates are data with effective dates — never hard-coded | VAT consultant |
| Withholding | TDS on supplier/service payments and salaries; VDS where the company is a withholding entity; corporate customers may withhold on our invoices | Withholding rules; certificate register; "short-paid due to withholding" handling in receivables | Finance, consultant |
| Imports | LC or TT payment; Bill of Entry; CD, RD, SD, VAT, AIT, AT; C&F agent bills; freight; FX | Import shipments with landed-cost allocation; recoverable vs non-recoverable taxes | Finance, Procurement |
| Payments | Cash, card terminals, MFS (bKash, Nagad, Rocket, Upay), SSLCommerz, BEFTN/RTGS/NPSB transfers, cheques, COD, EMI | Each method maps to a clearing account; settlements reconciled including fees | Finance |
| Couriers and COD | Courier collects COD, deducts charges, remits periodically; failed deliveries return to origin | Shipment tracking, remittance import, per-consignment reconciliation | Logistics, Finance |
| Customers | Mobile number is the primary identity; many guest checkouts | Normalized `+8801XXXXXXXXX` as the match key; duplicate merge | Sales, Support |
| Addresses | Division → District → Upazila/Thana → Area; courier zones (inside/outside Dhaka) | Structured addresses plus courier zone mapping | Logistics |
| Labour law | Labour Act 2006 (as amended) and Labour Rules 2015 — leave types, festival holidays and bonuses, working hours | Leave types and policies as configuration with statutory defaults validated by HR | HR, legal |
| Working calendar | Dhaka markets close on area-specific weekly days; the corporate office has its own weekend | Per-branch weekly offs and holiday calendars | HR |
| Data protection | Personal Data Protection Ordinance 2025, obligations phasing in; in-country storage reportedly required for some data categories (narrowed by later amendment) | Data classification, consent, retention, access logging; hosting decided after legal review | Legal (D-03, Q-51) |
| Fiscal devices | NBR's EFD/SDC programme — scope is sector-specific and the retail rollout reportedly stalled | Confirm whether any branch must use one; the POS can run alongside | Finance (Q-12) |
| Language | Bangla on some customer documents and SMS | UTF-8 throughout; Chromium-based PDF rendering for correct Bangla shaping; i18n-ready UI | — |

---

## 4. Departments and responsibilities

### 4.1 Department map

| # | Department / function | Core responsibilities | Main ERP modules | Example KPIs |
|---|---|---|---|---|
| 1 | Management / Directors | Strategy, approvals above thresholds, performance oversight | Dashboards, Reports, Approvals | Revenue, gross margin, cash, stock value, RMA turnaround |
| 2 | Administration and system admin | Users, roles, settings, announcements, audit | Administration | Access reviews completed, open access requests |
| 3 | Website and e-commerce | WooCommerce operations, listings, content, bugs, deployments, integrations | Website, Catalog (read), Tasks | Uptime, listing lead time, sync errors, conversion rate |
| 4 | Marketing (incl. content / TD Studio) | Campaigns, social calendar, ads, influencers, creatives | Marketing, Tasks, Reports | ROAS/ROI, spend vs budget, content output |
| 5 | Finance and accounts | Transactions, receivables, payables, payments, budgets, VAT and tax, reporting | Finance, Approvals, Reports | Cash position, receivable days, close time |
| 6 | Sales — retail branches (MPC, UTR) | Walk-in sales, POS, displays, day-end cash | Sales/POS, Inventory (branch), CRM | Sales vs target, basket size, cash variance |
| 7 | Sales — online order desk | Website, phone and social orders; confirmation calls; fulfillment coordination | Sales, Fulfillment, CRM | Order-to-dispatch time, cancellation %, return-to-origin % |
| 8 | Sales — wholesale, distribution and corporate | Dealer and corporate orders, quotations, credit control | Sales (B2B), CRM, Finance (receivables view) | Dealer sales, overdue receivables |
| 9 | Inventory and warehouse | Receiving, storage, transfers, picking, packing, counts | Inventory, Procurement (receipts) | Stock accuracy, dispatch SLA |
| 10 | Procurement and import | Suppliers, purchase orders, imports, landed cost | Procurement, Inventory (read) | Lead time, fill rate, landed-cost variance |
| 11 | Customer support | Inquiries, complaints, tickets, follow-ups | CRM/Support, Sales (read), RMA (read) | First response time, resolution time, CSAT |
| 12 | Warranty and RMA service center | Intake, diagnosis, repair or replacement, supplier claims | RMA, Inventory (RMA locations) | Turnaround, SLA %, supplier recovery % |
| 13 | HR and administration | Employee records, attendance, leave, onboarding, payroll (restricted) | HR, Tasks | Attendance %, onboarding completion |

### 4.2 Department-wise feature breakdown

| Department | Daily work in the ERP | Raises requests to | Approves | Key dashboards and reports |
|---|---|---|---|---|
| Management | Review dashboards; act on escalated approvals | — | Purchases, expenses, payments and refunds above thresholds; price changes below margin floor; write-offs; budgets | Company dashboard, branch comparison, P&L, cash, stock value, RMA backlog |
| System admin | Users, roles, approval policies, announcements, integrations | — | Access requests (grant step) | Audit log, login history, access review |
| Website | Listing management, request queue, bug and dev tasks, deployments, maintenance log, sync monitoring | Catalog owner (product data), Marketing (creatives), Finance (tool spend) | Content changes (website lead) | Request SLA, uptime, sync health, online sales |
| Marketing | Campaign plans, content calendar, asset library, influencer tracking, spend entry | Finance (budgets), Website (banners, landing pages, promotions), Inventory (review samples) | Content (marketing manager) | Spend vs budget, campaign ROI, content calendar |
| Finance | Receipts, payments, expenses, petty cash, reconciliations, budgets, VAT registers | Management (above limits) | Expense claims, supplier payments, refunds, budget requests (finance step) | Cash and bank, receivable/payable aging, P&L, budget vs actual, VAT |
| Retail branches | POS sales, returns and exchanges, stock lookup, transfer requests, cash close, RMA drop-off | Warehouse (transfers), Finance (petty cash) | Discounts over limit, cash variances, branch staff leave (branch manager) | Branch sales, stock alerts, cash drawer |
| Online order desk | Order confirmation, processing, courier booking, delivery issues | Warehouse (pick and pack), Support | — | Orders by status, dispatch SLA, returns to origin |
| Wholesale and corporate | Quotations, dealer orders, statements, collection follow-up | Finance (credit limits), Warehouse | Dealer pricing (sales manager) | Dealer sales, receivables |
| Inventory and warehouse | Goods receipts, put-away, transfers, pick and pack, counts, adjustments | Procurement (reorders), Finance (write-offs) | Transfers; first step of adjustments (warehouse manager) | Stock levels, movements, discrepancies |
| Procurement | Requisitions → quotations → purchase orders; shipment tracking; landed cost | Finance (payments, LC), Management | Requisitions (procurement step) | Open POs, ETAs, supplier performance |
| Customer support | Tickets, follow-ups, order and RMA status answers, feedback | Sales (returns), RMA (claims), Website (bug reports) | — | Ticket SLA, CSAT, complaint categories |
| RMA | Intake, inspection, repair, replacement, supplier claims, customer updates | Inventory (replacement stock), Procurement (supplier claims), Finance (refunds) | Replacement and refund decisions (RMA manager) | Cases by stage, turnaround, defect rates |
| HR | Employee lifecycle, attendance, leave, documents, reviews | Admin (user accounts), Finance (payroll) | Leave (HR step where required) | Headcount, attendance, leave |
| Every employee | My tasks, approvals inbox, leave and expense requests, announcements | Any department, via tasks and requests | Their team's requests, if a manager | Personal dashboard |

---

## 5. Gaps and missing processes

### 5.1 Missing or under-specified functions

| Function | Why it matters for Tech Diversity | Proposal |
|---|---|---|
| Distribution and dealer management | As the official Ajazz distributor, dealers buy on credit, need price tiers and send defective units back through Tech Diversity | Wholesale capabilities in Sales (dealer price lists, credit control, statements) and a dealer claim source in RMA |
| Import and customs | Imported brands; landed cost drives margin and price | Import shipments and landed costs in Procurement; an "Import Officer" role |
| Logistics and fulfillment desk | Online orders need pick/pack, courier booking, return-to-origin handling and COD remittances | Fulfillment inside Sales, with a named owner (Q-09) |
| Branch operations | Cash handling, day-end close, display stock and rosters per branch | Branch Manager role, POS sessions, branch dashboards |
| Build and technical services | Desktop builds, Keyboard Builder, possible paid repairs | Assembly orders (Inventory), service lines (Sales), paid repair (RMA) |
| Content studio (TD Studio) | YouTube reviews need review units and production tracking | Marketing content calendar plus stock loans for review units |
| Product data management | Website, inventory, sales and RMA all depend on clean product data — today brand is encoded in categories | Catalog module with a named data owner and approval for new SKUs |
| Pricing | FX-driven cost changes require frequent, controlled price updates in shop and online | Price lists, price-change approvals and a margin guard |
| VAT and tax compliance | Mushak documents, withholding, monthly returns | Compliance features in Finance, validated by the VAT consultant |
| IT and ERP administration | Someone must own users, devices, backups and integrations | System Admin role and runbooks |
| Internal control and audit | Stock and cash are the highest-risk assets | Read-only Auditor role; stock-count and cash-audit workflows |
| Data protection | PDPO 2025 obligations for customer and employee data | A named data-protection owner; consent, retention and access logging |

### 5.2 Business processes missing from the brief

| Process | Evidence / reason | Module | Phase |
|---|---|---|---|
| Pre-orders with deposits and a 60-day promise | Backorders shown as "Pre-order"; deposits plugin; 60-day refund rule | Sales + Finance (customer advances) + Procurement (link to inbound shipments) | Ph3 |
| COD confirmation and fake-order control | A common loss driver in Bangladeshi e-commerce | Sales (confirmation step, blocklist, risk flags) | Ph2 basic, Ph3 full |
| Courier COD remittance reconciliation | Couriers remit net of delivery and COD charges | Sales/Fulfillment + Finance | Ph3 |
| Gateway, MFS and EMI settlement reconciliation | SSLCommerz, bKash/Nagad, EMI bank fees | Finance | Ph4 |
| Branch day-end close and cash handover | Cash-heavy retail | Sales/POS + Finance | Ph2 |
| Price-change management and margin guard | Imported goods and FX volatility | Catalog | Ph2 |
| Serial capture and warranty registration at sale | RMA depends on it | Inventory + Sales + RMA | Ph2 capture, Ph3 registry |
| Exchanges (not only refunds) | Normal retail practice | Sales returns | Ph2 |
| Free-gift and bundle promotions | Typical in Bangladeshi tech-retail campaigns | Sales + Marketing | Ph2 gift lines, Ph4 campaigns |
| Dealer warranty claims and batched supplier claims | Distributor role | RMA | Ph3 |
| Display, demo and review-unit loans; open-box sales | Showrooms and YouTube reviews | Inventory + Marketing | Ph3 |
| Build and assembly orders | Desktop and keyboard builds | Inventory | Ph3 |
| Back-in-stock notifications | Fast-moving catalogue, frequent stock-outs | CRM + Inventory | Ph3 |
| Master-data governance and data migration | A clean go-live depends on it | Catalog + Admin | Ph0–Ph2 |
| Onboarding and offboarding with access revocation | Security | HR + Admin | Ph1 |
| Document numbering and VAT challans for transfers | Compliance and audit | Platform + Inventory | Ph1–Ph2 |

### 5.3 Requirements to add to the brief

- **Data migration and cut-over:** opening stock with cost, open orders, open RMA cases, customer and supplier balances (§15.7, §23.8).
- **Master-data ownership:** who may create SKUs, customers and suppliers, and who approves them.
- **Training and change management**, with one champion per department (§23.7).
- **Branch resilience:** what happens when internet or power fails (D-10).
- **Financial document rules:** gap-free numbering, immutability after posting, cancellation only through credit notes or reversals.
- **Regulatory validation steps:** VAT consultant, auditor and PDPO legal review before go-live.
- **Post-go-live support model:** who fixes what, and how fast (§23.6).

---

# Part B — Solution design

## 6. ERP module structure

### 6.1 Module map

```mermaid
flowchart TB
  subgraph EXP["Experience layer"]
    UI["Role-based web app<br/>dashboards · POS · approvals inbox"]
  end
  subgraph OPS["Operational modules"]
    SAL["Sales and Orders<br/>POS · orders · B2B · fulfillment · returns"]
    INV["Inventory and Warehouse<br/>ledger · transfers · counts · serials · assembly"]
    PRC["Procurement and Import<br/>suppliers · PO · receipts · landed cost"]
    RMA["Warranty and RMA"]
    CRM["Customer Support and CRM"]
    MKT["Marketing"]
    WEB["Website and E-commerce"]
    HR["Human Resources"]
  end
  subgraph FINL["Financial backbone"]
    FIN["Finance and Accounting<br/>GL · receivables · payables · cash · budgets · VAT"]
  end
  subgraph MD["Shared master data"]
    CAT["Product Catalog and Pricing"]
    PARTY["Customers and Suppliers"]
    ORG["Organization<br/>branches · locations · departments · employees"]
  end
  subgraph PLAT["Platform services"]
    IAM["Identity and RBAC"]
    WFL["Approval engine"]
    TSK["Tasks and Projects"]
    NTF["Notifications and Announcements"]
    AUD["Audit log"]
    CORE["Files · Numbering · Settings"]
  end
  subgraph EDGE["Integration and analytics"]
    INT["Integration Hub<br/>WooCommerce · couriers · SMS · email"]
    RPT["Reporting and Analytics"]
  end
  UI --> OPS
  UI --> FINL
  OPS --> MD
  OPS --> FINL
  OPS --> PLAT
  FINL --> PLAT
  INT <--> OPS
  RPT --> OPS
  RPT --> FINL
```

### 6.2 Module catalogue

| Code | Module | Purpose | Business owner | Key entities | Phase |
|---|---|---|---|---|---|
| PLT | Platform services *(new)* | Identity, RBAC engine, audit, notifications, files, numbering, settings | System admin | users, roles, permissions, audit_logs | Ph1 |
| ADM | Administration and Management | Org structure, users/roles UI, approval policies, announcements, management overview | Directors + system admin | departments, branches, approval_policies | Ph1 |
| WFL | Approval engine | Configurable multi-level approvals for every request type | System admin (configuration) | approval_requests, approval_actions | Ph1 |
| TSK | Tasks and Projects | Cross-department work management | All managers | projects, tasks | Ph1 |
| CAT | Product Catalog and Pricing *(new)* | One product master and price lists for every channel | Product data owner (Q-09) | products, product_variants, price_lists | Ph2 |
| INV | Inventory and Warehouse | Stock ledger, locations, transfers, counts, serials, assembly | Warehouse manager | stock_movements, serial_numbers | Ph2 |
| PRC | Procurement, Suppliers and Import | Requisition to receipt, imports, landed cost | Procurement head | suppliers, purchase_orders, goods_receipts | Ph2 |
| SAL | Sales and Orders | Order-to-cash on every channel: POS, online, social, dealer, corporate; fulfillment and returns | Sales head | sales_orders, sales_invoices, shipments | Ph2 |
| FIN | Finance and Accounting | GL, receivables, payables, cash and bank, expenses, budgets, VAT and tax | Finance manager | journal_entries, expenses, budgets | Ph2 core → Ph4 |
| CRM | Customer Support and CRM | Customer 360, tickets, follow-ups, feedback | Support lead | customers, support_tickets | Ph3 |
| RMA | Warranty and RMA | Warranty registry, claims, repairs, replacements, supplier claims | RMA manager | warranties, rma_cases, supplier_claims | Ph3 |
| MKT | Marketing | Campaigns, content calendar, assets, influencers, budgets, ROI | Marketing manager | campaigns, content_items | Ph4 |
| WEB | Website and E-commerce | Request intake, listings, banners, bugs, deployments, monitoring | Website lead | website_requests, product_listings | Ph4 (listing sync in Ph2) |
| HR | Human Resources | Employees, attendance, leave, reviews, documents, payroll | HR manager | employees, attendance_days, leave_applications | Ph1 leave → Ph5 |
| RPT | Reporting and Analytics | Dashboards, standard reports, exports, schedules | Directors | report_exports, reporting views | Ph1 → Ph5 |
| INT | Integration Hub *(new)* | Connectors, sync jobs, webhooks, monitoring | Website lead + developers | external_refs, sync_jobs, webhook_inbox | Ph2 → Ph5 |

### 6.3 Overlaps and how they are resolved

| Overlap in the brief | Resolution |
|---|---|
| Product listings (Website), products (Inventory), prices (Sales), promotions (Marketing) | One **Catalog** owns products, SKUs and prices. Website owns *listing status and web-content requests*; Inventory owns *quantities*; Marketing owns *campaign links*. |
| Customer database (Sales) vs customer profiles (CRM) | One **customer master**, owned by CRM and created from POS or orders; Sales references it. |
| Website tasks, marketing tasks, general tasks, follow-ups, onboarding checklists | One **task engine** with per-department boards, task types and templates. |
| Approval workflows in every module | One **approval engine**; modules register request types and react to outcomes. |
| Announcements (Admin) vs internal announcements (HR) | One announcements feature with audience targeting; Admin and HR both publish. |
| Activity monitoring (Admin), activity history (HR), audit logs | One audit/activity log, shown through different filtered views. |
| Returns and refunds (Sales), return requests (CRM), returned products (Inventory), RMA | Two distinct paths: a **commercial return** (change of mind or DOA within the return window → Sales returns) and a **warranty claim** (defect within warranty → RMA). Support tickets *start* either path; Inventory receives stock by condition; Finance pays refunds. |
| Campaign expenses (Marketing), expenses and reimbursements, petty cash (Finance) | All money out is recorded in **Finance**, tagged with department, branch and campaign; Marketing sees its own slice. |
| Department budgets (Finance) vs advertising budget (Marketing) | Budgets live in Finance; campaign budgets are allocations against the marketing department's budget. |
| Employees (HR) vs user accounts (Admin) | **Employee** = HR record; **User** = login identity; linked 0..1. Deactivating an employee disables the user immediately. |
| Module reports vs the Reporting module | Modules own their operational reports; Reporting owns cross-module dashboards and scheduled reports. |
| Order fulfillment (Sales) vs stock-out (Inventory) vs logistics | Fulfillment belongs to Sales. It asks Inventory to reserve and issue stock; shipment and courier data live with Sales. |

---

## 7. How modules communicate

### 7.1 Principles

1. **Each module owns its tables.** No module writes another module's tables directly.
2. **Synchronous service calls** (published module interfaces) when the caller needs an immediate answer inside the same database transaction — e.g., Sales asks Inventory to reserve stock while confirming an order.
3. **Domain events for side effects.** Listeners that must be atomic with the source (stock + ledger posting of an invoice) run inside the transaction. Everything else (notifications, website sync, reporting) goes through a **transactional outbox** and the queue, so a slow or failing consumer never blocks a sale.
4. **Read models for cross-module reporting** (SQL views and materialized views), instead of ad-hoc joins scattered through module code.
5. **Idempotency:** every event carries an ID; consumers record processed IDs, so retries never double-post.
6. **Links never bypass permissions:** a task or ticket linked to an order shows the order only to users allowed to see it.

### 7.2 Domain event catalogue

| Event | Producer | Consumers → effect |
|---|---|---|
| `SalesInvoicePosted` | SAL | INV: issue stock and serials (same transaction) · FIN: revenue, output VAT, COGS (same transaction) · RMA: register warranties · CRM: customer timeline · INT: stock push · RPT |
| `SalesOrderConfirmed` | SAL | INV: reserve stock · NTF: notify the fulfilling location |
| `SalesOrderCancelled` | SAL | INV: release reservation · FIN: refund request if prepaid · INT: WooCommerce status |
| `ShipmentStatusChanged` | SAL (fed by INT) | NTF: customer SMS (Ph3) · SAL: return-to-origin handling · INT: WooCommerce status and tracking note |
| `SalesReturnReceived` | SAL | INV: receive into a location by condition · FIN: credit note and refund payable |
| `RefundApproved` | WFL → FIN | FIN: payment voucher · INT: WooCommerce refund record · NTF: customer |
| `GoodsReceived` | PRC | INV: stock in (with serials) · FIN: inventory vs goods-received-not-invoiced · SAL: allocate to waiting pre-orders · NTF: requester |
| `LandedCostFinalized` | PRC | INV: re-value affected receipts · FIN: post cost adjustments |
| `StockBelowReorderLevel` | INV | PRC: reorder suggestion · NTF: procurement and location manager |
| `StockAdjustmentApproved` | WFL → INV | INV: post movement · FIN: shrinkage or gain |
| `StockLevelChanged` | INV | INT: debounced WooCommerce stock push · RPT |
| `PriceChanged` | CAT | INT: WooCommerce price push · SAL: refresh POS price cache · NTF: branches |
| `RmaReplacementIssued` | RMA | INV: issue replacement; receive defective unit into the DEFECTIVE location · FIN: warranty cost or supplier-claim receivable |
| `SupplierClaimSettled` | RMA | INV: receive replacement units · FIN: clear receivable or book credit note |
| `ExpenseApproved` | WFL → FIN | FIN: payable or payment queue; budget actuals |
| `BudgetRequestApproved` | WFL → FIN | FIN: budget allocation and commitment · MKT: campaign budget marked approved |
| `CampaignActivated` | MKT | CAT/SAL: activate promotional prices and gift rules · WEB: banner go-live · INT: WooCommerce coupon (Ph4) |
| `ApprovalRequested` / `ApprovalCompleted` | WFL | NTF: approvers and requester · source module executes the outcome |
| `TaskAssigned` / `TaskOverdue` | TSK | NTF |
| `LeaveApproved` | HR | HR: attendance calendar · TSK: availability · WFL: suggest a delegate for pending approvals |
| `EmployeeDeactivated` | HR | PLT: disable user, revoke sessions and tokens · TSK: reassign open tasks · WFL: re-route pending approvals |
| `WebsiteOrderReceived` | INT | SAL: create or update the sales order |

### 7.3 End-to-end process flows

**a) Online order to cash (website, COD or prepaid)**

```mermaid
sequenceDiagram
  autonumber
  participant C as Customer
  participant W as WooCommerce
  participant H as ERP Integration Hub
  participant S as ERP Sales
  participant V as ERP Inventory
  participant F as ERP Finance
  participant K as Courier
  C->>W: Places order (COD or SSLCommerz)
  W-->>H: Webhook order.created (HMAC signed)
  H->>H: Verify signature, de-duplicate, store in inbox
  H->>S: Create sales order (channel WEBSITE)
  S->>V: Reserve stock in online-allocatable locations
  V-->>H: Stock changed, push new availability to WooCommerce
  Note over S: COD orders get a confirmation call first
  S->>V: Pick and pack (scan items and serials)
  S->>F: Post invoice (Mushak 6.3) with revenue, VAT, COGS
  S->>K: Book parcel (API or manual), get consignment ID
  S-->>W: Status update with tracking note
  K-->>H: Delivery status updates (webhook or polling)
  K->>F: COD remittance net of charges, reconciled per consignment
```

**b) Retail POS sale and day-end close**

```mermaid
flowchart LR
  A["Open POS session<br/>count opening float"] --> B["Scan item or search SKU"]
  B --> C{"Serial-tracked item?"}
  C -->|yes| D["Scan serial number"]
  C -->|no| E["Add line"]
  D --> E
  E --> F{"Discount above<br/>my limit?"}
  F -->|yes| G["Branch manager approves<br/>in app or with PIN"]
  F -->|no| H["Find customer by phone<br/>or quick-create"]
  G --> H
  H --> I["Take payment<br/>cash · card · bKash · Nagad · split"]
  I --> J["Post invoice<br/>stock out · ledger · warranty registered"]
  J --> K["Print receipt or A4 invoice"]
  K --> B
  K --> L["End of day: close session<br/>count cash by denomination"]
  L --> M{"Variance within tolerance?"}
  M -->|no| N["Manager reviews and approves"]
  M -->|yes| O["Day-end report<br/>cash handover or bank deposit"]
  N --> O
```

**c) Import procure-to-pay**

```mermaid
flowchart TB
  R["Reorder suggestion or<br/>purchase requisition"] --> A1{"Approved?"}
  A1 -->|no| X["Closed with reason"]
  A1 -->|yes| Q["Supplier quotations<br/>compare and select"]
  Q --> PO["Purchase order<br/>USD or CNY · Incoterm"]
  PO --> A2{"PO approved<br/>for its amount?"}
  A2 -->|no| X
  A2 -->|yes| PAY["Advance payment<br/>TT or LC opening"]
  PAY --> SH["Import shipment<br/>ETD · ETA · AWB or BL"]
  SH --> CUS["Customs clearance<br/>Bill of Entry · duties · C and F agent"]
  CUS --> GRN["Goods receipt<br/>count · QC · serials · labels"]
  GRN --> LCA["Landed cost allocation<br/>freight · duties · agent · bank charges"]
  LCA --> VAL["Inventory valued at landed cost"]
  GRN --> BILL["Supplier invoice<br/>three-way match"]
  BILL --> SP["Supplier payment<br/>approval · withholding · FX gain or loss"]
```

**d) Warranty / RMA case lifecycle**

```mermaid
stateDiagram-v2
  [*] --> Received: intake at RMA center, branch or courier
  Received --> Inspection
  Inspection --> Rejected: out of warranty or void
  Inspection --> Repair: repairable in-house
  Inspection --> Replacement: DOA or not repairable
  Inspection --> SupplierClaim: needs brand or distributor service
  Rejected --> PaidRepairQuote: customer asks for paid repair
  PaidRepairQuote --> Repair: quote accepted
  PaidRepairQuote --> ReadyForReturn: quote declined
  Rejected --> ReadyForReturn: return unit as is
  Repair --> QC
  QC --> ReadyForReturn: passed
  QC --> Repair: failed
  SupplierClaim --> QC: repaired unit returned
  SupplierClaim --> Replacement: supplier replaces
  Replacement --> ReadyForReturn: replacement unit issued
  Replacement --> Refunded: model unavailable, refund accepted
  ReadyForReturn --> Delivered: customer notified, collects or courier
  Delivered --> [*]
  Refunded --> [*]
```

---

## 8. Roles and permissions (RBAC)

Access is **not** granted by department name. It is the combination of what a user may do (permissions), how far that reaches (data scope), what they may see inside a record (field masking) and which combinations are forbidden (segregation of duties). Department, designation and branch feed the scopes.

### 8.1 Access model

```mermaid
flowchart LR
  E["Employee<br/>department · branch · designation · line manager"] --- U["User"]
  U --> UR["Role assignment<br/>role + scope + validity dates"]
  UR --> R["Role"]
  R --> RP["Role permission<br/>permission + data scope + limits"]
  RP --> P["Permission<br/>module.resource.action"]
  U --> OV["User override<br/>allow or deny, time-bound"]
  subgraph CHECK["Checked on every request, in the backend"]
    D1["1 Has the permission?"] --> D2["2 Record inside data scope?"]
    D2 --> D3["3 Within limits?<br/>amount · discount %"]
    D3 --> D4["4 Segregation of duties?<br/>e.g. not own request"]
    D4 --> D5["5 Mask restricted fields<br/>cost · salary · NID"]
  end
```

- **Effective permissions** = the union of permissions from all active role assignments + *allow* overrides − *deny* overrides (deny wins).
- **Role assignments are scoped.** The same role can be held for one branch, one department or company-wide — e.g., "Branch Manager" for Uttara only. Assignments may have an expiry date (temporary cover, auditor access).
- **The data scope on each role permission** decides how far that permission reaches *inside* the assignment's scope (own records vs the whole branch).
- Users may hold several roles (a person working for both Website and Marketing gets both).
- Roles, permissions, scopes, limits and overrides are edited in the admin UI — **no code change needed** (brief §4).

### 8.2 Permission naming and actions

Permissions are named `module.resource.action`, for example `sales.invoice.create`, `inventory.adjustment.approve`, `finance.report.view_pnl`, `hr.payroll.view`.

| Action | Meaning |
|---|---|
| `view` | See records in scope |
| `create` / `edit` | Create or change drafts and editable records |
| `delete` | Only for drafts and master data; posted business documents are never deleted — they are cancelled or reversed |
| `approve` / `reject` | Act as an approver (always subject to SoD rules) |
| `post` / `void` | Finalize or cancel a financial or stock document |
| `assign` | Assign tasks, tickets, cases |
| `export` | Export data to Excel/PDF (audited) |
| `manage` | Configure the module (settings, categories, policies) |
| `view_cost` / `view_margin` | See cost prices, landed cost and margins |
| `view_financial` | See company-level financial data |
| `view_salary` | See payroll data |
| `view_personal` | See sensitive personal data (NID, home address) |
| `override_price` | Sell below list price beyond the role's discount limit |

### 8.3 Data scopes

| Scope | Meaning | Typical use |
|---|---|---|
| `OWN` | Records I created or that are assigned to me | A sales associate's own orders; an employee's own leave |
| `ASSIGNED` | Records shared with me as assignee, watcher or approver | Cross-department tasks |
| `DEPARTMENT` | Records of my department(s) | Department managers |
| `BRANCH` / `LOCATION` | Records of my branch(es) or stock location(s) | Branch managers, warehouse staff |
| `ALL` | Company-wide | Directors; Finance for finance records |

### 8.4 Sensitive data classes

| Class | Examples | Default access |
|---|---|---|
| Cost and margin | Unit cost, landed cost, margin %, supplier prices | Finance, Procurement, Directors; others need `view_cost` (Q-42) |
| Company financials | GL, P&L, balance sheet, bank balances | Finance, Directors. Department managers see only their own budget vs actual |
| Payroll | Salaries, payslips, salary bank/MFS accounts | Payroll officer; HR manager and Directors only if granted (Q-45) |
| Employee personal data | NID, home address, personal phone, documents | HR. Managers see work information only |
| Customer personal data | Phone, address, purchase history | Roles that serve customers; exporting customer lists needs `crm.customer.export` and is audited |
| Supplier bank details | Account numbers | Finance; masked (last 4 digits) for everyone else |
| Security data | Audit logs, sessions, login history | System admin, Directors, Auditor |

### 8.5 Role catalogue

| Role | Typical holders | Default scope | Notes |
|---|---|---|---|
| Super Administrator | Two named people — never a shared login | ALL | Full access, as the brief requires. MFA mandatory; every action audited. **Recommendation:** use these accounts for administration only and give the same people a normal role for daily work |
| Management / Director | MD, directors | ALL | Read-only across modules; approves major requests; financial summaries; payroll summary only unless granted |
| Department Manager *(overlay)* | Head of each department | DEPARTMENT | Added on top of a functional role: approve the department's requests, assign tasks, view department reports and budget vs actual |
| Website Team | Website staff | DEPARTMENT / OWN | Website module; catalog read (no cost); stock availability; sync monitoring |
| Marketing Team | Marketing and content staff | OWN / DEPARTMENT | Marketing module; submit budget requests and expenses; sales analytics summaries (no cost or margin) |
| Finance Team | Accounts officers | ALL (finance records) | Transactions, receivables, payables, reports; no payroll unless granted; cannot approve own vouchers |
| Inventory / Warehouse Staff | Store-keepers, packers | LOCATION | Stock operations at assigned locations; submit adjustments; no cost |
| Sales Team | Retail associates, online desk, wholesale executives | BRANCH or OWN | Orders, POS, customers; discount limit per role; no cost by default |
| Customer Support | Support agents | ALL (customers, tickets) | Tickets; read-only orders and RMA status |
| HR / Administration Staff | HR officers | ALL (employees) | Employee records, attendance, leave; no salaries without the payroll permission |
| Procurement Staff | Buyers, import officer | ALL (procurement) | Suppliers, requisitions, POs, imports; sees cost |
| RMA / Warranty Staff | Technicians, RMA desk | LOCATION (RMA) | Cases, inspections, repairs; replacements above a limit need approval |
| *Branch Manager (proposed)* | One per branch | BRANCH | Branch sales, stock, cash-close approval, discount approval, branch staff attendance |
| *Cashier (proposed)* | Branch cashiers | BRANCH | POS sessions and payments only |
| *Warehouse Manager (proposed)* | Store manager | LOCATION (all warehouse locations) | Approves transfers, counts and first-step adjustments |
| *Finance Manager (proposed)* | Head of accounts | ALL | Finance Team + Department Manager overlay; approves payments within limits; closes periods |
| *Payroll Officer (proposed)* | One or two people | ALL (payroll) | The only role that sees individual salaries by default |
| *Auditor (proposed)* | Internal or external auditor | ALL, read-only, time-bound | Finance, inventory, procurement and sales read + export; no HR personal data |
| *Employee (proposed, base role)* | Everyone | OWN | Profile, my tasks, my requests, announcements, notifications |
| *Integration service account* | System | Token scopes | API-only; no interactive login |

### 8.6 Permissions matrix

Legend: **●** full access including configuration · **A** approve (and view) · **E** operate — create and edit in scope · **V** view · **S** summary/KPIs only · **R** submit requests only · **O** own records only · **—** no access. Suffixes: (L) assigned locations, (B) own branch. **Department Manager overlay** adds **A** and department scope on its own department's rows. **Auditor** has **V** on finance, inventory, procurement, sales and audit rows.

| Capability | SA | DIR | WEB | MKT | FIN | WH | SAL | BM | CS | RMA | PRC | HR |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| Users, roles and system settings | ● | V | — | — | — | — | — | — | — | — | — | R |
| Approval policies and numbering | ● | V | — | — | V | — | — | — | — | — | — | — |
| Audit logs and login history | ● | V | — | — | — | — | — | — | — | — | — | — |
| Announcements | ● | E | V | V | V | V | V | E(B) | V | V | V | E |
| Tasks and projects (own and department; cross-department by assignment) | ● | E | E | E | E | E | E | E | E | E | E | E |
| Product catalog (SKUs, barcodes, specs) | ● | V | E¹ | V | V | V | V | V | V | V | E | — |
| Price lists and price changes | ● | A | V | R | V | — | R | R | V | V | R | — |
| Cost price, landed cost, margin | ● | V | — | — | V | — | —² | —² | — | — | V | — |
| Stock availability (quantities) | ● | V | V | V | V | V(L) | V | V | V | V | V | — |
| Receiving, transfers, picking, counts | ● | V | — | — | V | E(L) | E³ | E(B) | — | E(L) | V | — |
| Stock adjustments and write-offs | ● | A | — | — | A | R(L) | — | R(B) | — | R(L) | V | — |
| Suppliers and supplier bank details | ● | V | — | — | E⁴ | — | — | — | — | V | E | — |
| Purchase requisitions | ● | A | R | R | A | R | R | R | R | R | E | R |
| Purchase orders, imports, landed cost | ● | A | — | — | V | V | — | — | — | — | E | — |
| POS, sales orders, invoices | ● | V | V⁵ | S | V | V | E | E(B) | V | V | — | — |
| Returns, refunds, discounts above limit | ● | A | — | — | A | V | R | A(B) | R | V | — | — |
| Customers and CRM | ● | V | — | S | V | — | E | E(B) | E | E | — | — |
| Support tickets | ● | S | V⁶ | — | — | — | E | E(B) | E | V | — | — |
| Warranty and RMA cases | ● | S | — | — | V | V | R | R(B) | V | E | V | — |
| Finance transactions, receivables, payables, cash and bank | ● | V | — | — | E | — | E⁷ | E⁷ | — | — | V⁸ | — |
| Expense claims and budget requests | ● | A | R | R | A | R | R | R | R | R | R | R |
| Budgets, financial statements, VAT | ● | V | — | S⁹ | E | — | — | S⁹ | — | — | — | — |
| Marketing campaigns, calendar, assets | ● | V | V | E | V | — | S | — | — | — | — | — |
| Website requests, issues, deployments | ● | V | E | R | R | R | R | R | R | R | R | R |
| Employee records and documents | ● | V | — | — | — | — | — | — | — | — | — | E |
| Attendance and leave | ● | V | O | O | O | O | O | A(B) | O | O | O | E |
| Payroll | ●¹⁰ | S | — | — | S | — | — | — | — | — | — | E¹¹ |
| Reports and exports | ● | V | S | S | V | S | S | S | S | S | S | S |

Columns: SA Super Administrator · DIR Management/Director · WEB Website · MKT Marketing · FIN Finance · WH Inventory/Warehouse · SAL Sales · BM Branch Manager · CS Customer Support · RMA Warranty/RMA · PRC Procurement · HR HR/Administration.

1. Website team edits web-content fields and listing status; SKU, price and stock fields are read-only.
2. Configurable per Q-42 (e.g., branch managers may see margin %, never supplier cost).
3. Online order desk: pick, pack, ship and courier booking.
4. Finance verifies and activates supplier bank accounts; Procurement cannot change bank details.
5. Order status for website operations; no customer contact export.
6. Website-related tickets only (bugs, checkout problems).
7. POS receipts and cash-session close only.
8. Supplier payment status only.
9. Own department's budget vs actual (through the Department Manager overlay).
10. Super Administrator payroll access must be explicitly self-granted; the grant is audited and notifies the Directors.
11. Payroll Officer permission set inside HR; other HR staff see employment data but not salaries.

### 8.7 Segregation-of-duties rules

| ID | Rule |
|---|---|
| SOD-01 | Nobody approves their own request at any step. Enforced by the engine, not by convention. |
| SOD-02 | Supplier bank-detail changes need Finance verification (call-back) and notify the Finance Manager; whoever changed them cannot approve payments to that supplier for 30 days. |
| SOD-03 | Stock-count entry and count-variance approval are done by different people. |
| SOD-04 | Refund request, approval and payment involve at least two different people. |
| SOD-05 | Payment vouchers: preparer ≠ approver; above a threshold, two approvers. |
| SOD-06 | Prices below the margin floor need Director approval; requester ≠ approver. |
| SOD-07 | Granting a role that carries sensitive permissions needs a second Super Administrator or a Director to confirm (four eyes), and Directors are notified. |
| SOD-08 | POS voids and returns after a session closes need branch-manager approval; cashiers cannot approve their own cash variance. |
| SOD-09 | Manual journals: preparer ≠ poster. |
| SOD-10 | Only the Finance Manager closes a period; re-opening needs Director approval. |

### 8.8 Worked example (from the brief)

| | Marketing Executive | Finance Manager |
|---|---|---|
| Roles | Marketing Team (scope OWN/DEPARTMENT) + Employee | Finance Team + Department Manager overlay (Finance) + Employee |
| Can | `marketing.campaign.view` (department) · `marketing.campaign.create` · `marketing.campaign.edit` (own/assigned) · `finance.expense.create` (own, tagged to campaign) · `finance.budget.view` (approved budgets of own department) · `website.request.create` | `finance.*` (ALL) · `finance.budget_request.approve` (finance step) · `marketing.campaign.view` (budget fields) · `finance.supplier_payment.approve` (up to the Director threshold, e.g. BDT 2,00,000 — §9.2) |
| Cannot | Approve own requests (SOD-01) · `hr.payroll.*` · `finance.journal.*` · `finance.report.view_pnl` · `admin.user.*` | `website.*` except raising requests · `hr.payroll.view` unless granted · `admin.role.manage` |

### 8.9 How permissions are enforced

- **Every API endpoint declares its required permission.** Middleware returns 403 otherwise. An automated test fails the build if any route lacks a declaration — nothing is "open by default".
- **Data scope is applied in the query layer** (global query scopes): list endpoints can only ever return in-scope rows. A detail request for an out-of-scope record returns 404, so record IDs cannot be probed.
- **Field masking happens in the API serialization layer** (cost, salary, NID), so hidden values never reach the browser.
- **Limits** (amounts, discount %) and **SoD rules** are checked in domain services, including for imports and integrations.
- **The frontend receives a permission manifest** only to decide which menus and buttons to show — purely cosmetic.
- **Per-user permission cache** (Redis), invalidated whenever a role, assignment or override changes.
- **Every grant and revoke is audited.** A quarterly access-review report asks each department head to confirm their team's access. Time-bound grants expire automatically.

---

## 9. Workflow and approval engine

### 9.1 Concepts

- **Request type** — a kind of request a module registers with the engine (e.g., `EXPENSE_CLAIM`, `PURCHASE_REQUISITION`, `STOCK_ADJUSTMENT`). The business document (the "subject") stays in its own module; the engine only routes decisions.
- **Approval policy** — for one request type, the conditions under which it applies (amount range, department, branch, category) and an ordered list of **steps**. Policies are versioned: in-flight requests keep the version they started with.
- **Step** — who must decide: a role, a named user, the requester's line manager, the department head or the branch manager. Rule `ANY` (first approval wins) or `ALL`. Optional condition (e.g., "only if amount > BDT 5,00,000"), SLA in business hours, and an escalation role.
- **Actions** — approve, reject (reason required), return for changes (comment required), comment, delegate. Resubmission restarts the route.
- **History** — every action is stored permanently with time, actor, IP address, comment and a snapshot of the document's key fields.

```mermaid
stateDiagram-v2
  [*] --> Draft
  Draft --> Pending: submit
  Pending --> Pending: step approved, next step starts
  Pending --> Approved: last step approved
  Pending --> Rejected: any step rejects with reason
  Pending --> Returned: approver asks for changes
  Returned --> Pending: resubmit
  Pending --> Cancelled: requester withdraws
  Approved --> [*]
  Rejected --> [*]
  Cancelled --> [*]
```

### 9.2 Request types and default routes

Amounts are **illustrative placeholders** (BDT) to show the mechanism — management sets the real limits (Q-39).

| # | Request type | Initiator | Default route (sequential) | On approval |
|---|---|---|---|---|
| 1 | Leave application | Employee | Line manager → HR (only for leave > 3 days or special types) | Leave balance and attendance calendar updated |
| 2 | Expense claim / reimbursement | Employee | Line manager → Finance verification → Director if > 25,000 | Payable created; paid in the next payment run |
| 3 | Petty cash replenishment | Petty-cash custodian | Branch manager → Finance | Cash transfer voucher |
| 4 | Marketing budget request | Marketing executive | Marketing manager → Finance manager (budget check) → Director if > 1,00,000 or unbudgeted | Budget committed to the campaign |
| 5 | Campaign expense | Marketing executive | Marketing manager → Finance (within approved budget). Over budget → re-approval as #4 | Expense posted against the campaign |
| 6 | Purchase requisition | Any department | Department head → Procurement (sourcing) → Finance (budget/cash) → Director if > 5,00,000 | Converted to a purchase order |
| 7 | Purchase order and amendments | Procurement | Procurement manager → Director if > 5,00,000. An amendment raising value > 5% needs re-approval | PO sent to supplier |
| 8 | Supplier payment | Accounts officer | Finance manager → Director if > 2,00,000 (two bank signatories) | Payment executed and recorded |
| 9 | Supplier onboarding / bank-detail change | Procurement | Finance manager (verification call-back) | Supplier or bank account activated |
| 10 | Stock adjustment / write-off | Warehouse, branch or RMA staff | Location manager → Finance if value > 10,000 → Director if > 50,000 | Stock movement and ledger posted |
| 11 | Stock transfer | Branch or warehouse | Source location manager (standard replenishment can auto-approve) | Dispatch enabled |
| 12 | Price change | Sales, Procurement or Marketing | Sales head → Director if below margin floor or a drop > 15% | New price effective in POS and website |
| 13 | Discount above limit | Sales associate | Branch or sales manager, in real time (role limits e.g. 3% / 5% / 10%) | Discount applied |
| 14 | Return / refund | Sales or Support | Branch/sales manager (return) → Finance (refund) → Director if > 50,000 | Credit note; refund paid |
| 15 | Warranty exception (upgrade, refund, out-of-policy) | RMA technician | RMA manager → Sales head for refunds > 20,000 | Replacement issued or refund raised |
| 16 | Product listing (new or changed) | Website team or any requester | Catalog owner (data review) → automatic availability check → Website or Sales manager | Website team publishes |
| 17 | Website content or banner | Marketing or Website | Marketing manager (brand) → Website lead (technical) | Scheduled publish |
| 18 | Employee access request | Employee | Line manager → System admin (grant); sensitive permissions add a Director | Role or override granted, optionally time-bound |
| 19 | Dealer credit-limit change | Wholesale sales | Sales head → Finance manager | Credit limit updated |
| 20 | Manual journal | Accounts officer | Finance manager | Journal posted |
| 21 | Annual department budget | Department head | Finance manager → Director | Budget locked |

### 9.3 Workflow diagrams

**Marketing budget request (brief example 1)**

```mermaid
flowchart TB
  A["Marketing executive submits budget request<br/>campaign · amount · channels · expected ROI"] --> B{"Marketing manager"}
  B -->|return for changes| A
  B -->|reject| Z["Rejected with reason<br/>requester notified"]
  B -->|approve| C{"Finance manager<br/>budget available?"}
  C -->|reject| Z
  C -->|within budget and threshold| E["Approved<br/>budget committed to campaign"]
  C -->|over threshold or unbudgeted| D{"Director"}
  D -->|reject| Z
  D -->|approve| E
  E --> F["Finance records spend as it occurs<br/>budget vs actual updated"]
```

**New product listing (brief example 2)**

```mermaid
flowchart TB
  A["Website team or any department<br/>submits product listing request"] --> B["Catalog owner reviews data<br/>brand · category · specs · warranty · price"]
  B -->|incomplete| A
  B --> C{"Automatic checks<br/>SKU exists · price approved<br/>stock or pre-order allowed"}
  C -->|fail| A
  C -->|pass| D{"Website or sales manager"}
  D -->|reject| Z["Rejected with reason"]
  D -->|approve| E["Website team enriches content<br/>and publishes in WooCommerce"]
  E --> F["ERP links the WooCommerce product<br/>listing status Published<br/>stock and price sync starts"]
```

**Purchase requisition to purchase order**

```mermaid
flowchart TB
  A["Requisition<br/>any department or reorder suggestion"] --> B{"Department head"}
  B -->|reject| Z["Closed with reason"]
  B -->|approve| C["Procurement sources<br/>quotations and supplier selection"]
  C --> D{"Finance<br/>budget and cash check"}
  D -->|reject| Z
  D -->|approve| E{"Above director threshold?"}
  E -->|yes| F{"Director"}
  E -->|no| G["PO issued to supplier"]
  F -->|approve| G
  F -->|reject| Z
  G --> H["Goods receipt · supplier invoice · payment approval"]
```

**Stock adjustment / write-off**

```mermaid
flowchart LR
  A["Staff records adjustment<br/>reason · evidence photos"] --> B{"Location manager"}
  B -->|reject| Z["Rejected"]
  B -->|approve| C{"Value above finance threshold?"}
  C -->|no| P["Posted<br/>stock ledger and GL"]
  C -->|yes| D{"Finance manager"}
  D -->|reject| Z
  D -->|approve| E{"Above director threshold?"}
  E -->|no| P
  E -->|yes| F{"Director"}
  F -->|approve| P
  F -->|reject| Z
```

**Return and refund**

```mermaid
flowchart TB
  A["Return request<br/>from POS, order desk or support ticket"] --> B{"Within return window<br/>or dead on arrival?"}
  B -->|no| W["Route to warranty RMA<br/>or decline with reason"]
  B -->|yes| C{"Branch or sales manager<br/>approves the return"}
  C -->|reject| Z["Declined, customer notified"]
  C -->|approve| D["Item received and inspected<br/>restocked by condition"]
  D --> E{"Resolution"}
  E -->|exchange| X["Exchange invoice"]
  E -->|refund| F{"Finance approves refund<br/>Director above threshold"}
  F --> G["Refund to original method<br/>bKash · Nagad · card · cash"]
  G --> H["Credit note posted · WooCommerce refund recorded<br/>customer notified"]
```

**Leave and access requests** follow the simple two-step routes in the table above (rows 1 and 18).

### 9.4 Engine rules

| ID | Rule |
|---|---|
| WF-01 | If the resolved approver is the requester, the step routes to the requester's own manager (or the next step, per policy). Self-approval is impossible. |
| WF-02 | Rejection requires a reason; "return for changes" requires a comment. |
| WF-03 | Approved documents are locked. Material changes (amount up > 5%, new lines, different supplier) trigger re-approval. |
| WF-04 | Each step has an SLA (default 24 business hours): reminder at 50%, escalation at 100%. Nothing is auto-approved except explicitly configured low-risk types (e.g., standard replenishment transfers). |
| WF-05 | Delegation is time-bound, cannot target the requester, and is shown as "approved by X on behalf of Y". |
| WF-06 | In-flight requests keep the policy version they started with. |
| WF-07 | Approvals work from a mobile browser. Email links open the ERP after login — there is no approve-by-email-click. |
| WF-08 | SLA clocks follow each branch's working calendar. |
| WF-09 | Bulk approval is allowed only for low-risk types (leave, standard transfers). |
| WF-10 | Approval analytics (time per step and approver) expose bottlenecks to management. |

---

## 10. Notifications and communication

### 10.1 Channels

| Channel | Use | Phase |
|---|---|---|
| In-app notification center + real-time badge (WebSocket) | All staff notifications | Ph1 |
| Email (transactional provider, company domain with SPF/DKIM/DMARC) | Approvals, security events, daily digests, scheduled reports | Ph1 |
| SMS (Bangladeshi gateway, approved sender ID) | Customers: order, pre-order and RMA status. Staff: optional critical alerts | Ph3 |
| WhatsApp Business Platform | Customer notifications and a support inbox | Future |
| Browser push (PWA) | Approvals and tasks on mobile | Future |

Bangla SMS is sent as Unicode, which fits fewer characters per segment (70 instead of 160), so it costs more — templates should be kept short.

### 10.2 Event → recipient matrix

| Event | Recipients | Channel | Timing |
|---|---|---|---|
| Task assigned, or @mentioned in a comment | Assignee / mentioned user | In-app (+ email if unread after 1 h) | Immediate |
| Task due in 24 h; task overdue | Assignee; overdue also to their manager | In-app + daily digest | Scheduled |
| Approval requested | Current approvers | In-app + email | Immediate; reminder at 50% of SLA |
| Approval approved / rejected / returned | Requester and watchers | In-app + email | Immediate |
| Low stock / reorder suggestion | Procurement and location manager | In-app digest | Daily 09:00; immediate for critical SKUs |
| Transfer dispatched, received, or with discrepancy | Sending and receiving locations | In-app | Immediate |
| Website sync or webhook failure | Website team and on-call developer | In-app + email (rate-limited) | Immediate |
| Budget at 80% / 100%, large payment, cash variance, overdue receivables | Finance manager, department head | In-app + email | Immediate or daily |
| Pre-order approaching its 60-day limit (day 45) | Sales and Procurement | In-app | Daily |
| RMA case at risk of SLA breach | RMA manager | In-app | Daily |
| RMA or order status change | Customer | SMS (Ph3) | Immediate |
| Security: new-device login, password or MFA change, role change | The user (+ admins for role changes) | Email + in-app | Immediate |
| Company / department announcement | Targeted audience | In-app banner (+ email if acknowledgment is mandatory) | Scheduled |
| Leave approved | Employee; team calendar | In-app | Immediate |

### 10.3 Rules

- Users choose channels per notification type, except mandatory ones (approvals, security).
- Non-urgent items are batched into a daily digest; quiet hours apply to non-urgent email.
- Repeated events are de-duplicated and aggregated (one low-stock digest, not one alert per SKU).
- A notification link never grants access — the target page re-checks permissions.
- Read notifications are kept for 90 days; unread ones for one year.

### 10.4 Announcements

Audience targeting (company, department, branch, role or named users), scheduled publish and expiry, pinning, and **mandatory acknowledgment** with a "who has not read this" report — useful for policy changes such as a new return policy.

---

## 11. Functional requirements (FRS)

Each requirement has an ID, a phase and acceptance notes where useful. The approval engine's requirements are in §9 and notifications in §10.

### 11.1 Administration and platform (ADM / PLT)

| ID | Requirement | Phase |
|---|---|---|
| FR-ADM-01 | User accounts: invite by email, activate, deactivate, lock/unlock, force password reset. Deactivation revokes all sessions and API tokens immediately. | Ph1 |
| FR-ADM-02 | Link each user to an employee record; users without one (auditor, service accounts) are flagged. | Ph1 |
| FR-ADM-03 | Organization setup: legal entity, branches, stock locations, departments (hierarchical), designations. | Ph1 |
| FR-ADM-04 | Roles and permissions UI: create or clone roles, set permissions with data scope and limits, preview a user's effective permissions ("view as role" — no impersonation of real users). | Ph1 |
| FR-ADM-05 | Scoped role assignment (company, department, branch, location) with optional expiry. | Ph1 |
| FR-ADM-06 | Access request workflow (employee → line manager → admin) with four-eyes confirmation for sensitive permissions (SOD-07). | Ph1 |
| FR-ADM-07 | Approval policy editor: request types, conditions, steps, thresholds, SLAs, escalations, versioning. | Ph1 |
| FR-ADM-08 | System settings: company profile (name, BIN, TIN, addresses, logo), fiscal years and periods, currency, document number series, security policy (password, session timeout, MFA enforcement). | Ph1 |
| FR-ADM-09 | Audit log viewer with filters (user, module, record, action, date range) and permission-gated export. | Ph1 |
| FR-ADM-10 | Login history and active sessions; admins can end any session. | Ph1 |
| FR-ADM-11 | Announcements with targeting, scheduling, pinning and mandatory acknowledgment. | Ph1 |
| FR-ADM-12 | Bulk import tools (Excel/CSV templates with validation and preview) for master data and opening balances. | Ph1–Ph2 |
| FR-ADM-13 | Activity monitoring: per-user timeline of in-system actions, dormant-account report (no login in 30 days), alerts on unusual activity (mass export, after-hours privileged actions). Covers in-system activity only — no keystroke or screen tracking — and is disclosed to employees. | Ph2 |
| FR-ADM-14 | Quarterly access review: each department head confirms or revokes their team's access. | Ph2 |
| FR-ADM-15 | Single sign-on with the company's Google Workspace or Microsoft 365, if used (Q-54). | Future |

### 11.2 Tasks and projects (TSK)

| ID | Requirement | Phase |
|---|---|---|
| FR-TSK-01 | Create tasks with title, rich-text description, priority (Low/Medium/High/Urgent), start and due dates, labels, attachments and checklist. | Ph1 |
| FR-TSK-02 | Assign to one employee, or to a department queue for the department manager to triage. | Ph1 |
| FR-TSK-03 | Statuses: Pending → Assigned → In Progress → Under Review → Completed, plus On Hold and Rejected (from the brief) and **Cancelled** (proposed, D-12). Hold, reject and cancel require a reason. | Ph1 |
| FR-TSK-04 | Comments with @mentions, watchers, and a full history of field changes. | Ph1 |
| FR-TSK-05 | Progress (percentage or checklist-derived); optional estimate. | Ph1 |
| FR-TSK-06 | Projects/boards per department; list, Kanban and calendar views; filters and saved views. | Ph1 |
| FR-TSK-07 | Optional reviewer sign-off before a task can be completed; "changes requested" sends it back to In Progress. | Ph1 |
| FR-TSK-08 | Reminders 24 h before due; daily overdue digest to assignee and manager. | Ph1 |
| FR-TSK-09 | Link a task to any record (product, order, campaign, ticket, RMA case, website request). The link does **not** grant access to that record. | Ph1 |
| FR-TSK-10 | Cross-department tasks are visible only to the creator, assignee, watchers and the two departments' managers. | Ph1 |
| FR-TSK-11 | Department task dashboards: open, overdue, completed, cycle time, by assignee. | Ph1 |
| FR-TSK-12 | Task templates and recurring tasks (weekly cycle count, monthly VAT preparation, plugin updates, onboarding checklists). | Ph2 |
| FR-TSK-13 | Subtasks and dependencies. | Ph2 |
| FR-TSK-14 | Time tracking and Gantt view. | Future |

### 11.3 Product catalog and pricing (CAT)

| ID | Requirement | Phase |
|---|---|---|
| FR-CAT-01 | Product master: name, brand, category, type (standard, variable, bundle, service), HS code, VAT code, unit of measure, warranty policy, serial-tracking mode (none / at sale / at receipt), lifecycle status. | Ph2 |
| FR-CAT-02 | Variants (SKUs) with attributes (colour, switch type, size); every variant has a unique SKU; weight and dimensions for couriers. | Ph2 |
| FR-CAT-03 | Several barcodes per SKU (manufacturer EAN/UPC plus internal Code 128); single or bulk label printing, including straight from a goods receipt. | Ph2 |
| FR-CAT-04 | Brands (flagging officially distributed brands such as Ajazz) and a category tree, both mapped to website categories. | Ph2 |
| FR-CAT-05 | Price lists (Retail, Online, Dealer tiers, Corporate) with effective dates and full price history. | Ph2 |
| FR-CAT-06 | Price-change requests with approval when below the margin floor or above a % change; approved changes flow to POS and website automatically. | Ph2 |
| FR-CAT-07 | Margin guard: warn or block selling below landed cost + minimum margin (per category), unless approved. | Ph2 |
| FR-CAT-08 | Bundles and combo packs: components and quantities; selling a bundle deducts component stock. | Ph2 |
| FR-CAT-09 | Duplicate detection (similar name, SKU or barcode) when creating products. | Ph2 |
| FR-CAT-10 | Bulk create/update from Excel with validation and preview. | Ph2 |
| FR-CAT-11 | Discontinued / end-of-life handling: block new purchases, sell through remaining stock. | Ph3 |
| FR-CAT-12 | Category-specific specification templates (feed web content and comparison). | Ph4 |

### 11.4 Inventory and warehouse (INV)

| ID | Requirement | Phase |
|---|---|---|
| FR-INV-01 | Multi-location stock (warehouse, showroom, display, defective, quarantine, RMA spares, in-transit) with real-time on-hand, reserved and available quantities. | Ph2 |
| FR-INV-02 | Immutable stock ledger: every change is a movement linked to a source document; quantities are never edited directly. | Ph2 |
| FR-INV-03 | Availability lookup across all locations for any SKU (quantities only for roles without `view_cost`). | Ph2 |
| FR-INV-04 | Stock transfers: request → approve → dispatch (scan) → in transit → receive (scan), with discrepancy handling and a transfer challan (Mushak 6.5 if required). | Ph2 |
| FR-INV-05 | Stock adjustments with reason codes, evidence photos and value-based approval. | Ph2 |
| FR-INV-06 | Stock counts (full, cycle, spot) with snapshot, optional blind counting, variance review, approval and posting. | Ph2 |
| FR-INV-07 | Serial-number tracking per product setting, with full history: receipt → transfers → sale → RMA → supplier. | Ph2 |
| FR-INV-08 | Reservations for confirmed orders and approved transfers, released automatically on cancellation or expiry. | Ph2 |
| FR-INV-09 | Reorder levels per SKU and location; daily low-stock digest, immediate alerts for critical SKUs; reorder suggestions to Procurement. | Ph2 |
| FR-INV-10 | Damaged, defective and returned stock kept in non-sellable locations, with disposition: repair, return to supplier, write-off or sell as open-box. | Ph2 |
| FR-INV-11 | Valuation by moving weighted average (D-05); valuation report by location, category and brand as at any date. | Ph2 |
| FR-INV-12 | Reports: stock on hand, movement history, stock aging, slow and non-moving stock. | Ph2 |
| FR-INV-13 | Negative stock blocked by default (D-13), configurable per location. | Ph2 |
| FR-INV-14 | Opening stock import with cost at go-live. | Ph2 |
| FR-INV-15 | Demo, display and review-unit loans (influencers, reviewers, staff, dealers) with due-back tracking. | Ph3 |
| FR-INV-16 | Assembly orders (PC builds, custom keyboards, kits): pick components, record component serials, assemble, QC, output product or service line. | Ph3 |
| FR-INV-17 | ABC classification and days-of-cover. | Ph4 |
| FR-INV-18 | Bin locations, wave picking, mobile scanning app (PWA with camera scanning). | Future |

### 11.5 Procurement, suppliers and import (PRC)

| ID | Requirement | Phase |
|---|---|---|
| FR-PRC-01 | Supplier master (local, foreign, service, C&F agent, courier): contacts, brands supplied, payment terms, BIN/TIN, documents. Bank-account changes need Finance verification (SOD-02). | Ph2 |
| FR-PRC-02 | Purchase requisitions for stock and non-stock items from any department, with approval. | Ph2 |
| FR-PRC-03 | Purchase orders from requisitions, reorder suggestions or directly; approval by amount; PDF/email to supplier; amendments versioned with re-approval. | Ph2 |
| FR-PRC-04 | Goods receipts against POs: partial receipts, tolerance checks, QC rejections, serial capture, label printing; stock posted on receipt. | Ph2 |
| FR-PRC-05 | Supplier invoices with three-way match (PO – receipt – invoice) and variance flags. | Ph2 |
| FR-PRC-06 | Expected delivery dates and overdue-PO alerts. | Ph2 |
| FR-PRC-07 | Purchase history by supplier and product; last purchase price. | Ph2 |
| FR-PRC-08 | Supplier returns with debit notes (Mushak 6.8). | Ph2 |
| FR-PRC-09 | Foreign-currency POs (USD, CNY) with exchange rates at order, payment and receipt. | Ph2 |
| FR-PRC-10 | Supplier quotations (RFQ) and comparison, with selection justification. | Ph3 |
| FR-PRC-11 | Import shipments: LC/TT details, shipping documents, ETD/ETA milestones, Bill of Entry, C&F agent, status tracking. | Ph2 basic, Ph4 full |
| FR-PRC-12 | Landed-cost allocation of duties, taxes, freight, C&F and bank charges to receipt lines (by value, quantity or weight); recoverable VAT kept separate; product cost updated. | Ph2 manual, Ph4 automated |
| FR-PRC-13 | Supplier performance: on-time delivery, fill rate, defect/RMA rate, price variance. | Ph4 |

### 11.6 Sales and orders (SAL)

| ID | Requirement | Phase |
|---|---|---|
| FR-SAL-01 | Branch POS: barcode scan, product search, customer lookup by phone, split payments (cash, card, MFS), discounts within role limits (manager approval above), serial capture, warranty printed on receipt, 80 mm receipt and A4 invoice, returns and exchanges per policy. | Ph2 |
| FR-SAL-02 | POS sessions: open with float, cash in/out, close with denomination count, variance approval, day-end summary by payment method. | Ph2 |
| FR-SAL-03 | Sales orders for phone, Facebook, WhatsApp, Instagram, wholesale and corporate channels, with source attribution. | Ph2 |
| FR-SAL-04 | Website orders imported automatically with two-way status sync (§16). | Ph2 |
| FR-SAL-05 | Order states: Pending confirmation → Confirmed → Picking → Packed → Shipped → Delivered → Completed, plus On hold, Cancelled and Returned; full history. | Ph2 |
| FR-SAL-06 | COD confirmation: log call outcomes; auto-cancel after N failed attempts (configurable). | Ph2 |
| FR-SAL-07 | Invoices in a Mushak 6.3-compliant layout (validated by the VAT consultant); posted invoices are immutable; same-day cancellation only before day close and with approval; otherwise credit notes. | Ph2 |
| FR-SAL-08 | Payment status (unpaid, partial, paid, refunded); several payments per order; advances and deposits. | Ph2 |
| FR-SAL-09 | Fulfillment: pick list, scan-to-verify packing, courier assignment, consignment number, delivery status. | Ph2 |
| FR-SAL-10 | Cancellations with reasons; stock released; refund raised if prepaid. | Ph2 |
| FR-SAL-11 | Returns and refunds with approval; restock to the right location by condition. | Ph2 |
| FR-SAL-12 | Quick customer creation at POS (name + phone), shared with CRM. | Ph2 |
| FR-SAL-13 | Free gifts and promotional items as zero-price lines that deduct stock and charge cost to marketing. | Ph2 |
| FR-SAL-14 | Sales reports by day, branch, channel, category, brand, salesperson and product; margin only with `view_margin`. | Ph2 |
| FR-SAL-15 | Courier API booking and tracking; COD remittance import and automatic reconciliation. | Ph3 |
| FR-SAL-16 | Quotations for corporate and dealer customers, converted to orders; validity and PDF. | Ph3 |
| FR-SAL-17 | Dealer accounts: dealer price lists, credit limit and credit-days enforcement, statements, aging. | Ph3 |
| FR-SAL-18 | Pre-orders: queue linked to inbound POs/shipments, deposit tracking, 60-day SLA alerts, automatic customer notification on arrival. | Ph3 |
| FR-SAL-19 | COD risk flags: blocklist, repeated returns to origin, advance required above a value. | Ph3 |
| FR-SAL-20 | Sales targets and incentive calculation (if used, Q-19). | Ph4 |
| FR-SAL-21 | Offline-capable POS (PWA with a local queue). | Future (D-10) |

### 11.7 Finance and accounting (FIN)

| ID | Requirement | Phase |
|---|---|---|
| FR-FIN-01 | Chart of accounts (template agreed with the auditor); fiscal years (July–June default) and monthly periods with locking. | Ph2 |
| FR-FIN-02 | Double-entry journal engine; automatic postings from sales, returns, receipts, supplier invoices, payments, expenses and adjustments; manual journals with approval. | Ph2 |
| FR-FIN-03 | Posting rules configured through an account-mapping table — changing an account needs no code change. | Ph2 |
| FR-FIN-04 | Payment accounts: branch cash drawers, petty cash, bank accounts, MFS wallets, gateway, card and courier clearing accounts. | Ph2 |
| FR-FIN-05 | Customer receipts and allocation to invoices/orders; receivables ledger, aging and statements. | Ph2 |
| FR-FIN-06 | Supplier invoices, payables ledger and aging; supplier payments with approval; TDS/VDS withheld at payment; certificate register. | Ph2 |
| FR-FIN-07 | Expenses by category with receipts, tagged to department, branch and campaign; approval and payment. | Ph2 |
| FR-FIN-08 | Employee reimbursements (expense claims) with approval and payment. | Ph1 request, Ph2 payment |
| FR-FIN-09 | Petty cash (imprest) per branch: vouchers, replenishment requests, reconciliation. | Ph2 |
| FR-FIN-10 | Daily cash and bank books; daily financial summary (collections by method, expenses, deposits). | Ph2 |
| FR-FIN-11 | Multi-currency supplier invoices and payments with realized FX gain/loss. | Ph2 |
| FR-FIN-12 | Department budgets (annual, by month and expense category), budget requests, commitments, budget vs actual, alerts at 80% and 100%, optional hard stop. | Ph4 |
| FR-FIN-13 | Bank reconciliation from imported statements (CSV/Excel) with auto-match rules. | Ph4 |
| FR-FIN-14 | Gateway (SSLCommerz), MFS and EMI settlement reconciliation including fees; courier COD reconciliation (with FR-SAL-15). | Ph3–Ph4 |
| FR-FIN-15 | Financial reports: trial balance, P&L by branch, department and channel, balance sheet, cash flow, monthly and yearly with comparatives. | Ph2 TB, Ph4 full |
| FR-FIN-16 | VAT: output and input VAT, Mushak 6.1/6.2/6.2.1 registers, 6.7/6.8 notes, 6.5 challans, 6.6 VDS certificates, monthly return (9.1) workpaper. | Ph4 (registers from Ph2 data) |
| FR-FIN-17 | Customer deposits and advances (pre-orders) held as liabilities and applied on invoicing. | Ph3 |
| FR-FIN-18 | Fixed-asset register and depreciation; post-dated cheque management; loans. | Future |

**Automatic posting rules (illustrative — to be agreed with the auditor)**

| Business event | Debit | Credit |
|---|---|---|
| POS cash sale | Branch cash drawer | Sales revenue; Output VAT |
| — cost of that sale | COGS | Inventory (moving average cost) |
| Online prepaid payment received before invoicing | Gateway / MFS clearing | Customer advances |
| Online order invoiced | Customer advances, or courier COD receivable for COD orders | Sales revenue; Output VAT |
| Courier COD remittance | Bank; delivery expense; COD charges | Courier COD receivable |
| Gateway settlement | Bank; gateway fees | Gateway clearing |
| Goods receipt | Inventory | Goods received not invoiced (GRNI) |
| Supplier invoice | GRNI; Input VAT (if creditable) | Accounts payable |
| Landed cost charge | Inventory (or COGS if already sold) | Accounts payable (C&F agent, customs, bank) |
| Supplier payment | Accounts payable | Bank; TDS payable; VDS payable |
| Approved expense | Expense account (department/branch/campaign tags) | Cash, bank, petty cash or payable |
| Stock write-off | Inventory shrinkage expense | Inventory |
| Warranty replacement from stock | Warranty expense, or supplier-claim receivable if claimable | Inventory |
| Supplier claim settled with units | Inventory | Supplier-claim receivable |
| Sales return | Sales returns; Output VAT | Customer receivable or refund payable |
| Payroll (Ph5) | Salary expense by department | Salaries payable; TDS payable |

### 11.8 Customer support and CRM (CRM)

| ID | Requirement | Phase |
|---|---|---|
| FR-CRM-01 | Customer 360: contacts, addresses, orders, invoices, payments, RMA cases, tickets, interactions, feedback, tags, consent. | Ph3 |
| FR-CRM-02 | Duplicate detection by normalized phone; audited merge. | Ph3 |
| FR-CRM-03 | Tickets from every channel (phone, Facebook, WhatsApp, email, walk-in, website) logged by staff; category, priority, SLA, assignment, status. | Ph3 |
| FR-CRM-04 | Ticket conversation log (inbound, outbound, internal notes). | Ph3 |
| FR-CRM-05 | Escalation rules: SLA breach → supervisor; serious complaints → management. | Ph3 |
| FR-CRM-06 | From a ticket, see the customer's orders and RMA status (read-only, per permission). | Ph3 |
| FR-CRM-07 | Follow-ups as tasks linked to the customer or ticket, with reminders. | Ph3 |
| FR-CRM-08 | Create a return or warranty claim directly from a ticket. | Ph3 |
| FR-CRM-09 | Product inquiries and back-in-stock requests; customers notified automatically when stock arrives. | Ph3 |
| FR-CRM-10 | Feedback and CSAT (post-resolution SMS survey link). | Ph3 |
| FR-CRM-11 | Reports: volume, first response, resolution time, SLA compliance, CSAT, top complaint categories, agent performance. | Ph3 |
| FR-CRM-12 | Omnichannel inbox (Messenger and WhatsApp Business integration). | Future |

### 11.9 Warranty and RMA (RMA)

| ID | Requirement | Phase |
|---|---|---|
| FR-RMA-01 | Warranty registered automatically at sale (per serial or invoice line) with start/end dates and policy; lookup by serial, invoice or phone. | Ph3 (serials captured from Ph2) |
| FR-RMA-02 | Intake at the RMA center, branch drop-off, courier or dealer: checklist (accessories, box, sticker/seal, physical damage), photos, printed intake slip with RMA number and QR code. | Ph3 |
| FR-RMA-03 | Eligibility check (in warranty, void conditions) with override approval. | Ph3 |
| FR-RMA-04 | Case states and SLA timers per §7.3d. | Ph3 |
| FR-RMA-05 | Repairs: diagnosis, technician, time, parts consumed from RMA spares stock. | Ph3 |
| FR-RMA-06 | Replacement: issue from stock; defective unit into the DEFECTIVE location; approval when the replacement differs (upgrade/alternative) or a refund is given instead. | Ph3 |
| FR-RMA-07 | Supplier claims: batch defective units per supplier, track dispatch and response, receive replacement units or credit notes, reconcile. | Ph3 |
| FR-RMA-08 | Customer notifications at intake, ready-for-pickup and delivery (SMS/email). | Ph3 |
| FR-RMA-09 | Paid repairs: quote, customer acceptance, invoice, payment. | Ph3 |
| FR-RMA-10 | Dealer claims recorded by staff, with dealer as the source. | Ph3 |
| FR-RMA-11 | Branch drop-off: automatic transfer to the RMA center and back to the branch for pickup. | Ph3 |
| FR-RMA-12 | Full warranty history per serial. | Ph3 |
| FR-RMA-13 | Reports: volume and defect rate by brand/product/supplier, turnaround, SLA breaches, warranty cost, supplier recovery rate. | Ph3 |
| FR-RMA-14 | Self-service warranty status lookup (website) and dealer claim portal. | Future |

### 11.10 Marketing (MKT)

| ID | Requirement | Phase |
|---|---|---|
| FR-MKT-01 | Campaigns: objective, channels, dates, featured products, target KPIs, budget, owner, team, status. | Ph4 |
| FR-MKT-02 | Budget requests to Finance (§9.3); approved budget becomes a commitment. | Ph4 |
| FR-MKT-03 | Campaign spend (ads, boosts, influencer fees, printing) recorded against the campaign with receipts; over-budget spend needs re-approval. | Ph4 |
| FR-MKT-04 | Social media content calendar: posts, reels, videos, banners per platform; draft → review → approved → scheduled → published (with URL). | Ph4 |
| FR-MKT-05 | Creative asset library with versions, tags, usage rights and approval status. | Ph4 |
| FR-MKT-06 | Promotions (discounts, coupons, bundles, free gifts) linked to campaigns and pushed to POS and website. | Ph4 |
| FR-MKT-07 | Promotion requests to the Website team (banners, landing pages, product highlights) via the website request intake. | Ph4 |
| FR-MKT-08 | Influencer management: profiles, rates, deliverables, review units (stock loans), payments, results. | Ph4 |
| FR-MKT-09 | Campaign metrics by manual entry or CSV import; coupon-attributed sales from the ERP; ROI/ROAS. | Ph4 |
| FR-MKT-10 | Product promotion requests from other departments (e.g., clear slow-moving stock). | Ph4 |
| FR-MKT-11 | Automatic metric sync from Meta Ads and GA4. | Ph5 |
| FR-MKT-12 | Reports: spend vs budget, ROI by campaign/channel, content output, influencer ROI. | Ph4 |

### 11.11 Website and e-commerce (WEB)

| ID | Requirement | Phase |
|---|---|---|
| FR-WEB-01 | Product ↔ WooCommerce mapping and listing status per product (not listed, draft, published, hidden). | Ph2 |
| FR-WEB-02 | Sync health view: last stock and price push, failed items, retry (from INT). | Ph2 |
| FR-WEB-03 | Category and brand mapping management (ERP ↔ WooCommerce). | Ph2 |
| FR-WEB-04 | Request intake from all departments: product listing, product-information update, content update, banner/landing page, feature request, bug report — with triage, approval and SLA. | Ph4 |
| FR-WEB-05 | Listing content checklist (images, specs, description, SEO) before publishing. | Ph4 |
| FR-WEB-06 | Banners and promotional content: scheduling and approval. | Ph4 |
| FR-WEB-07 | Development task board (bug and feature types, severity, environment, optional sprints) on the task engine. | Ph1 board, Ph4 types |
| FR-WEB-08 | Bug tracking: severity, steps to reproduce, screenshots, browser/device, fix version. | Ph4 |
| FR-WEB-09 | Deployment records: what, when, who, version, linked tasks, rollback. | Ph4 |
| FR-WEB-10 | Maintenance records: core, plugin and theme updates, backups, security scans. | Ph4 |
| FR-WEB-11 | Downtime and incident records; an uptime monitor webhook opens incidents automatically. | Ph4 |
| FR-WEB-12 | Website analytics dashboard: online orders and revenue from the ERP; sessions and conversion from GA4 later. | Ph4 / Ph5 |
| FR-WEB-13 | Approval for price-sensitive or policy content changes. | Ph4 |
| FR-WEB-14 | Performance monitoring (Core Web Vitals via PageSpeed/CrUX). | Future |

### 11.12 Human resources (HR)

| ID | Requirement | Phase |
|---|---|---|
| FR-HR-01 | Leave types, quotas, balances, applications and approvals; team leave calendar; company and branch holiday calendars. | Ph1 |
| FR-HR-02 | Employee profiles (personal, job, emergency contacts), employee codes; core fields in Ph1, complete profile in Ph5. | Ph1 / Ph5 |
| FR-HR-03 | Onboarding and offboarding checklists (accounts, documents, equipment, training; access revocation, asset return, final settlement). | Ph1 templates, Ph5 full |
| FR-HR-04 | Job history: promotions, transfers, designation changes. | Ph5 |
| FR-HR-05 | Attendance from devices or import, web check-in for office staff, manual corrections with approval, late/absent rules, branch shift rosters. | Ph5 |
| FR-HR-06 | Employee documents with expiry alerts and restricted access. | Ph5 |
| FR-HR-07 | Performance reviews: cycles, goals/KPIs, self and manager review, ratings, acknowledgment. | Ph5 |
| FR-HR-08 | Work schedules and weekly offs per branch. | Ph5 |
| FR-HR-09 | Payroll (restricted): salary structures, monthly run using attendance and leave, festival bonuses, TDS, advances, payslips, bank/MFS payment file, GL posting. | Ph5 |
| FR-HR-10 | HR reports: headcount, turnover, attendance, leave, lateness trends. | Ph5 |
| FR-HR-11 | Employee self-service: profile, leave, attendance, own payslips, policies. | Ph1 partial, Ph5 full |

Leave types and quotas are seeded with Bangladesh Labour Act defaults and validated by HR before use (Q-44).

### 11.13 Reporting and analytics (RPT)

| ID | Requirement | Phase |
|---|---|---|
| FR-RPT-01 | Role-based dashboards (§19). | Ph1 basic, Ph2+ |
| FR-RPT-02 | Standard reports per module, filterable by date range, branch, department, employee, channel, brand and category. | Each phase |
| FR-RPT-03 | Export to Excel and PDF; large exports run in the background; exports are permission-gated and audited; personal-data exports need a special permission. | Ph1 |
| FR-RPT-04 | Scheduled email reports (daily sales summary to Directors, weekly receivables aging). | Ph4 |
| FR-RPT-05 | Comparisons (month on month, year on year), top and bottom performers. | Ph4 |
| FR-RPT-06 | Reports obey the same row- and field-level security as screens. | Ph1 |
| FR-RPT-07 | Self-service BI on a read replica for analysts. | Future |

### 11.14 Integration hub (INT)

| ID | Requirement | Phase |
|---|---|---|
| FR-INT-01 | Map existing WooCommerce products and variations to ERP SKUs (match by SKU, then manual review). | Ph2 |
| FR-INT-02 | Event-driven, batched stock push and a nightly full reconciliation with a drift report. | Ph2 |
| FR-INT-03 | Price push on approved price changes. | Ph2 |
| FR-INT-04 | Order import via signed webhooks with polling fallback; idempotent. | Ph2 |
| FR-INT-05 | Order status and tracking-note push; refund records. | Ph2 |
| FR-INT-06 | Customer upsert from orders (match by phone, then email). | Ph2 |
| FR-INT-07 | Monitoring: sync logs, errors, retries, dead-letter queue, alerts; manual re-sync per item. | Ph2 |
| FR-INT-08 | Feature flag per integration, with a documented manual fallback. | Ph2 |
| FR-INT-09 | Courier, SMS, settlement-file and analytics connectors as phased in §16. | Ph3–Ph5 |
| FR-INT-10 | Credentials encrypted at rest, least privilege, rotation procedure. | Ph2 |

---

## 12. Non-functional requirements (NFR)

Design targets are deliberately generous compared with the likely volumes (A-02, A-05), so growth does not force a redesign.

| ID | Category | Requirement | Target / measure |
|---|---|---|---|
| NFR-01 | Performance | Typical screens and API reads | p95 < 300 ms server time; writes p95 < 800 ms |
| NFR-02 | Performance | POS: scan to line added; checkout to receipt | < 300 ms; < 2 s p95 |
| NFR-03 | Performance | Global search (SKU, serial, phone, document number) | < 500 ms p95 |
| NFR-04 | Performance | Interactive reports over ≤ 12 months of data | < 5 s; anything heavier runs as a background export |
| NFR-05 | Capacity | Design envelope | 300 named / 100 concurrent users; 50,000 SKUs; 10,000 orders on campaign peak days (≈10× normal); 20 million stock movements over 5 years |
| NFR-06 | Availability | Business hours 09:00–22:00 Asia/Dhaka | 99.5% monthly; planned maintenance outside business hours with notice |
| NFR-07 | Reliability | Recovery point / recovery time objectives | RPO ≤ 15 min; RTO ≤ 4 h |
| NFR-08 | Reliability | External integration failure | Never blocks POS, orders or posting; work is queued and retried |
| NFR-09 | Data integrity | Stock, money and documents | Database constraints, transactional posting, balanced journals, immutable posted documents, nightly integrity checks (§15.5) |
| NFR-10 | Security | Verification standard | OWASP ASVS Level 2; independent penetration test before MVP go-live |
| NFR-11 | Security | Strong authentication | MFA mandatory for privileged and finance/HR roles; available to everyone |
| NFR-12 | Auditability | Sensitive actions | 100% of financial, stock, permission, approval and export actions audited; audit log is append-only |
| NFR-13 | Privacy | PDPO 2025 alignment | Data classification, minimization, consent, retention, access logging, breach response plan |
| NFR-14 | Usability | Daily efficiency | Frequent actions ≤ 3 clicks from the dashboard; full keyboard and barcode-scanner operation in POS and warehouse screens |
| NFR-15 | Usability | Consistency | One design system; every module uses the same list → detail → action patterns |
| NFR-16 | Accessibility | Standard | WCAG 2.2 AA for core flows (contrast, keyboard access, labels) |
| NFR-17 | Localization | Formats and language | BDT and lakh/crore formatting, DD/MM/YYYY, Asia/Dhaka; English UI with i18n-ready strings; Bangla on customer documents and SMS |
| NFR-18 | Compatibility | Clients and devices | Current Chrome and Edge (primary), Firefox; Windows PCs at branches; tablets for warehouse; responsive phone layouts for approvals and tasks; 80 mm thermal and A4 printers; HID barcode scanners |
| NFR-19 | Maintainability | Code quality | Enforced module boundaries; static analysis in CI; ≥ 80% line coverage for finance, inventory and authorization code; architecture decision records |
| NFR-20 | Maintainability | Documentation | OpenAPI spec for every endpoint; admin runbooks; user guides per role |
| NFR-21 | Observability | Insight into production | Structured logs, error tracking, metrics, uptime checks, queue-lag and backup-success alerts |
| NFR-22 | Scalability | Growth path | Add a branch, warehouse or department by configuration; horizontal scaling of web and queue workers; read replica for reporting |
| NFR-23 | Data retention | Records | Financial and tax records retained for the longest applicable statutory period (auditor to confirm); never hard-deleted |

---

# Part C — Technical architecture

## 13. Architecture decisions

### 13.1 Modular monolith, not microservices (recommended)

| | Modular monolith (recommended) | Microservices |
|---|---|---|
| Fit for team size (A-09) | One codebase, one deployment — manageable by 3–5 developers | Needs DevOps maturity and more people |
| Transactions | A sale updates stock, ledger and warranty atomically in one database transaction | Needs distributed sagas for every cross-module action |
| Operating cost | One application + one database | Many services, brokers, monitoring |
| Module isolation | Enforced by code structure and architecture tests | Enforced by the network |
| Future flexibility | Modules talk through interfaces and events, so one can be extracted later if it ever needs separate scaling | Built in from the start |

**Decision:** one Laravel application organized into modules (§14.3), one PostgreSQL database with module-owned tables, a queue for asynchronous work, and separate worker processes for integrations. Services can be extracted later if there is a proven need — none is expected for an organization of this size.

### 13.2 Build vs adopt (D-01 — needs a management decision)

| Option | Pros | Cons |
|---|---|---|
| **A. Custom build (this document)** | Fits Tech Diversity's workflows exactly (dealer RMA, COD, Mushak, campaigns, website ops); full control; no per-user licences | 14–16 months for the planned scope; the company owns maintenance forever; accounting correctness must be engineered |
| **B. Adopt an open-source ERP (e.g., ERPNext) and customize** | Inventory, accounting, HR, CRM and workflows exist on day one; faster start | Bangladesh VAT, courier and COD flows still need custom work; upgrades fight customizations; UX is generic; Python/Frappe skills are rarer locally |
| **C. Hybrid** — custom operations ERP, keep an existing accounting package | Fast operations win; accountants keep a familiar tool | Two ledgers to reconcile; finance reporting stays split |

**Recommendation:** Option A, **provided** a dedicated team (≈4 developers + QA + product owner) is committed for at least 15 months (Q-02). If that commitment is not possible, run a two-week ERPNext proof-of-concept on inventory and accounting with real data before deciding.

### 13.3 Technology stack (D-02)

| Layer | Recommendation | Why | Alternatives considered |
|---|---|---|---|
| Backend | **Laravel** (current major version), PHP ≥ 8.4 | Matches in-house PHP/WordPress skills; biggest hiring pool in Bangladesh; built-in queues, scheduler, notifications, validation, policies, mail, broadcasting | NestJS (TypeScript), Django |
| API | REST/JSON, versioned `/api/v1`, OpenAPI documentation | Serves the web app, future mobile/PWA clients and integrations | GraphQL (unnecessary complexity) |
| Frontend | **React + TypeScript** (Vite), TanStack Query and Table, an enterprise component library (Ant Design recommended) | Dense tables and forms are an ERP's core UI; strong typing; large talent pool | Inertia.js, Vue |
| Database | **PostgreSQL** ≥ 17 | Strong integrity (CHECK, partial unique, exclusion constraints, deferrable triggers), JSONB, full-text and trigram search, partitioning | MySQL/MariaDB |
| Cache, queues, locks | **Redis** (or Valkey) with Laravel Horizon | Reliable queues and dashboards; per-user permission cache | Database queues |
| Real-time | Laravel Reverb (WebSockets) | Live notification badges, POS price refresh | Polling |
| Files | S3-compatible private object storage (e.g., Cloudflare R2, since Cloudflare is already in use) | Cheap, durable, signed URLs | Local disk |
| PDF | Headless Chromium (e.g., Gotenberg or Browsershot) | Correct Bangla text shaping; HTML templates for invoices | dompdf (poor Bangla support) |
| Excel | Streaming XLSX writer (e.g., OpenSpout) | Large exports with low memory | — |
| Search | PostgreSQL full-text + `pg_trgm` | Enough for SKU, serial, phone and name search | Meilisearch (only if needed later) |
| Authentication | Laravel session auth for the SPA (same-origin cookies, CSRF) + TOTP MFA; scoped API tokens for integrations | Avoids storing tokens in the browser | JWT in local storage (weaker) |
| Infrastructure | Docker containers; Nginx; Cloudflare in front | Portable between cloud and a Bangladeshi data center (D-03) | Kubernetes (overkill) |
| CI/CD | GitHub Actions (or equivalent): tests, static analysis, image build, deploy | — | — |
| Quality | Pest/PHPUnit, Larastan, ESLint, Playwright, k6, OWASP ZAP | — | — |
| Monitoring | Error tracking (e.g., Sentry), uptime checks, metrics and log aggregation | — | — |

---

## 14. System architecture

### 14.1 System architecture diagram

```mermaid
flowchart LR
  subgraph USERS["Users"]
    B1["Branch PCs<br/>POS · scanners · printers"]
    B2["Office staff<br/>corporate · RMA center"]
    B3["Mobile browsers<br/>approvals · tasks"]
  end
  CF["Cloudflare<br/>DNS · TLS · WAF · rate limits"]
  B1 --> CF
  B2 --> CF
  B3 --> CF
  subgraph APP["ERP application host"]
    NG["Nginx<br/>static SPA · reverse proxy"]
    API["Laravel API<br/>modules · policies · validation"]
    WS["Reverb<br/>WebSocket server"]
    QW["Queue workers<br/>Horizon"]
    SCH["Scheduler<br/>reminders · SLAs · syncs"]
    PDFS["PDF renderer<br/>headless Chromium"]
  end
  CF --> NG
  NG --> API
  NG --> WS
  API --> PG[("PostgreSQL<br/>primary")]
  QW --> PG
  SCH --> QW
  API --> RD[("Redis<br/>cache · queues · locks")]
  QW --> RD
  API --> OBJ[("Object storage<br/>private files")]
  QW --> PDFS
  PG -. "WAL archive and nightly dumps" .-> BK[("Encrypted off-site backups")]
  PG -. "replication (later)" .-> RR[("Read replica<br/>reporting")]
  subgraph EXT["External services"]
    WOO["WooCommerce<br/>techdiversitybd.com"]
    COUR["Courier APIs"]
    SMSG["SMS gateway"]
    MAIL["Email provider"]
    ADS["Meta Ads · GA4"]
  end
  QW <--> WOO
  WOO -- "signed webhooks" --> CF
  QW <--> COUR
  QW --> SMSG
  QW --> MAIL
  QW --> ADS
```

### 14.2 Runtime components

| Component | Responsibility |
|---|---|
| Nginx | Serves the compiled React app; proxies `/api` and WebSocket traffic; security headers; request size limits |
| Laravel API | All business logic, authorization, validation, posting |
| Queue workers | Integrations, notifications, PDF/Excel generation, heavy reports, outbox publishing |
| Scheduler | Overdue and SLA checks, reminders, role expiry, reorder checks, nightly reconciliations and integrity checks |
| Reverb | Pushes notification counts and live updates |
| PostgreSQL | Single source of truth; point-in-time recovery |
| Redis | Cache, queues, rate-limit counters, distributed locks (e.g., document numbering, stock posting) |
| Object storage | Attachments, generated PDFs, exports — private, accessed only through short-lived signed URLs |

### 14.3 Code structure and module boundaries

```text
app/
  Modules/
    Platform/      Identity, Rbac, Audit, Notifications, Files, Numbering, Settings
    Organization/  Branches, Locations, Departments, Employees (core)
    Workflow/      Approval engine
    Tasks/
    Catalog/
    Inventory/
    Procurement/
    Sales/         Pos, Orders, Fulfillment, Returns, Dealers
    Finance/       Ledger, Receivables, Payables, Cash, Expenses, Budgets, Tax
    Crm/
    Rma/
    Marketing/
    Website/
    Hr/
    Reporting/
    Integration/   WooCommerce, Couriers, Sms, Mail, Settlements
  Each module:
    Domain/        entities, value objects, domain services, events
    Application/   use cases (commands and queries), listeners
    Infrastructure/ repositories, external clients
    Http/          controllers, form requests, API resources, routes
    Contracts/     the ONLY classes other modules may call
```

- Architecture tests in CI fail the build if a module imports another module's internals instead of its `Contracts`.
- Each module owns its migrations and tables (table names are prefixed or documented per module).

### 14.4 API conventions

| Topic | Convention |
|---|---|
| Style | REST over JSON; resource-oriented URLs (`/api/v1/sales/orders/{id}`); actions as sub-resources (`POST /orders/{id}/confirm`) |
| Versioning | URL version (`/api/v1`); breaking changes only in a new version |
| Lists | Server-side pagination (cursor for large tables), filtering, sorting; maximum page size enforced |
| Idempotency | `Idempotency-Key` header required on POSTs from POS and integrations, so network retries never create duplicates |
| Concurrency | Optimistic locking with a `version` field; conflicting edits return 409 |
| Errors | RFC 9457 problem+json with field-level validation messages |
| Security | Every route declares its permission (§8.9); rate limits per user and per token |
| Documentation | OpenAPI generated from code and published to the team |

### 14.5 Key design patterns

- **Stock ledger:** `stock_movements` is append-only; `stock_levels` is a cache updated in the same transaction under a row lock. A nightly job recomputes levels from the ledger and alerts on any difference.
- **Double-entry ledger:** every posting is a balanced `journal_entry` produced by a posting rule from a source document; posted entries are corrected by reversal, never edited.
- **Document lifecycle:** Draft → (approval) → Posted → Cancelled/Reversed. Posted documents are immutable; numbering is gap-free per series.
- **Money:** `NUMERIC(14,2)` in BDT; foreign amounts `NUMERIC(18,4)` with the rate used; unit costs `NUMERIC(14,4)`; never floating point.
- **Time:** stored in UTC (`timestamptz`), shown in Asia/Dhaka; business dates (`date`) for invoices and attendance.
- **Snapshots:** documents store the customer name, address and prices as printed, so later master-data edits never change history.
- **Transactional outbox:** events written in the same transaction as the business change, then published to the queue — no lost or phantom events.

### 14.6 Files, search and reporting

- **Files:** type and size allow-lists, antivirus scan before availability, SHA-256 de-duplication, classification label, private bucket, signed URLs valid for minutes.
- **Search:** one global search box (Ctrl+K) across SKUs, barcodes, serials, customer phones, document numbers and tasks, filtered by permission.
- **Reporting:** operational reports query the primary database through indexed views; heavy aggregates use materialized views refreshed on schedule (e.g., daily sales by branch/channel/brand); exports run in the background. A read replica is added when reporting load justifies it.

---

## 15. Data architecture and schema

This is a **preliminary** schema for review — not final migrations. It will be refined after §26 is answered and during Phase 0.

### 15.1 Conventions

| Topic | Convention |
|---|---|
| Naming | `snake_case`, plural table names; foreign keys `<entity>_id` |
| Primary keys | `id uuid` (UUIDv7, generated by the application): time-ordered for index locality, not guessable, and safe for future offline POS |
| Standard columns | `created_at`, `updated_at` (`timestamptz`), `created_by`, `updated_by` (→ users) on every business table — written as **std** below |
| Soft delete | `deleted_at` only on master data (products, customers, suppliers…). Posted documents are never deleted |
| Optimistic locking | `version integer` on editable documents (orders, POs, tasks) |
| Status fields | `text` with a `CHECK` list (easier to evolve than PostgreSQL enums) |
| Money | `numeric(14,2)` BDT; foreign currency `numeric(18,4)` with currency code and rate; unit costs `numeric(14,4)` |
| Quantities | `integer` in the product's base unit (pieces); purchase units converted through `uom_conversions` |
| Document numbers | Generated from `number_series`, gap-free, e.g. `INV-MPC-2627-000123` (type–branch–fiscal year–sequence) |
| Polymorphic links | `entity_type` + `entity_id` used **only** for cross-cutting tables (comments, file links, audit, approval subjects, task links); integrity enforced in the application. Business relationships always use real foreign keys |
| Multi-entity readiness | `legal_entities` → `branches`; financial documents resolve their legal entity through the branch |
| Sensitive columns | Suffix `_enc` = encrypted by the application (NID, TIN, bank accounts, salary payment accounts) |

### 15.2 Entity-relationship diagrams

Only the key relationships are drawn; columns are listed in §15.3.

**Organization, identity and access**

```mermaid
erDiagram
  LEGAL_ENTITIES ||--o{ BRANCHES : operates
  BRANCHES ||--o{ STOCK_LOCATIONS : contains
  BRANCHES ||--o{ EMPLOYEES : "base of"
  DEPARTMENTS ||--o{ EMPLOYEES : employs
  DESIGNATIONS ||--o{ EMPLOYEES : "held by"
  EMPLOYEES |o--o| USERS : "logs in as"
  USERS ||--o{ USER_ROLES : holds
  ROLES ||--o{ USER_ROLES : "assigned via"
  ROLES ||--o{ ROLE_PERMISSIONS : grants
  PERMISSIONS ||--o{ ROLE_PERMISSIONS : "included in"
  USERS ||--o{ USER_PERMISSION_OVERRIDES : has
  PERMISSIONS ||--o{ USER_PERMISSION_OVERRIDES : "overridden by"
  USERS ||--o{ USER_SESSIONS : opens
  USERS ||--o{ LOGIN_HISTORY : records
  USERS ||--o{ NOTIFICATIONS : receives
```

**Workflow and tasks**

```mermaid
erDiagram
  APPROVAL_POLICIES ||--|{ APPROVAL_POLICY_STEPS : defines
  APPROVAL_POLICIES ||--o{ APPROVAL_REQUESTS : governs
  APPROVAL_REQUESTS ||--|{ APPROVAL_ASSIGNMENTS : "routes to"
  APPROVAL_REQUESTS ||--|{ APPROVAL_ACTIONS : "history of"
  USERS ||--o{ APPROVAL_REQUESTS : submits
  USERS ||--o{ APPROVAL_ASSIGNMENTS : decides
  USERS ||--o{ APPROVAL_DELEGATIONS : delegates
  PROJECTS ||--o{ TASKS : contains
  DEPARTMENTS ||--o{ TASKS : "queue for"
  USERS ||--o{ TASKS : "assigned to"
  TASKS ||--o{ TASK_WATCHERS : "watched by"
  TASKS ||--o{ TASK_CHECKLIST_ITEMS : has
  TASKS ||--o{ TASK_STATUS_HISTORY : logs
```

**Catalog and inventory**

```mermaid
erDiagram
  BRANDS ||--o{ PRODUCTS : brands
  PRODUCT_CATEGORIES ||--o{ PRODUCTS : classifies
  WARRANTY_POLICIES ||--o{ PRODUCTS : "default for"
  VAT_CODES ||--o{ PRODUCTS : taxes
  PRODUCTS ||--|{ PRODUCT_VARIANTS : "sold as"
  PRODUCT_VARIANTS ||--o{ PRODUCT_BARCODES : "identified by"
  PRODUCT_VARIANTS ||--o{ BUNDLE_COMPONENTS : "made of"
  PRICE_LISTS ||--o{ PRICE_LIST_ITEMS : contains
  PRODUCT_VARIANTS ||--o{ PRICE_LIST_ITEMS : "priced in"
  PRODUCT_VARIANTS ||--o{ STOCK_LEVELS : "stocked as"
  STOCK_LOCATIONS ||--o{ STOCK_LEVELS : holds
  PRODUCT_VARIANTS ||--o{ STOCK_MOVEMENTS : moves
  STOCK_LOCATIONS ||--o{ STOCK_MOVEMENTS : records
  PRODUCT_VARIANTS ||--o{ SERIAL_NUMBERS : "has units"
  STOCK_LOCATIONS ||--o{ SERIAL_NUMBERS : "currently holds"
  PRODUCT_VARIANTS ||--o{ STOCK_RESERVATIONS : "reserved as"
  STOCK_TRANSFERS ||--|{ STOCK_TRANSFER_LINES : contains
  STOCK_ADJUSTMENTS ||--|{ STOCK_ADJUSTMENT_LINES : contains
  STOCK_COUNTS ||--|{ STOCK_COUNT_LINES : contains
```

**Procurement and import**

```mermaid
erDiagram
  SUPPLIERS ||--o{ SUPPLIER_CONTACTS : has
  SUPPLIERS ||--o{ SUPPLIER_BANK_ACCOUNTS : "paid into"
  SUPPLIERS ||--o{ SUPPLIER_QUOTATIONS : submits
  PURCHASE_REQUISITIONS ||--|{ PURCHASE_REQUISITION_LINES : contains
  SUPPLIERS ||--o{ PURCHASE_ORDERS : receives
  PURCHASE_ORDERS ||--|{ PURCHASE_ORDER_LINES : contains
  PURCHASE_REQUISITION_LINES |o--o{ PURCHASE_ORDER_LINES : "fulfilled by"
  IMPORT_SHIPMENTS ||--|{ IMPORT_SHIPMENT_LINES : carries
  PURCHASE_ORDER_LINES ||--o{ IMPORT_SHIPMENT_LINES : "shipped in"
  IMPORT_SHIPMENTS ||--o{ LANDED_COST_CHARGES : incurs
  GOODS_RECEIPTS ||--|{ GOODS_RECEIPT_LINES : contains
  PURCHASE_ORDER_LINES ||--o{ GOODS_RECEIPT_LINES : "received as"
  LANDED_COST_CHARGES ||--o{ LANDED_COST_ALLOCATIONS : "allocated by"
  GOODS_RECEIPT_LINES ||--o{ LANDED_COST_ALLOCATIONS : absorbs
  SUPPLIERS ||--o{ PURCHASE_INVOICES : bills
  PURCHASE_INVOICES ||--|{ PURCHASE_INVOICE_LINES : contains
  SUPPLIER_PAYMENTS ||--|{ SUPPLIER_PAYMENT_ALLOCATIONS : allocates
  PURCHASE_INVOICES ||--o{ SUPPLIER_PAYMENT_ALLOCATIONS : "settled by"
```

**Sales, fulfillment and CRM**

```mermaid
erDiagram
  CUSTOMERS ||--o{ CUSTOMER_ADDRESSES : has
  CUSTOMERS ||--o{ QUOTATIONS : requests
  CUSTOMERS ||--o{ SALES_ORDERS : places
  SALES_ORDERS ||--|{ SALES_ORDER_LINES : contains
  SALES_ORDERS ||--o{ SALES_INVOICES : "billed by"
  SALES_INVOICES ||--|{ SALES_INVOICE_LINES : contains
  SALES_INVOICE_LINES ||--o{ SALES_INVOICE_LINE_SERIALS : "sold serials"
  CUSTOMERS ||--o{ CUSTOMER_PAYMENTS : pays
  CUSTOMER_PAYMENTS ||--|{ CUSTOMER_PAYMENT_ALLOCATIONS : allocates
  SALES_INVOICES ||--o{ CUSTOMER_PAYMENT_ALLOCATIONS : "paid by"
  SALES_ORDERS ||--o{ SHIPMENTS : "shipped by"
  COURIERS ||--o{ SHIPMENTS : carries
  SHIPMENTS ||--o{ SHIPMENT_EVENTS : tracks
  COURIER_SETTLEMENTS ||--|{ COURIER_SETTLEMENT_LINES : contains
  SHIPMENTS ||--o{ COURIER_SETTLEMENT_LINES : "settled in"
  SALES_INVOICES ||--o{ SALES_RETURNS : "returned via"
  SALES_RETURNS ||--|{ SALES_RETURN_LINES : contains
  SALES_RETURNS ||--o{ REFUNDS : "refunded by"
  POS_REGISTERS ||--o{ POS_SESSIONS : opens
  POS_SESSIONS ||--o{ SALES_INVOICES : records
  CUSTOMERS ||--o{ SUPPORT_TICKETS : raises
  SUPPORT_TICKETS ||--|{ TICKET_MESSAGES : contains
  CUSTOMERS ||--o{ CUSTOMER_INTERACTIONS : logs
```

**Warranty and RMA**

```mermaid
erDiagram
  SALES_INVOICE_LINES ||--o{ WARRANTIES : registers
  SERIAL_NUMBERS ||--o{ WARRANTIES : covers
  WARRANTY_POLICIES ||--o{ WARRANTIES : governs
  CUSTOMERS ||--o{ RMA_CASES : submits
  WARRANTIES ||--o{ RMA_CASES : "claimed in"
  RMA_CASES ||--o{ RMA_STATUS_HISTORY : logs
  RMA_CASES ||--o{ RMA_INSPECTIONS : "inspected in"
  RMA_CASES ||--o{ RMA_REPAIRS : "repaired in"
  RMA_CASES ||--o| RMA_REPLACEMENTS : "replaced by"
  SUPPLIERS ||--o{ SUPPLIER_CLAIMS : receives
  SUPPLIER_CLAIMS ||--|{ SUPPLIER_CLAIM_ITEMS : contains
  RMA_CASES ||--o{ SUPPLIER_CLAIM_ITEMS : "escalated as"
```

**Finance**

```mermaid
erDiagram
  FISCAL_YEARS ||--|{ FISCAL_PERIODS : contains
  FISCAL_PERIODS ||--o{ JOURNAL_ENTRIES : "dated in"
  JOURNAL_ENTRIES ||--|{ JOURNAL_LINES : contains
  GL_ACCOUNTS ||--o{ JOURNAL_LINES : "posted to"
  GL_ACCOUNTS ||--o{ PAYMENT_ACCOUNTS : backs
  PAYMENT_ACCOUNTS ||--o{ BANK_STATEMENT_LINES : "statement of"
  EXPENSE_CATEGORIES ||--o{ EXPENSES : classifies
  DEPARTMENTS ||--o{ EXPENSES : incurs
  EXPENSE_CLAIMS ||--|{ EXPENSE_CLAIM_LINES : contains
  PETTY_CASH_FUNDS ||--o{ PETTY_CASH_VOUCHERS : records
  BUDGETS ||--|{ BUDGET_LINES : contains
  BUDGET_LINES ||--o{ BUDGET_COMMITMENTS : reserves
  FISCAL_PERIODS ||--o| VAT_RETURNS : "filed for"
```

**Marketing, website and integration**

```mermaid
erDiagram
  CAMPAIGNS ||--o{ CAMPAIGN_PRODUCTS : features
  CAMPAIGNS ||--o{ CAMPAIGN_METRICS : measures
  CAMPAIGNS ||--o{ CONTENT_ITEMS : schedules
  CAMPAIGNS ||--o{ CREATIVE_ASSETS : uses
  INFLUENCERS ||--o{ INFLUENCER_COLLABORATIONS : delivers
  CAMPAIGNS ||--o{ INFLUENCER_COLLABORATIONS : includes
  CAMPAIGNS ||--o{ EXPENSES : "spend tagged"
  CAMPAIGNS ||--o{ WEBSITE_BANNERS : promotes
  WEBSITE_REQUESTS |o--o| TASKS : "worked as"
  PRODUCTS ||--o{ PRODUCT_LISTINGS : "listed as"
  INTEGRATION_CONNECTIONS ||--o{ EXTERNAL_REFS : maps
  INTEGRATION_CONNECTIONS ||--o{ SYNC_JOBS : runs
  SYNC_JOBS ||--o{ SYNC_JOB_ITEMS : contains
  INTEGRATION_CONNECTIONS ||--o{ WEBHOOK_INBOX : receives
```

**Human resources**

```mermaid
erDiagram
  EMPLOYEES ||--o{ EMPLOYEE_DOCUMENTS : has
  EMPLOYEES ||--o{ EMPLOYEE_JOB_HISTORY : "career of"
  EMPLOYEES ||--o{ ATTENDANCE_DAYS : records
  EMPLOYEES ||--o{ LEAVE_APPLICATIONS : applies
  LEAVE_TYPES ||--o{ LEAVE_APPLICATIONS : "type of"
  EMPLOYEES ||--o{ LEAVE_BALANCES : holds
  SHIFTS ||--o{ SHIFT_ASSIGNMENTS : "used by"
  EMPLOYEES ||--o{ SHIFT_ASSIGNMENTS : works
  EMPLOYEES ||--o{ PERFORMANCE_REVIEWS : "reviewed in"
  EMPLOYEES ||--o{ SALARY_STRUCTURES : "paid by"
  PAYROLL_RUNS ||--|{ PAYSLIPS : produces
  EMPLOYEES ||--o{ PAYSLIPS : receives
```

### 15.3 Table catalogue

Notation: **PK** primary key (`id uuid` unless stated) · **FK→** foreign key · **UQ** unique · **IX** index · **CK** check constraint · **std** standard audit columns · **soft** soft delete. Tables marked † have full DDL in §15.4.

#### Organization, identity and access

| Table | Main columns | Keys, constraints, indexes |
|---|---|---|
| legal_entities | name, trade_license_no, bin, tin, registered_address, is_active, std | UQ(bin) |
| branches | legal_entity_id, code, name, type (RETAIL, CORPORATE, SERVICE_CENTER, WAREHOUSE), address, phone, weekly_off_days smallint[], opening_hours jsonb, is_active, std | FK→legal_entities; UQ(code); CK(type) |
| departments | code, name, parent_id, head_employee_id, is_active, std | UQ(code); FK parent_id→departments; FK head_employee_id→employees (deferrable) |
| designations | title, department_id, grade, is_active | UQ(title, department_id) |
| employees | employee_code, full_name, department_id, designation_id, branch_id, line_manager_id, employment_type, status (PROBATION, ACTIVE, NOTICE, EXITED), join_date, exit_date, work_email, work_phone, personal_phone_enc, dob, gender, nid_enc, tin_enc, address_enc, emergency_contact_enc, std, soft | UQ(employee_code); FK→departments, designations, branches, employees; CK(exit_date ≥ join_date); IX(department_id), IX(branch_id) |
| users | employee_id, email (citext), phone, password_hash, status (INVITED, ACTIVE, LOCKED, DISABLED), mfa_enabled, mfa_secret_enc, failed_logins, locked_until, password_changed_at, last_login_at, std | UQ(email); partial UQ(employee_id) where not null |
| roles | key, name, description, is_system, is_manager_overlay, std | UQ(key) |
| permissions | key, module, resource, action, is_sensitive, description | UQ(key) |
| role_permissions † | role_id, permission_id, data_scope, limits jsonb | PK(role_id, permission_id) |
| user_roles † | user_id, role_id, scope_type, scope_id, valid_from, valid_until, granted_by, reason | UQ NULLS NOT DISTINCT(user_id, role_id, scope_type, scope_id) |
| user_permission_overrides | user_id, permission_id, effect (ALLOW, DENY), data_scope, valid_until, reason, granted_by | UQ(user_id, permission_id) |
| sod_rules | permission_a_id, permission_b_id, mode (BLOCK, WARN), description | UQ(permission_a_id, permission_b_id); CK(a ≠ b) |
| user_sessions | user_id, ip inet, user_agent, created_at, last_activity_at, expires_at, revoked_at | IX(user_id) where revoked_at is null |
| login_history | user_id, email_attempted, ip, user_agent, success, failure_reason, mfa_used, occurred_at | IX(user_id, occurred_at); IX(ip, occurred_at) |
| password_reset_tokens | user_id, token_hash, expires_at, used_at | UQ(token_hash) |
| api_tokens | name, user_id (service account), token_hash, scopes text[], last_used_at, expires_at, revoked_at | UQ(token_hash) |
| access_requests | requester_id, role_id, permission_id, scope_type, scope_id, valid_until, justification, status, approval_request_id, std | FK→approval_requests; CK(role_id or permission_id set) |
| settings | key, scope_type (GLOBAL, BRANCH), scope_id, value jsonb, updated_by, updated_at | UQ NULLS NOT DISTINCT(key, scope_type, scope_id) |
| fiscal_years | name (e.g. "2026-27"), start_date, end_date, status (OPEN, CLOSED) | UQ(name); CK(end_date > start_date); EXCLUDE overlapping ranges |
| fiscal_periods | fiscal_year_id, period_no (1–12), start_date, end_date, status (OPEN, SOFT_CLOSED, CLOSED) | UQ(fiscal_year_id, period_no) |
| number_series † | doc_type, branch_id, fiscal_year_id, prefix, next_value, padding | see DDL |
| files | storage_key, original_name, mime_type, size_bytes, sha256, scan_status (PENDING, CLEAN, INFECTED), classification (PUBLIC, INTERNAL, CONFIDENTIAL, RESTRICTED), uploaded_by, created_at | UQ(storage_key); IX(sha256) |
| file_links | file_id, entity_type, entity_id, purpose | IX(entity_type, entity_id) |
| comments | entity_type, entity_id, body, author_id, mentions uuid[], edited_at, created_at | IX(entity_type, entity_id, created_at) |
| audit_logs † | partitioned by month | see DDL |
| notifications | user_id, type, title, body, link, data jsonb, priority, read_at, created_at | IX(user_id, read_at, created_at) |
| notification_preferences | user_id, type, channel, enabled | PK(user_id, type, channel) |
| announcements | title, body, publish_at, expires_at, is_pinned, requires_ack, std | IX(publish_at) |
| announcement_audiences | announcement_id, audience_type (ALL, DEPARTMENT, BRANCH, ROLE, USER), audience_id | IX(audience_type, audience_id) |
| announcement_acks | announcement_id, user_id, acknowledged_at | PK(announcement_id, user_id) |

#### Workflow and tasks

| Table | Main columns | Keys, constraints, indexes |
|---|---|---|
| approval_policies † | request_type, name, version, priority, conditions jsonb, is_active, effective_from | see DDL |
| approval_policy_steps † | policy_id, step_no, approver_type, approver_role_id, approver_user_id, decision_rule, condition jsonb, sla_hours, escalate_to_role_id | see DDL |
| approval_requests † | request_no, request_type, subject_type, subject_id, policy_id, requester_id, department_id, branch_id, amount, status, current_step_no | see DDL |
| approval_assignments † | request_id, step_no, approver_id, delegated_from_id, status, due_at, acted_at | see DDL |
| approval_actions † | request_id, step_no, actor_id, action, comment, snapshot jsonb, ip | append-only |
| approval_delegations † | delegator_id, delegate_id, request_types text[], valid_from, valid_to | see DDL |
| projects | key, name, department_id, type (GENERAL, WEBSITE, MARKETING, ONBOARDING…), visibility (DEPARTMENT, MEMBERS, COMPANY), owner_id, status, std | UQ(key) |
| project_members | project_id, user_id, role (OWNER, MEMBER, VIEWER) | PK(project_id, user_id) |
| tasks | task_no, project_id, parent_task_id, title, description, type, priority (LOW, MEDIUM, HIGH, URGENT), status (PENDING, ASSIGNED, IN_PROGRESS, UNDER_REVIEW, ON_HOLD, COMPLETED, REJECTED, CANCELLED), assignee_id, assigned_department_id, reporter_id, reviewer_id, start_at, due_at, completed_at, progress_pct, related_type, related_id, version, std | UQ(task_no); CK(progress_pct between 0 and 100); CK(status = 'PENDING' or assignee_id or assigned_department_id is not null); IX(assignee_id, status, due_at); IX(assigned_department_id, status); IX(related_type, related_id) |
| task_watchers | task_id, user_id | PK(task_id, user_id) |
| task_checklist_items | task_id, text, is_done, position | IX(task_id, position) |
| task_status_history | task_id, from_status, to_status, changed_by, reason, occurred_at | IX(task_id, occurred_at) |
| task_labels, task_label_links | name, color · task_id, label_id | UQ(name) · PK(task_id, label_id) |
| task_templates | name, department_id, definition jsonb (checklist, default assignees, due offsets), std | — |

#### Catalog and pricing

| Table | Main columns | Keys, constraints, indexes |
|---|---|---|
| brands | name, slug, is_official_distribution, default_warranty_policy_id, is_active, std, soft | UQ(name); UQ(slug) |
| product_categories | parent_id, name, slug, path, sort_order, is_active, std | UQ(slug); IX(path) |
| attributes | code, name, input_type | UQ(code) |
| attribute_values | attribute_id, value, sort_order | UQ(attribute_id, value) |
| warranty_policies | name, customer_months, coverage (REPLACEMENT, REPAIR, SERVICE_ONLY), doa_days, void_conditions, supplier_months | UQ(name); CK(customer_months ≥ 0) |
| vat_codes | code, description, vat_rate_pct, sd_rate_pct, type (STANDARD, REDUCED, TRUNCATED, EXEMPT, ZERO), effective_from, effective_to, output_account_id, input_account_id | UQ(code, effective_from); CK(rates between 0 and 100) |
| products | product_code, name, brand_id, category_id, product_type (STANDARD, VARIABLE, BUNDLE, SERVICE), hs_code, vat_code_id, base_uom, warranty_policy_id, serial_tracking (NONE, AT_SALE, AT_RECEIPT), lifecycle (DRAFT, ACTIVE, DISCONTINUED), min_margin_pct, backorder_allowed, specs jsonb, std, soft | UQ(product_code); FK→brands, product_categories, vat_codes, warranty_policies; IX(brand_id); IX(category_id); trigram IX(name) |
| product_variants | product_id, sku, variant_name, weight_g, length_mm, width_mm, height_mm, is_default, is_active, std, soft | UQ(sku); FK→products; trigram IX(sku) |
| variant_attribute_values | variant_id, attribute_value_id | PK(variant_id, attribute_value_id) |
| product_barcodes | variant_id, barcode, symbology (EAN13, UPC_A, CODE128, QR), source (MANUFACTURER, INTERNAL), is_primary | UQ(barcode); partial UQ(variant_id) where is_primary |
| uom_conversions | product_id, uom, factor_to_base | UQ(product_id, uom); CK(factor_to_base > 0) |
| bundle_components | bundle_variant_id, component_variant_id, qty | PK(bundle_variant_id, component_variant_id); CK(qty > 0); CK(bundle ≠ component) |
| price_lists | code (RETAIL, ONLINE, DEALER_A, CORPORATE…), name, channel, currency_code, is_default | UQ(code) |
| price_list_items | price_list_id, variant_id, price, compare_at_price, min_qty, valid_from, valid_to, std | CK(price ≥ 0); EXCLUDE overlapping validity per (price_list_id, variant_id, min_qty) |
| price_change_requests | variant_id, price_list_id, old_price, new_price, reason, effective_from, status, approval_request_id, std | FK→approval_requests |

#### Inventory

| Table | Main columns | Keys, constraints, indexes |
|---|---|---|
| stock_locations † | branch_id, code, name, type, is_sellable, is_online_allocatable, allow_negative, is_active | see DDL |
| stock_levels † | variant_id, location_id, qty_on_hand, qty_reserved, qty_available (generated) | PK(variant_id, location_id) |
| stock_movements † | append-only ledger | see DDL |
| variant_costs | variant_id (PK), avg_unit_cost numeric(14,4), qty_basis, value_basis, updated_at | moving weighted average per SKU |
| serial_numbers † | variant_id, serial_no, status, location_id, receipt and sale links | UQ(variant_id, serial_no) |
| stock_reservations | variant_id, location_id, qty, source_type, source_id, expires_at, status (ACTIVE, CONSUMED, RELEASED), std | CK(qty > 0); IX(variant_id, location_id) where status = 'ACTIVE' |
| stock_transfers | transfer_no, from_location_id, to_location_id, status (DRAFT, REQUESTED, APPROVED, DISPATCHED, RECEIVED, CLOSED_WITH_VARIANCE, CANCELLED), requested_by, approved_by, dispatched_at, received_at, challan_no, carrier_note, approval_request_id, std | UQ(transfer_no); CK(from_location_id <> to_location_id) |
| stock_transfer_lines | transfer_id, variant_id, qty_requested, qty_dispatched, qty_received | UQ(transfer_id, variant_id); CK(qty_received ≤ qty_dispatched) |
| stock_transfer_serials | transfer_line_id, serial_number_id, received | PK(transfer_line_id, serial_number_id) |
| stock_adjustments | adjustment_no, location_id, reason_code (DAMAGE, LOSS, FOUND, COUNT_VARIANCE, INTERNAL_USE, SAMPLE, WRITE_OFF, OPENING), status (DRAFT, PENDING_APPROVAL, APPROVED, POSTED, REJECTED), total_value, approval_request_id, posted_at, std | UQ(adjustment_no) |
| stock_adjustment_lines | adjustment_id, variant_id, qty_change, unit_cost, serial_number_id, note | CK(qty_change <> 0) |
| stock_counts | count_no, location_id, type (FULL, CYCLE, SPOT), is_blind, status (PLANNED, IN_PROGRESS, SUBMITTED, APPROVED, POSTED, CANCELLED), snapshot_at, counted_by, approved_by, std | UQ(count_no); CK(counted_by <> approved_by) |
| stock_count_lines | count_id, variant_id, system_qty, counted_qty, variance (generated) | UQ(count_id, variant_id) |
| reorder_rules | variant_id, location_id, min_qty, reorder_qty, lead_time_days, is_critical | PK(variant_id, location_id); CK(min_qty ≥ 0) |
| stock_loans | loan_no, variant_id, serial_number_id, qty, from_location_id, borrower_type (INFLUENCER, EMPLOYEE, DEALER, CUSTOMER_DEMO), borrower_ref, campaign_id, issued_at, due_back_at, returned_at, status, std | UQ(loan_no) |
| assembly_orders | assembly_no, type (PC_BUILD, KEYBOARD_BUILD, KIT), sales_order_line_id, output_variant_id, location_id, technician_id, status (PLANNED, PICKED, IN_ASSEMBLY, QC, COMPLETED, CANCELLED), labor_charge, std | UQ(assembly_no) |
| assembly_components | assembly_order_id, variant_id, qty, serial_number_id | CK(qty > 0) |

#### Procurement and import

| Table | Main columns | Keys, constraints, indexes |
|---|---|---|
| suppliers | code, name, type (LOCAL, FOREIGN, SERVICE, CF_AGENT, COURIER), country, default_currency, payment_terms_days, bin, tin, trade_license_no, address, status (PENDING_APPROVAL, ACTIVE, BLOCKED), lead_time_days, std, soft | UQ(code); trigram IX(name) |
| supplier_contacts | supplier_id, name, role, phone, email, messaging_handle | IX(supplier_id) |
| supplier_brands | supplier_id, brand_id, is_authorized_source | PK(supplier_id, brand_id) |
| supplier_bank_accounts | supplier_id, bank_name, branch_name, account_name, account_no_enc, routing_no, swift_code, is_primary, status (PENDING_VERIFICATION, ACTIVE, INACTIVE), verified_by, verified_at, std | partial UQ(supplier_id) where is_primary and status = 'ACTIVE' |
| purchase_requisitions | pr_no, requested_by, department_id, branch_id, needed_by, priority, justification, status (DRAFT, SUBMITTED, APPROVED, REJECTED, PARTIALLY_ORDERED, ORDERED, CANCELLED), estimated_total, approval_request_id, std | UQ(pr_no) |
| purchase_requisition_lines | pr_id, variant_id (null for non-stock), description, qty, est_unit_price, suggested_supplier_id | CK(qty > 0) |
| supplier_quotations | quotation_ref, supplier_id, pr_id, received_at, valid_until, currency_code, incoterm, lead_time_days, status (RECEIVED, SELECTED, NOT_SELECTED), file_id | IX(pr_id) |
| supplier_quotation_lines | quotation_id, variant_id, qty, unit_price, moq | — |
| purchase_orders | po_no, supplier_id, type (LOCAL, IMPORT), currency_code, fx_rate_est, incoterm, payment_terms, ship_to_location_id, expected_date, status (DRAFT, PENDING_APPROVAL, APPROVED, SENT, PARTIALLY_RECEIVED, RECEIVED, CLOSED, CANCELLED), revision, subtotal, tax_total, grand_total, approval_request_id, version, std | UQ(po_no); IX(supplier_id, status) |
| purchase_order_lines | po_id, line_no, variant_id, description, qty_ordered, qty_received, unit_price, vat_code_id, line_total, pr_line_id | UQ(po_id, line_no); CK(qty_ordered > 0) |
| import_shipments | shipment_no, supplier_id, mode (SEA, AIR, COURIER, LAND), payment_method (LC, TT, OTHER), lc_no, tt_ref, bl_awb_no, cf_agent_id (→ suppliers), etd, eta, arrived_at, bill_of_entry_no, be_date, cleared_at, status (BOOKED, SHIPPED, ARRIVED, UNDER_CLEARANCE, CLEARED, RECEIVED, CLOSED), std | UQ(shipment_no) |
| import_shipment_lines | shipment_id, po_line_id, qty_shipped | UQ(shipment_id, po_line_id); CK(qty_shipped > 0) |
| landed_cost_charges | shipment_id, grn_id, charge_type (FREIGHT, INSURANCE, CD, RD, SD, VAT, AIT, AT, CF_CHARGES, PORT, TRANSPORT, BANK_CHARGES, OTHER), amount_bdt, is_recoverable_tax, allocation_basis (VALUE, QTY, WEIGHT, MANUAL), payee_supplier_id, bill_ref, status (ESTIMATED, ACTUAL) | CK(amount_bdt ≥ 0); CK(shipment_id or grn_id set) |
| landed_cost_allocations | charge_id, grn_line_id, amount_bdt | PK(charge_id, grn_line_id) |
| goods_receipts | grn_no, supplier_id, po_id, shipment_id, location_id, received_at, received_by, supplier_challan_no, status (DRAFT, POSTED, CANCELLED), std | UQ(grn_no) |
| goods_receipt_lines | grn_id, po_line_id, variant_id, qty_received, qty_accepted, qty_rejected, unit_cost_bdt, landed_unit_cost_bdt | CK(qty_accepted + qty_rejected = qty_received) |
| purchase_invoices | internal_no, supplier_invoice_no, supplier_id, po_id, invoice_date, due_date, currency_code, fx_rate, subtotal, vat_amount, total, status (DRAFT, POSTED, PARTIALLY_PAID, PAID, CANCELLED), supplier_mushak_no, journal_entry_id, std | UQ(internal_no); UQ(supplier_id, supplier_invoice_no) |
| purchase_invoice_lines | invoice_id, grn_line_id, variant_id, description, qty, unit_price, vat_code_id, line_total | — |
| supplier_returns | return_no, supplier_id, reason (DEFECTIVE, WRONG_ITEM, EXCESS, WARRANTY), status, debit_note_no, journal_entry_id, std | UQ(return_no) |
| supplier_return_lines | return_id, variant_id, qty, unit_cost, serial_number_id, rma_case_id | CK(qty > 0) |

#### Sales, POS and fulfillment

| Table | Main columns | Keys, constraints, indexes |
|---|---|---|
| customers | customer_no, type (INDIVIDUAL, BUSINESS, DEALER), name, phone_e164, alt_phone, email, bin, tin, price_list_id, credit_limit, credit_days, is_blocked, block_reason, marketing_consent, consent_at, source_channel, merged_into_id, std, soft | UQ(customer_no); partial UQ(phone_e164) where merged_into_id is null; trigram IX(name); CK(credit_limit ≥ 0) |
| customer_addresses | customer_id, label, recipient_name, phone_e164, line1, area, thana, district, division, postcode, courier_zone jsonb, is_default | IX(customer_id) |
| quotations | quote_no, customer_id, valid_until, status (DRAFT, SENT, ACCEPTED, REJECTED, EXPIRED, CONVERTED), subtotal, vat_total, grand_total, terms, std | UQ(quote_no) |
| quotation_lines | quote_id, variant_id, qty, unit_price, discount_amount, vat_code_id | CK(qty > 0) |
| sales_orders † | channel, external_ref, status, payment_status, delivery_method, totals, COD, pre-order fields | see DDL |
| sales_order_lines | order_id, line_no, variant_id, description, qty, unit_price, discount_amount, vat_code_id, vat_amount, line_total, is_gift, bundle_parent_line_id | UQ(order_id, line_no); CK(qty > 0) |
| sales_invoices † | Mushak 6.3 invoice header | see DDL |
| sales_invoice_lines † | lines with cost snapshot | see DDL |
| sales_invoice_line_serials | invoice_line_id, serial_number_id | PK(invoice_line_id, serial_number_id) |
| customer_payments | receipt_no, customer_id, branch_id, method (CASH, CARD, BKASH, NAGAD, ROCKET, UPAY, SSLCOMMERZ, BANK_TRANSFER, CHEQUE, COD, EMI, ADVANCE_ADJUSTMENT), amount, received_at, reference, payment_account_id, pos_session_id, status (PENDING, CLEARED, BOUNCED, REVERSED), journal_entry_id, std | UQ(receipt_no); CK(amount > 0); IX(method, received_at); UQ(method, reference) where reference is not null |
| customer_payment_allocations | payment_id, invoice_id, order_id, amount | CK(amount > 0); CK(invoice_id or order_id set) |
| sales_returns | return_no, invoice_id, customer_id, reason (DOA, CHANGE_OF_MIND, WRONG_ITEM, TRANSIT_DAMAGE, FAILED_DELIVERY, PREORDER_LATE), resolution (REFUND, EXCHANGE, STORE_CREDIT), status (REQUESTED, APPROVED, RECEIVED, CLOSED, REJECTED), credit_note_no, approval_request_id, journal_entry_id, std | UQ(return_no); UQ(credit_note_no) |
| sales_return_lines | return_id, invoice_line_id, variant_id, qty, condition (SELLABLE, OPEN_BOX, DAMAGED, DEFECTIVE), restock_location_id, serial_number_id | CK(qty > 0) |
| refunds | refund_no, sales_return_id, order_id, customer_id, amount, method, destination_ref, status (REQUESTED, APPROVED, PAID, REJECTED), approval_request_id, paid_at, journal_entry_id, std | UQ(refund_no); CK(amount > 0) |
| couriers | code, name, api_provider, is_active, rate_card jsonb | UQ(code) |
| shipments | shipment_no, order_id, courier_id, consignment_id, status (READY, BOOKED, PICKED_UP, IN_TRANSIT, DELIVERED, PARTIALLY_DELIVERED, RETURNING, RETURNED, CANCELLED, LOST), cod_amount, delivery_charge, weight_g, booked_at, delivered_at, returned_at, std | UQ(shipment_no); UQ(courier_id, consignment_id) |
| shipment_events | shipment_id, status, raw_status, occurred_at, payload jsonb | IX(shipment_id, occurred_at) |
| courier_settlements | courier_id, settlement_ref, period_from, period_to, gross_cod, delivery_charges, cod_fees, return_charges, adjustments, net_amount, received_at, payment_account_id, status (IMPORTED, RECONCILED, DISPUTED), std | UQ(courier_id, settlement_ref) |
| courier_settlement_lines | settlement_id, shipment_id, consignment_id, cod_collected, charges, net_amount, match_status (MATCHED, MISMATCH, UNKNOWN) | IX(consignment_id) |
| pos_registers | branch_id, name, location_id, is_active | UQ(branch_id, name) |
| pos_sessions | register_id, opened_by, opened_at, opening_float, closed_by, closed_at, expected_cash, counted_cash, variance (generated), denominations jsonb, status (OPEN, CLOSED, APPROVED) | partial UQ(register_id) where status = 'OPEN' |
| pos_cash_movements | session_id, type (PAY_IN, PAY_OUT, BANK_DEPOSIT, HANDOVER), amount, reason, user_id, occurred_at | CK(amount > 0) |
| promotions | code, name, type (PERCENT, FIXED, BUNDLE_PRICE, FREE_GIFT, COUPON), rules jsonb, channels text[], campaign_id, valid_from, valid_to, max_uses, status, std | UQ(code); CK(valid_to > valid_from) |

#### Customer support and CRM

| Table | Main columns | Keys, constraints, indexes |
|---|---|---|
| support_tickets | ticket_no, customer_id, channel, category (ORDER_STATUS, PRODUCT_INQUIRY, COMPLAINT, RETURN_REQUEST, WARRANTY, DELIVERY, PAYMENT, OTHER), priority, status (NEW, OPEN, PENDING_CUSTOMER, ESCALATED, RESOLVED, CLOSED), subject, description, related_type, related_id, assigned_to, department_id, sla_due_at, first_response_at, resolved_at, csat_score, std | UQ(ticket_no); IX(status, assigned_to); IX(customer_id); IX(sla_due_at) where status not in ('RESOLVED','CLOSED') |
| ticket_messages | ticket_id, direction (INBOUND, OUTBOUND, INTERNAL), channel, body, author_id, occurred_at | IX(ticket_id, occurred_at) |
| customer_interactions | customer_id, type (CALL, MESSAGE, VISIT, EMAIL), direction, summary, user_id, occurred_at, related_type, related_id | IX(customer_id, occurred_at) |
| customer_feedback | customer_id, source, rating, comment, related_type, related_id, created_at | CK(rating between 1 and 5) |
| sla_policies | category, priority, first_response_minutes, resolution_minutes, escalate_to_role_id | UQ(category, priority) |
| stock_alert_subscriptions | customer_id, variant_id, channel, created_at, notified_at | partial UQ(customer_id, variant_id) where notified_at is null |

#### Warranty and RMA

| Table | Main columns | Keys, constraints, indexes |
|---|---|---|
| warranties | variant_id, serial_number_id, sales_invoice_line_id, customer_id, policy_id, start_date, end_date, status (ACTIVE, EXPIRED, VOID), void_reason | IX(serial_number_id); IX(customer_id); CK(end_date ≥ start_date) |
| rma_cases | rma_no, source (CUSTOMER, DEALER, INTERNAL), customer_id, warranty_id, invoice_id, variant_id, serial_number_id, intake_branch_id, received_at, received_by, intake_checklist jsonb, reported_issue, status (RECEIVED, INSPECTION, REPAIR, QC, REPLACEMENT, SUPPLIER_CLAIM, PAID_REPAIR_QUOTE, REJECTED, READY_FOR_RETURN, DELIVERED, REFUNDED), resolution, technician_id, promised_by, sla_due_at, closed_at, charge_amount, ticket_id, std | UQ(rma_no); IX(status, sla_due_at); IX(serial_number_id); IX(customer_id) |
| rma_status_history | rma_case_id, from_status, to_status, note, notify_customer, user_id, occurred_at | IX(rma_case_id, occurred_at) |
| rma_inspections | rma_case_id, inspected_by, inspected_at, findings, warranty_valid, void_reason, checklist jsonb | IX(rma_case_id) |
| rma_repairs | rma_case_id, action, technician_id, labor_minutes, parts jsonb | IX(rma_case_id) |
| rma_replacements | rma_case_id, replacement_variant_id, replacement_serial_id, issued_from_location_id, approval_request_id, issued_at | UQ(rma_case_id) |
| supplier_claims | claim_no, supplier_id, status (DRAFT, SENT, ACKNOWLEDGED, PARTIALLY_SETTLED, SETTLED, REJECTED), sent_at, settlement_type (REPLACEMENT, CREDIT_NOTE, REPAIR), tracking_ref, std | UQ(claim_no) |
| supplier_claim_items | claim_id, rma_case_id, variant_id, serial_number_id, outcome (PENDING, REPLACED, REPAIRED, CREDITED, REJECTED), received_back_at, credit_amount | UQ(claim_id, rma_case_id) |

#### Finance

| Table | Main columns | Keys, constraints, indexes |
|---|---|---|
| currencies | code (PK, e.g. BDT, USD, CNY), name, symbol, decimals | — |
| exchange_rates | currency_code, rate_date, rate_to_bdt, source | UQ(currency_code, rate_date, source); CK(rate_to_bdt > 0) |
| gl_accounts | code, name, type (ASSET, LIABILITY, EQUITY, INCOME, EXPENSE), subtype, parent_id, is_postable, is_active, currency_code | UQ(code) |
| account_mappings | key (SALES_REVENUE, OUTPUT_VAT, INVENTORY, COGS, GRNI, COURIER_COD_RECEIVABLE, GATEWAY_CLEARING…), branch_id, account_id | UQ NULLS NOT DISTINCT(key, branch_id) |
| journal_entries † | balanced, immutable postings | see DDL |
| journal_lines † | debit/credit lines with dimensions | see DDL |
| payment_accounts | type (CASH_DRAWER, PETTY_CASH, BANK, MFS_WALLET, GATEWAY_CLEARING, CARD_CLEARING, COURIER_CLEARING), name, gl_account_id, branch_id, bank_name, account_no_masked, custodian_user_id, is_active | UQ(name) |
| bank_statement_lines | payment_account_id, import_file_id, txn_date, description, debit, credit, balance, reference, matched_type, matched_id, match_status (UNMATCHED, MATCHED, IGNORED) | IX(payment_account_id, txn_date) |
| expense_categories | name, gl_account_id, is_marketing, receipt_required_above | UQ(name) |
| expenses | expense_no, expense_date, category_id, department_id, branch_id, campaign_id, payee_type, payee_id, payee_name, amount, vat_amount, tds_amount, vds_amount, payment_account_id, status (DRAFT, SUBMITTED, APPROVED, REJECTED, PAID, CANCELLED), approval_request_id, journal_entry_id, std | UQ(expense_no); IX(department_id, expense_date); IX(campaign_id); CK(amount > 0) |
| expense_claims | claim_no, employee_id, total, status, approval_request_id, paid_at, std | UQ(claim_no) |
| expense_claim_lines | claim_id, spent_on, category_id, amount, description, file_id | CK(amount > 0) |
| petty_cash_funds | branch_id, custodian_employee_id, imprest_amount, payment_account_id | UQ(branch_id, custodian_employee_id) |
| petty_cash_vouchers | fund_id, voucher_no, type (EXPENSE, REPLENISHMENT, ADJUSTMENT), amount, expense_id, voucher_date, approved_by, std | UQ(voucher_no) |
| budgets | fiscal_year_id, department_id, branch_id, name, status (DRAFT, SUBMITTED, APPROVED, LOCKED), total, approval_request_id, std | UQ NULLS NOT DISTINCT(fiscal_year_id, department_id, branch_id) |
| budget_lines | budget_id, expense_category_id, period_no, amount | UQ(budget_id, expense_category_id, period_no); CK(amount ≥ 0) |
| budget_requests | request_no, department_id, campaign_id, expense_category_id, amount, justification, status, approval_request_id, std | UQ(request_no) |
| budget_commitments | budget_line_id, source_type, source_id, amount, status (OPEN, CONSUMED, RELEASED) | IX(budget_line_id) where status = 'OPEN' |
| supplier_payments | voucher_no, supplier_id, method (BANK_TRANSFER, CHEQUE, CASH, MFS, TT, LC_SETTLEMENT), currency_code, amount, fx_rate, amount_bdt, tds_withheld, vds_withheld, paid_at, payment_account_id, cheque_no, reference, status (DRAFT, PENDING_APPROVAL, APPROVED, PAID, CANCELLED), approval_request_id, journal_entry_id, std | UQ(voucher_no); CK(amount > 0) |
| supplier_payment_allocations | payment_id, purchase_invoice_id, amount | CK(amount > 0) |
| withholding_rules | tax_type (TDS, VDS), payment_category, rate_pct, threshold_amount, effective_from, effective_to | EXCLUDE overlapping validity per (tax_type, payment_category) |
| withholding_certificates | tax_type, direction (ISSUED, RECEIVED), party_type, party_id, period, amount, certificate_no, file_id | IX(party_type, party_id) |
| vat_returns | fiscal_period_id, output_vat, input_vat, sd_payable, adjustments, net_payable, status (DRAFT, REVIEWED, FILED), filed_at, filing_ref | UQ(fiscal_period_id) |

#### Marketing

| Table | Main columns | Keys, constraints, indexes |
|---|---|---|
| campaigns | campaign_no, name, type (PROMOTION, SOCIAL, PAID_ADS, INFLUENCER, EVENT, SEASONAL, PRODUCT_LAUNCH), objective, channels text[], start_date, end_date, status (DRAFT, PLANNED, PENDING_APPROVAL, APPROVED, ACTIVE, PAUSED, COMPLETED, CANCELLED), owner_id, budget_planned, budget_approved, target_kpis jsonb, utm_campaign, landing_url, std | UQ(campaign_no); CK(end_date ≥ start_date) |
| campaign_products | campaign_id, product_id, variant_id, promo_price | IX(campaign_id) |
| campaign_metrics | campaign_id, metric_date, channel, impressions, reach, clicks, spend, conversions, attributed_revenue, source (MANUAL, CSV, META_API, GA4, ERP_COUPON) | UQ(campaign_id, metric_date, channel, source) |
| content_items | campaign_id, title, platform, content_type, planned_at, status (IDEA, DRAFTING, IN_REVIEW, APPROVED, SCHEDULED, PUBLISHED, CANCELLED), owner_id, caption, published_url, approval_request_id, std | IX(planned_at) |
| creative_assets | title, asset_type, file_id, campaign_id, product_id, tags text[], usage_rights, version, status, std | IX(campaign_id) |
| influencers | name, handles jsonb, audience_size, niche, rate_card jsonb, contact_enc, status, std | — |
| influencer_collaborations | influencer_id, campaign_id, deliverables jsonb, fee_amount, stock_loan_id, coupon_code, status, results jsonb, expense_id, std | IX(influencer_id) |

#### Website

| Table | Main columns | Keys, constraints, indexes |
|---|---|---|
| website_requests | request_no, type (PRODUCT_LISTING, PRODUCT_UPDATE, CONTENT_UPDATE, PROMOTION_BANNER, LANDING_PAGE, FEATURE, BUG), title, description, requested_by, requesting_department_id, related_type, related_id, priority, severity, status (SUBMITTED, TRIAGED, PENDING_APPROVAL, APPROVED, IN_PROGRESS, READY, DONE, REJECTED), approval_request_id, task_id, due_at, std | UQ(request_no); IX(status, type) |
| product_listings | product_id, channel, listing_status (NOT_LISTED, DRAFT, PUBLISHED, HIDDEN), content_checklist jsonb, published_at, std | UQ(product_id, channel) |
| website_banners | placement, campaign_id, asset_id, link_url, starts_at, ends_at, status, approval_request_id, std | CK(ends_at > starts_at) |
| website_deployments | deployed_at, environment (STAGING, PRODUCTION), version_ref, summary, deployed_by, status (SUCCESS, FAILED, ROLLED_BACK), rollback_of_id | IX(deployed_at) |
| website_maintenance_logs | type (CORE_UPDATE, PLUGIN_UPDATE, THEME_UPDATE, BACKUP, SECURITY_SCAN, PERFORMANCE), component, from_version, to_version, performed_by, performed_at, outcome | IX(performed_at) |
| website_incidents | type (DOWNTIME, DEGRADED, CHECKOUT_FAILURE, SYNC_FAILURE, SECURITY), severity, started_at, ended_at, detected_by (MONITOR, USER), root_cause, resolution, std | CK(ended_at ≥ started_at) |
| website_metrics_daily | metric_date, sessions, users, orders, revenue, conversion_rate, source | UQ(metric_date, source) |

#### Human resources

| Table | Main columns | Keys, constraints, indexes |
|---|---|---|
| employee_documents | employee_id, doc_type (NID, CV, APPOINTMENT_LETTER, CONTRACT, CERTIFICATE, PHOTO, TIN, OTHER), file_id, expires_on, verified_by | IX(expires_on) |
| employee_job_history | employee_id, effective_date, department_id, designation_id, branch_id, change_type (JOIN, PROMOTION, TRANSFER, REDESIGNATION, EXIT), note | IX(employee_id, effective_date) |
| shifts | name, branch_id, start_time, end_time, grace_minutes | UQ(branch_id, name) |
| shift_assignments | employee_id, work_date, shift_id | UQ(employee_id, work_date) |
| holidays | holiday_date, name, type (PUBLIC, FESTIVAL, COMPANY, BRANCH_CLOSED), branch_id | UQ NULLS NOT DISTINCT(holiday_date, branch_id) |
| attendance_punches | employee_id, device_id, punched_at, source (DEVICE, WEB, MOBILE, IMPORT) | IX(employee_id, punched_at) |
| attendance_days | employee_id, work_date, first_in, last_out, status (PRESENT, LATE, ABSENT, LEAVE, HOLIDAY, WEEKLY_OFF, HALF_DAY), late_minutes, overtime_minutes, corrected_by, correction_reason | UQ(employee_id, work_date) |
| leave_types | code, name, annual_quota, accrual_rule jsonb, carry_forward_max, is_paid, requires_document_after_days | UQ(code) |
| leave_balances | employee_id, leave_type_id, year, entitled, taken, pending, carried_forward | UQ(employee_id, leave_type_id, year); CK(taken ≥ 0) |
| leave_applications | employee_id, leave_type_id, from_date, to_date, is_half_day, days, reason, handover_to_id, status (PENDING, APPROVED, REJECTED, CANCELLED), approval_request_id, std | CK(to_date ≥ from_date); EXCLUDE overlapping APPROVED ranges per employee |
| review_cycles | name, period_start, period_end, status | UQ(name) |
| performance_reviews | employee_id, cycle_id, reviewer_id, goals jsonb, ratings jsonb, overall_rating, status, acknowledged_at, std | UQ(employee_id, cycle_id) |
| salary_structures *(restricted)* | employee_id, effective_from, basic, house_rent, medical, conveyance, other jsonb, gross, pay_account_enc | UQ(employee_id, effective_from) |
| payroll_runs *(restricted)* | period (YYYY-MM), status (DRAFT, CALCULATED, APPROVED, PAID, LOCKED), totals jsonb, approval_request_id, journal_entry_id | UQ(period) |
| payslips *(restricted)* | run_id, employee_id, earnings jsonb, deductions jsonb, net_pay, paid_via | UQ(run_id, employee_id) |
| salary_advances *(restricted)* | employee_id, amount, installments, balance, status | CK(balance ≥ 0) |

Restricted tables use a separate database schema with row-level security and are reachable only through the payroll service.

#### Integration and reporting

| Table | Main columns | Keys, constraints, indexes |
|---|---|---|
| integration_connections | provider (WOOCOMMERCE, STEADFAST, PATHAO, REDX, SSLCOMMERZ, SMS, SMTP, META_ADS, GA4, ATTENDANCE_DEVICE), name, status (ACTIVE, DISABLED, ERROR), config jsonb (non-secret), secret_ref, last_success_at, last_error_at | UQ(provider, name) |
| external_refs | connection_id, entity_type, entity_id, external_type, external_id, external_parent_id, last_hash, last_synced_at | UQ(connection_id, entity_type, entity_id); UQ(connection_id, external_type, external_id) |
| sync_jobs | connection_id, job_type (PUSH_STOCK, PUSH_PRICE, PULL_ORDERS, PUSH_ORDER_STATUS, PULL_SHIPMENT_STATUS, IMPORT_SETTLEMENT…), status, started_at, finished_at, items_total, items_ok, items_failed, error_summary | IX(connection_id, started_at) |
| sync_job_items | job_id, entity_type, entity_id, direction, status, attempts, error, request_excerpt, response_excerpt | IX(status) — kept 90 days |
| webhook_inbox | connection_id, topic, delivery_id, received_at, signature_valid, payload jsonb, status (RECEIVED, PROCESSED, FAILED, IGNORED), attempts, error | UQ(connection_id, delivery_id) |
| outbox_events | event_type, aggregate_type, aggregate_id, payload jsonb, created_at, published_at, attempts | IX(created_at) where published_at is null |
| report_exports | report_key, params jsonb, requested_by, status, file_id, row_count, expires_at, created_at | IX(requested_by, created_at) |
| report_schedules | report_key, params jsonb, recipients jsonb, cron, format (PDF, XLSX), owner_id, is_active | — |
| saved_views | user_id, module, name, filters jsonb, is_shared | UQ(user_id, module, name) |

### 15.4 Critical tables — illustrative PostgreSQL DDL

The tables below carry the system's integrity, so their constraints are spelled out. Standard audit columns are omitted unless they matter to a constraint or index.

```sql
CREATE EXTENSION IF NOT EXISTS btree_gist;  -- exclusion constraints on date ranges
CREATE EXTENSION IF NOT EXISTS pg_trgm;     -- fuzzy search on names, SKUs, serials
CREATE EXTENSION IF NOT EXISTS citext;      -- case-insensitive email

-- ── Access control ───────────────────────────────────────────────────────────
CREATE TABLE role_permissions (
  role_id        uuid NOT NULL REFERENCES roles(id) ON DELETE CASCADE,
  permission_id  uuid NOT NULL REFERENCES permissions(id),
  data_scope     text NOT NULL CHECK (data_scope IN ('OWN','ASSIGNED','DEPARTMENT','BRANCH','LOCATION','ALL')),
  limits         jsonb,                      -- e.g. {"max_amount": 50000, "max_discount_pct": 5}
  PRIMARY KEY (role_id, permission_id)
);

CREATE TABLE user_roles (
  id           uuid PRIMARY KEY,
  user_id      uuid NOT NULL REFERENCES users(id),
  role_id      uuid NOT NULL REFERENCES roles(id),
  scope_type   text NOT NULL DEFAULT 'GLOBAL' CHECK (scope_type IN ('GLOBAL','DEPARTMENT','BRANCH','LOCATION')),
  scope_id     uuid,                         -- department, branch or location id
  valid_from   timestamptz NOT NULL DEFAULT now(),
  valid_until  timestamptz,
  granted_by   uuid NOT NULL REFERENCES users(id),
  reason       text,
  CHECK ((scope_type = 'GLOBAL') = (scope_id IS NULL)),
  CHECK (valid_until IS NULL OR valid_until > valid_from),
  UNIQUE NULLS NOT DISTINCT (user_id, role_id, scope_type, scope_id)
);

-- ── Gap-free document numbering ──────────────────────────────────────────────
CREATE TABLE number_series (
  id              uuid PRIMARY KEY,
  doc_type        text NOT NULL,             -- SALES_INVOICE, PURCHASE_ORDER, GRN, RMA_CASE, ...
  branch_id       uuid REFERENCES branches(id),        -- NULL = company-wide series
  fiscal_year_id  uuid NOT NULL REFERENCES fiscal_years(id),
  prefix          text NOT NULL,             -- e.g. 'INV-MPC-2627-'
  next_value      bigint NOT NULL DEFAULT 1 CHECK (next_value > 0),
  padding         smallint NOT NULL DEFAULT 6,
  UNIQUE NULLS NOT DISTINCT (doc_type, branch_id, fiscal_year_id)
);
-- Allocated inside the posting transaction; the row lock makes it gap-free:
-- UPDATE number_series SET next_value = next_value + 1 WHERE id = $1
--   RETURNING prefix || lpad((next_value - 1)::text, padding, '0');

-- ── Inventory ────────────────────────────────────────────────────────────────
CREATE TABLE stock_locations (
  id                     uuid PRIMARY KEY,
  branch_id              uuid NOT NULL REFERENCES branches(id),
  code                   text NOT NULL UNIQUE,         -- e.g. MPC-FLOOR, UTR-STORE, RMAC-DEF
  name                   text NOT NULL,
  type                   text NOT NULL CHECK (type IN ('WAREHOUSE','SHOWROOM','DISPLAY','DEFECTIVE',
                                                       'QUARANTINE','RMA_SPARES','TRANSIT','VIRTUAL')),
  is_sellable            boolean NOT NULL DEFAULT false,
  is_online_allocatable  boolean NOT NULL DEFAULT false,
  allow_negative         boolean NOT NULL DEFAULT false,
  is_active              boolean NOT NULL DEFAULT true,
  CHECK (NOT is_online_allocatable OR is_sellable)
);

CREATE TABLE stock_movements (               -- append-only ledger: never UPDATE or DELETE
  id                uuid PRIMARY KEY,
  occurred_at       timestamptz NOT NULL,
  variant_id        uuid NOT NULL REFERENCES product_variants(id),
  location_id       uuid NOT NULL REFERENCES stock_locations(id),
  qty_change        integer NOT NULL CHECK (qty_change <> 0),
  unit_cost         numeric(14,4) NOT NULL CHECK (unit_cost >= 0),
  movement_type     text NOT NULL CHECK (movement_type IN (
                      'OPENING','GRN','SUPPLIER_RETURN','SALE','SALE_RETURN',
                      'TRANSFER_OUT','TRANSFER_IN','ADJUSTMENT','COUNT_VARIANCE',
                      'RMA_IN','RMA_OUT','LOAN_OUT','LOAN_RETURN',
                      'ASSEMBLY_CONSUME','ASSEMBLY_PRODUCE')),
  source_doc_type   text NOT NULL,             -- SALES_INVOICE, GOODS_RECEIPT, STOCK_TRANSFER, ...
  source_doc_id     uuid NOT NULL,
  source_line_id    uuid,
  serial_number_id  uuid REFERENCES serial_numbers(id),
  reason_code       text,
  created_by        uuid REFERENCES users(id),
  created_at        timestamptz NOT NULL DEFAULT now(),
  CHECK (serial_number_id IS NULL OR abs(qty_change) = 1)
);
CREATE INDEX ix_sm_variant_loc_time ON stock_movements (variant_id, location_id, occurred_at);
CREATE INDEX ix_sm_source           ON stock_movements (source_doc_type, source_doc_id);
CREATE INDEX ix_sm_time_brin        ON stock_movements USING brin (occurred_at);
-- Trigger rejects UPDATE and DELETE.

CREATE TABLE stock_levels (                  -- cache of SUM(qty_change), updated in the same transaction
  variant_id     uuid NOT NULL REFERENCES product_variants(id),
  location_id    uuid NOT NULL REFERENCES stock_locations(id),
  qty_on_hand    integer NOT NULL DEFAULT 0,
  qty_reserved   integer NOT NULL DEFAULT 0 CHECK (qty_reserved >= 0),
  qty_available  integer GENERATED ALWAYS AS (qty_on_hand - qty_reserved) STORED,
  updated_at     timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (variant_id, location_id)
);
-- The posting service locks the row (SELECT ... FOR UPDATE) and refuses to go below zero
-- unless stock_locations.allow_negative is true (default false, D-13).

CREATE TABLE serial_numbers (
  id                       uuid PRIMARY KEY,
  variant_id               uuid NOT NULL REFERENCES product_variants(id),
  serial_no                text NOT NULL,
  status                   text NOT NULL CHECK (status IN ('IN_STOCK','RESERVED','IN_TRANSIT','SOLD','IN_RMA',
                             'WITH_SUPPLIER','LOANED','RETURNED_TO_SUPPLIER','SCRAPPED')),
  location_id              uuid REFERENCES stock_locations(id),   -- NULL while with a customer or supplier
  goods_receipt_line_id    uuid REFERENCES goods_receipt_lines(id),
  supplier_id              uuid REFERENCES suppliers(id),
  last_sale_line_id        uuid REFERENCES sales_invoice_lines(id),
  customer_id              uuid REFERENCES customers(id),
  supplier_warranty_until  date,
  UNIQUE (variant_id, serial_no),
  CHECK (status NOT IN ('IN_STOCK','RESERVED','IN_RMA') OR location_id IS NOT NULL)
);
CREATE INDEX ix_serial_search ON serial_numbers USING gin (serial_no gin_trgm_ops);  -- partial-serial lookup at the RMA desk

-- ── Sales ────────────────────────────────────────────────────────────────────
CREATE TABLE sales_orders (
  id                     uuid PRIMARY KEY,
  order_no               text NOT NULL UNIQUE,
  channel                text NOT NULL CHECK (channel IN ('WEBSITE','POS','PHONE','FACEBOOK','WHATSAPP',
                                                         'INSTAGRAM','WHOLESALE','CORPORATE','MARKETPLACE')),
  external_ref           text,                  -- WooCommerce order id
  customer_id            uuid NOT NULL REFERENCES customers(id),
  branch_id              uuid NOT NULL REFERENCES branches(id),
  salesperson_id         uuid REFERENCES employees(id),
  status                 text NOT NULL CHECK (status IN ('DRAFT','PENDING_PAYMENT','PENDING_CONFIRMATION',
                           'CONFIRMED','ON_HOLD','PICKING','PACKED','SHIPPED','DELIVERED','COMPLETED',
                           'CANCELLED','RETURNED')),
  payment_status         text NOT NULL DEFAULT 'UNPAID' CHECK (payment_status IN
                           ('UNPAID','PARTIALLY_PAID','PAID','PARTIALLY_REFUNDED','REFUNDED')),
  delivery_method        text NOT NULL CHECK (delivery_method IN ('PICKUP','COURIER','OWN_DELIVERY')),
  shipping_address       jsonb,                 -- snapshot as entered
  is_preorder            boolean NOT NULL DEFAULT false,
  preorder_promised_by   date,
  subtotal               numeric(14,2) NOT NULL DEFAULT 0,
  discount_total         numeric(14,2) NOT NULL DEFAULT 0 CHECK (discount_total >= 0),
  shipping_charge        numeric(14,2) NOT NULL DEFAULT 0 CHECK (shipping_charge >= 0),
  vat_total              numeric(14,2) NOT NULL DEFAULT 0,
  grand_total            numeric(14,2) NOT NULL DEFAULT 0 CHECK (grand_total >= 0),
  cod_amount             numeric(14,2) NOT NULL DEFAULT 0 CHECK (cod_amount >= 0),
  confirmation_attempts  smallint NOT NULL DEFAULT 0,
  cancel_reason          text,
  version                integer NOT NULL DEFAULT 1,
  created_at             timestamptz NOT NULL DEFAULT now(),
  CHECK (status <> 'CANCELLED' OR cancel_reason IS NOT NULL),
  CHECK (NOT is_preorder OR preorder_promised_by IS NOT NULL)
);
CREATE UNIQUE INDEX uq_so_external ON sales_orders (channel, external_ref) WHERE external_ref IS NOT NULL;
CREATE INDEX ix_so_status ON sales_orders (status, branch_id, created_at);

CREATE TABLE sales_invoices (                -- immutable once posted; corrections via credit notes
  id                 uuid PRIMARY KEY,
  invoice_no         text NOT NULL UNIQUE,     -- Mushak 6.3 serial (format to be validated, Q-36)
  invoice_date       timestamptz NOT NULL,
  branch_id          uuid NOT NULL REFERENCES branches(id),
  sales_order_id     uuid REFERENCES sales_orders(id),   -- NULL for direct POS sales
  pos_session_id     uuid REFERENCES pos_sessions(id),
  customer_id        uuid NOT NULL REFERENCES customers(id),  -- a "Walk-in" customer exists for anonymous sales
  customer_snapshot  jsonb NOT NULL,           -- name, phone, address, BIN exactly as printed
  subtotal           numeric(14,2) NOT NULL,
  discount_total     numeric(14,2) NOT NULL DEFAULT 0,
  vat_total          numeric(14,2) NOT NULL DEFAULT 0,
  sd_total           numeric(14,2) NOT NULL DEFAULT 0,
  shipping_total     numeric(14,2) NOT NULL DEFAULT 0,
  grand_total        numeric(14,2) NOT NULL CHECK (grand_total >= 0),
  status             text NOT NULL CHECK (status IN ('POSTED','CANCELLED')),
  cancelled_reason   text,
  cancelled_by       uuid REFERENCES users(id),
  journal_entry_id   uuid REFERENCES journal_entries(id),
  salesperson_id     uuid REFERENCES employees(id),
  created_by         uuid NOT NULL REFERENCES users(id),
  created_at         timestamptz NOT NULL DEFAULT now(),
  CHECK (status <> 'CANCELLED' OR (cancelled_reason IS NOT NULL AND cancelled_by IS NOT NULL))
);
CREATE INDEX ix_si_branch_date ON sales_invoices (branch_id, invoice_date);
CREATE INDEX ix_si_customer    ON sales_invoices (customer_id, invoice_date);

CREATE TABLE sales_invoice_lines (
  id               uuid PRIMARY KEY,
  invoice_id       uuid NOT NULL REFERENCES sales_invoices(id),
  line_no          smallint NOT NULL,
  variant_id       uuid NOT NULL REFERENCES product_variants(id),
  location_id      uuid NOT NULL REFERENCES stock_locations(id),
  description      text NOT NULL,
  qty              integer NOT NULL CHECK (qty > 0),
  unit_price       numeric(14,2) NOT NULL CHECK (unit_price >= 0),
  discount_amount  numeric(14,2) NOT NULL DEFAULT 0 CHECK (discount_amount >= 0),
  vat_code_id      uuid REFERENCES vat_codes(id),
  vat_amount       numeric(14,2) NOT NULL DEFAULT 0,
  line_total       numeric(14,2) NOT NULL,
  unit_cost        numeric(14,4) NOT NULL,     -- cost snapshot for COGS and margin
  is_gift          boolean NOT NULL DEFAULT false,
  warranty_months  smallint,
  UNIQUE (invoice_id, line_no),
  CHECK (discount_amount <= unit_price * qty)
);
-- Trigger blocks UPDATE/DELETE of lines once the parent invoice exists (invoices are created already posted).

-- ── General ledger ───────────────────────────────────────────────────────────
CREATE TABLE journal_entries (
  id                uuid PRIMARY KEY,
  entry_no          text NOT NULL UNIQUE,
  entry_date        date NOT NULL,
  fiscal_period_id  uuid NOT NULL REFERENCES fiscal_periods(id),
  source_type       text NOT NULL,             -- MANUAL, SALES_INVOICE, GOODS_RECEIPT, SUPPLIER_PAYMENT, ...
  source_id         uuid,
  narration         text,
  status            text NOT NULL CHECK (status IN ('DRAFT','POSTED','REVERSED')),
  reversal_of_id    uuid REFERENCES journal_entries(id),
  posted_at         timestamptz,
  posted_by         uuid REFERENCES users(id),
  CHECK (status = 'DRAFT' OR (posted_at IS NOT NULL AND posted_by IS NOT NULL))
);
-- One active posting per source document (idempotent posting); reversals point to the original.
CREATE UNIQUE INDEX uq_je_source ON journal_entries (source_type, source_id)
  WHERE source_id IS NOT NULL AND reversal_of_id IS NULL AND status <> 'REVERSED';

CREATE TABLE journal_lines (
  id             uuid PRIMARY KEY,
  entry_id       uuid NOT NULL REFERENCES journal_entries(id),
  line_no        smallint NOT NULL,
  account_id     uuid NOT NULL REFERENCES gl_accounts(id),
  debit          numeric(14,2) NOT NULL DEFAULT 0 CHECK (debit  >= 0),
  credit         numeric(14,2) NOT NULL DEFAULT 0 CHECK (credit >= 0),
  party_type     text CHECK (party_type IN ('CUSTOMER','SUPPLIER','EMPLOYEE')),
  party_id       uuid,
  branch_id      uuid REFERENCES branches(id),
  department_id  uuid REFERENCES departments(id),
  campaign_id    uuid REFERENCES campaigns(id),
  memo           text,
  UNIQUE (entry_id, line_no),
  CHECK ((debit = 0) <> (credit = 0)),       -- exactly one side is non-zero
  CHECK ((party_type IS NULL) = (party_id IS NULL))
);
CREATE INDEX ix_jl_account ON journal_lines (account_id, entry_id);
CREATE INDEX ix_jl_party   ON journal_lines (party_type, party_id);
-- Deferred constraint trigger: SUM(debit) = SUM(credit) per entry, checked at COMMIT.
-- Triggers: lines of a POSTED entry are immutable; posting into a CLOSED period is rejected.

-- ── Approval engine ──────────────────────────────────────────────────────────
CREATE TABLE approval_policies (
  id              uuid PRIMARY KEY,
  request_type    text NOT NULL,
  name            text NOT NULL,
  version         integer NOT NULL,
  priority        integer NOT NULL DEFAULT 100,    -- lower value is evaluated first
  conditions      jsonb NOT NULL DEFAULT '{}',     -- e.g. {"amount_gt": 50000, "department": "MKT"}
  is_active       boolean NOT NULL DEFAULT true,
  effective_from  timestamptz NOT NULL,
  UNIQUE (request_type, name, version)
);

CREATE TABLE approval_policy_steps (
  id                   uuid PRIMARY KEY,
  policy_id            uuid NOT NULL REFERENCES approval_policies(id),
  step_no              smallint NOT NULL CHECK (step_no > 0),
  name                 text NOT NULL,
  approver_type        text NOT NULL CHECK (approver_type IN
                         ('ROLE','USER','LINE_MANAGER','DEPARTMENT_HEAD','BRANCH_MANAGER')),
  approver_role_id     uuid REFERENCES roles(id),
  approver_user_id     uuid REFERENCES users(id),
  decision_rule        text NOT NULL DEFAULT 'ANY' CHECK (decision_rule IN ('ANY','ALL')),
  condition            jsonb,                      -- the step applies only when true
  sla_hours            integer CHECK (sla_hours > 0),
  escalate_to_role_id  uuid REFERENCES roles(id),
  UNIQUE (policy_id, step_no),
  CHECK (approver_type <> 'ROLE' OR approver_role_id IS NOT NULL),
  CHECK (approver_type <> 'USER' OR approver_user_id IS NOT NULL)
);

CREATE TABLE approval_requests (
  id               uuid PRIMARY KEY,
  request_no       text NOT NULL UNIQUE,
  request_type     text NOT NULL,
  subject_type     text NOT NULL,
  subject_id       uuid NOT NULL,
  policy_id        uuid NOT NULL REFERENCES approval_policies(id),   -- pinned policy version
  requester_id     uuid NOT NULL REFERENCES users(id),
  department_id    uuid REFERENCES departments(id),
  branch_id        uuid REFERENCES branches(id),
  amount           numeric(14,2),
  status           text NOT NULL CHECK (status IN ('PENDING','APPROVED','REJECTED','RETURNED','CANCELLED')),
  current_step_no  smallint,
  submitted_at     timestamptz NOT NULL,
  completed_at     timestamptz
);
CREATE INDEX ix_ar_subject ON approval_requests (subject_type, subject_id);
CREATE INDEX ix_ar_status  ON approval_requests (status, request_type);

CREATE TABLE approval_assignments (
  id                 uuid PRIMARY KEY,
  request_id         uuid NOT NULL REFERENCES approval_requests(id),
  step_no            smallint NOT NULL,
  approver_id        uuid NOT NULL REFERENCES users(id),
  delegated_from_id  uuid REFERENCES users(id),
  status             text NOT NULL CHECK (status IN ('PENDING','APPROVED','REJECTED','RETURNED','SKIPPED','ESCALATED')),
  due_at             timestamptz,
  acted_at           timestamptz,
  UNIQUE (request_id, step_no, approver_id)
);
CREATE INDEX ix_aa_inbox ON approval_assignments (approver_id, status);   -- "My approvals"
-- Trigger: approver_id must differ from approval_requests.requester_id (SOD-01).

CREATE TABLE approval_actions (                -- append-only history
  id          uuid PRIMARY KEY,
  request_id  uuid NOT NULL REFERENCES approval_requests(id),
  step_no     smallint,
  actor_id    uuid NOT NULL REFERENCES users(id),
  action      text NOT NULL CHECK (action IN ('SUBMIT','APPROVE','REJECT','RETURN','RESUBMIT',
                                              'DELEGATE','ESCALATE','CANCEL','COMMENT')),
  comment     text,
  snapshot    jsonb,                           -- key document fields at the moment of the action
  ip          inet,
  created_at  timestamptz NOT NULL DEFAULT now(),
  CHECK (action NOT IN ('REJECT','RETURN') OR comment IS NOT NULL)
);

CREATE TABLE approval_delegations (
  id             uuid PRIMARY KEY,
  delegator_id   uuid NOT NULL REFERENCES users(id),
  delegate_id    uuid NOT NULL REFERENCES users(id),
  request_types  text[],                       -- NULL = all types
  valid_from     timestamptz NOT NULL,
  valid_to       timestamptz NOT NULL,
  CHECK (delegator_id <> delegate_id),
  CHECK (valid_to > valid_from)
);

-- ── Audit log ────────────────────────────────────────────────────────────────
CREATE TABLE audit_logs (
  id             uuid NOT NULL,
  occurred_at    timestamptz NOT NULL DEFAULT now(),
  actor_type     text NOT NULL CHECK (actor_type IN ('USER','SYSTEM','INTEGRATION')),
  actor_user_id  uuid,                         -- no FK: logs outlive users
  actor_name     text,
  action         text NOT NULL,                -- created, updated, posted, approved, login, permission.granted, export, ...
  module         text NOT NULL,
  entity_type    text,
  entity_id      uuid,
  changes        jsonb,                        -- {"field": [old, new]}; sensitive values masked
  ip             inet,
  user_agent     text,
  request_id     uuid,
  prev_hash      bytea,                        -- optional hash chain for tamper evidence
  row_hash       bytea,
  PRIMARY KEY (id, occurred_at)
) PARTITION BY RANGE (occurred_at);            -- monthly partitions
CREATE INDEX ix_audit_entity ON audit_logs (entity_type, entity_id, occurred_at);
CREATE INDEX ix_audit_actor  ON audit_logs (actor_user_id, occurred_at);
-- The application's database role has INSERT and SELECT only on audit_logs.
```

### 15.5 Integrity and indexing rules

- **Foreign keys on every business relationship**; polymorphic links only for cross-cutting tables (§15.1).
- **CHECK constraints** for statuses, non-negative money and quantities, date ranges and "exactly one of" rules.
- **Partial unique indexes** for "one open session per register", "one primary barcode per SKU", "one active phone per customer", "one posting per source document".
- **Exclusion constraints** (`btree_gist`) to stop overlapping price validity, fiscal years, withholding rules and approved leave.
- **Immutability triggers** on posted invoices, journal lines, stock movements, approval actions and audit logs.
- **Deferred balance check** on journal entries at commit.
- **Search:** trigram indexes on product names, SKUs, serials, customer names and supplier names; phone stored normalized (E.164) with a btree index.
- **List performance:** composite indexes that match the main filters (status + branch + date); BRIN indexes on large append-only tables; monthly partitions for audit logs (and for stock movements if volume demands it).
- **Nightly integrity jobs** (alerting, never auto-fixing): stock levels vs ledger, trial balance = 0, inventory GL balance vs stock valuation, serial status vs last movement, open reservations vs order states.
- **Database roles:** `app_rw` (no DDL, INSERT/SELECT only on audit tables), `app_migrator` (DDL, used only by deployments), `reporting_ro` (read-only, used by the read replica and BI).

### 15.6 Data retention and archival

| Data | Retention (to confirm with auditor and legal) | Notes |
|---|---|---|
| Financial and VAT records, invoices, journals | Longest applicable statutory period; never hard-deleted | Older fiscal years archived to read-only partitions |
| Stock ledger | Same as financial records | Needed for valuation history |
| Audit logs | ≥ 7 years for financial/permission events; 2 years for routine reads | Monthly partitions; cold storage after 2 years |
| Integration logs (sync items, webhook payloads) | 90 days; summaries for 2 years | Payloads may contain personal data |
| Notifications | 90 days read / 1 year unread | — |
| Customer personal data | While the relationship is active + defined period; deletion or anonymization on valid request where the law allows | PDPO alignment; financial records keep the minimum needed |
| Employee records | Employment + statutory period after exit | Payroll in the restricted schema |
| Exports | Download links expire after 7 days | Files deleted after expiry |

### 15.7 Data migration plan

| Data set | Likely source | Approach | Validation |
|---|---|---|---|
| Products, variants, brands, categories, barcodes | WooCommerce + existing stock sheets | Export from WooCommerce; clean in Excel (split brand from category, unify SKUs); import with validation | 100% of active website products mapped to ERP SKUs; duplicate report reviewed |
| Opening stock and cost | Physical count at cut-over + latest cost | Full count per location on cut-over day; cost from last purchase or landed cost | Count sheets signed by location managers; valuation agreed by Finance |
| Serial numbers in stock | Count (scan) | Scan serials of tracked categories during the count | Serial count = quantity for tracked SKUs |
| Customers | WooCommerce, POS, dealer lists | Import; normalize phones; merge duplicates | Duplicate rate report; dealer list signed off by Sales |
| Suppliers | Accounts / procurement lists | Import; bank details verified separately (SOD-02) | Finance verification |
| Open orders, pre-orders and deposits | WooCommerce + order desk | Import open orders with deposit liabilities | Totals match WooCommerce and Finance |
| Open RMA cases | Current RMA log | Import with current status and history notes | Case count matches the RMA desk's list |
| Opening balances (GL, receivables, payables) | Accounting system / auditor | Trial balance at cut-over date; open items for customers and suppliers | Trial balance ties to the closing balances |
| Employees, leave balances | HR files | Import core records in Ph1; balances at Ph1 go-live | HR sign-off |
| Sales history | WooCommerce, POS | Summaries for reporting (Q-55); full detail only if needed for warranty | Totals by month match the source |

**Recommendation:** cut over finance and stock on **1 July 2027**, the start of FY 2027-28 — the year-end stock count becomes the ERP opening stock, and audited closing balances become the opening balances. If the date slips, cut over at the start of a later month, never mid-month.

### 15.8 Entities added beyond the brief

Legal entities · stock locations (typed) · product variants · barcodes · bundles · price lists and price-change requests · serial numbers · reservations · stock counts · reorder rules · stock loans · assembly orders · quotations · import shipments and landed costs · goods receipts · supplier invoices and returns · POS registers and sessions · shipments, couriers and settlements · promotions · refunds and sales returns · warranties · supplier claims · chart of accounts, journals and account mappings · payment accounts and bank statements · petty cash · withholding rules and certificates · VAT codes and returns · fiscal years and periods · number series · files and comments · SoD rules and delegations · sessions, login history and API tokens · integration connections, external refs, sync jobs, webhook inbox and outbox · saved views and report schedules.

---

## 16. Integration architecture

### 16.1 Principles

1. **The ERP works on its own.** Every integration is behind a feature flag with a documented manual fallback; if a provider is down or credentials are missing, staff keep working.
2. **Asynchronous by default:** outbound calls run in queue workers; inbound webhooks are verified, stored in an inbox and acknowledged immediately, then processed.
3. **Idempotent:** every inbound message has a delivery ID or natural key; every outbound push is safe to repeat.
4. **Mapped, not merged:** ERP records link to external records through `external_refs`; neither side's IDs leak into the other's business logic.
5. **Observable:** every job and item is logged, failures are retried with exponential backoff, then dead-lettered and shown on the sync-health screen with a "retry" button.
6. **Least privilege and secrets hygiene:** dedicated integration users, scoped keys, encrypted storage, documented rotation.

```mermaid
flowchart LR
  subgraph ERP["ERP"]
    MODS["Domain modules"] -->|"events (same transaction)"| OUT[("Outbox")]
    OUT --> HUB["Integration Hub<br/>connectors · mappings · retries · dead letter"]
    INB[("Webhook inbox")] --> HUB
    HUB -->|"commands"| MODS
    MON["Sync health dashboard"] --- HUB
  end
  HUB <-->|"REST v3 + batch"| WOO["WooCommerce"]
  WOO -->|"signed webhooks"| INB
  HUB <-->|"create parcel · track"| COUR["Courier APIs"]
  COUR -->|"status callbacks"| INB
  HUB -->|"send"| SMSG["SMS gateway"]
  HUB -->|"send"| MAIL["Email provider"]
  HUB -->|"insights (Ph5)"| ADS["Meta Ads · GA4"]
  FILES["CSV / Excel uploads<br/>bank · MFS · gateway · courier payouts"] --> HUB
  DEV["Attendance devices"] -->|"push or file import"| HUB
  UPT["Uptime monitor"] -->|"incident webhook"| INB
```

### 16.2 Integration inventory

| # | Integration | Purpose | Method | Availability | Phase | Fallback if unavailable |
|---|---|---|---|---|---|---|
| 1 | WooCommerce — products and stock | Push stock and price per SKU | REST API v3 + batch endpoints | **Immediate** — needs API keys from a site admin | Ph2 | Manual updates in WordPress (today's process) |
| 2 | WooCommerce — orders | Import orders; push status, tracking notes, refunds | Signed webhooks + REST polling | **Immediate** — keys + webhook setup | Ph2 | Order desk re-keys orders |
| 3 | WooCommerce — customers | Upsert customers from orders | REST | **Immediate** | Ph2 | Created from order data |
| 4 | WooCommerce — coupons | Push campaign coupons | REST | **Immediate** | Ph4 | Created manually in WooCommerce |
| 5 | SSLCommerz | Verify online payments; reconcile settlements and fees | Validation API / merchant-panel reports | Needs merchant credentials | Ph4 | Upload settlement CSV |
| 6 | bKash / Nagad merchant | Collections and settlements | Merchant/PGW APIs or statement export | Needs merchant agreement and credentials | Ph4–Ph5 | Upload statements |
| 7 | Couriers (Steadfast, Pathao, RedX, Paperfly…) | Book parcels, track status, import COD payouts | Courier merchant APIs + payout files | Needs merchant API credentials per courier | Ph3 | Manual consignment entry; payout CSV import |
| 8 | Transactional email | Notifications, password resets, scheduled reports | SMTP or provider API | **Immediate** — needs DNS records (SPF, DKIM, DMARC) for the sending domain | Ph1 | In-app only |
| 9 | SMS gateway (Bangladesh) | Customer order/RMA updates; optional OTP | Provider HTTP API | Needs provider account and sender-ID approval | Ph3 | Phone calls / manual WhatsApp |
| 10 | Barcode scanners | Scan SKUs and serials | USB/Bluetooth HID ("keyboard wedge") | **Immediate** — no integration | Ph2 | Manual search |
| 11 | Receipt and label printers | 80 mm receipts, barcode labels | Browser printing; optional local print bridge (e.g., QZ Tray) for silent and raw-label printing | **Immediate** | Ph2 | PDF printing |
| 12 | Card terminals | Card payments at branches | Standalone bank terminals; ERP records approval code | **Immediate** — no integration | Ph2 | — |
| 13 | Banks | Statement import; bulk payment files later | CSV/Excel import | **Immediate** (files) | Ph4 | Manual reconciliation |
| 14 | Meta Ads (Facebook/Instagram) | Spend, reach, conversions per campaign | Marketing API | Needs Meta app review and token | Ph5 | CSV export from Ads Manager |
| 15 | Google Analytics 4 | Sessions, conversion, revenue | GA4 Data API (service account) | Needs property access | Ph5 | Manual KPI entry |
| 16 | Uptime monitoring | Website downtime incidents | Monitor webhook | **Immediate** (low-cost monitors) | Ph4 | Manual incident logging |
| 17 | Biometric attendance devices | Attendance punches | Device push/SDK or CSV export | Depends on device model (Q-43) | Ph5 | CSV import |
| 18 | WhatsApp Business Platform | Customer notifications, support inbox | Cloud API (Meta) or a provider | Needs business verification and approved templates | Future | Manual WhatsApp |
| 19 | NBR systems (VAT online, EFD/SDC) | VAT return filing, fiscal devices | No ERP integration assumed — the ERP produces workpapers | Not available / not required (Q-12, Q-36) | — | Manual filing |
| 20 | Existing accounting software (if kept, D-06) | Post summarized vouchers | File export | Depends on D-06 | Ph2 | Manual journal entry |
| 21 | Marketplaces (e.g., Daraz) | Orders and stock | Seller API | Only if used (Q-11) | Future | Manual |

### 16.3 WooCommerce integration design

**Data ownership (D-04)**

| Data | Master | Notes |
|---|---|---|
| SKU and variant structure | ERP | WooCommerce products/variations linked through `external_refs`; SKUs must match |
| Stock quantity and stock status | ERP | WooCommerce `manage_stock = true`; the ERP pushes `stock_quantity`; pre-order SKUs push the backorder setting |
| Regular and sale price | ERP (Q-48) | Sale prices and schedules from approved promotions |
| Titles, descriptions, images, SEO, specification content | WooCommerce | Edited by the website team in WordPress |
| Website categories | WooCommerce, mapped from ERP brand + category | Mapping table; brand sub-categories can stay |
| Publish status | ERP approval → WooCommerce action | Listing approval (§9.3) precedes publishing |
| Orders | Created in WooCommerce; owned by the ERP after import | Status changes after import happen in the ERP and are pushed back |
| Customers | ERP (merged by phone) | WooCommerce accounts remain for customer login |
| Online payments | Gateway → WooCommerce → ERP | ERP reconciles against settlement reports |
| Refunds | ERP | Recorded in WooCommerce for customer visibility |

**Online availability rule**

`online_qty(SKU) = max(0, Σ available over locations flagged is_online_allocatable − safety_buffer(SKU))`

When `online_qty = 0` and the SKU allows pre-orders, the ERP enables backorders so the theme shows "Pre-order"; otherwise the SKU shows out of stock. The ERP pushes absolute quantities; the tiny window between a WooCommerce sale and its import is covered by the safety buffer on fast movers and by the order confirmation step.

**Flows**

| Flow | Trigger | Mechanics |
|---|---|---|
| Stock push | `StockLevelChanged` | Debounced (≈60 s), batched up to 100 items per request on the products and variations batch endpoints; only changed SKUs |
| Price push | `PriceChanged` | Same batching; scheduled sale prices included |
| Full reconciliation | Nightly (e.g., 03:00) | Compare every mapped SKU's stock and price; fix drift; report differences |
| Order import | Webhooks `order.created` / `order.updated` | Verify signature → store in inbox → acknowledge → idempotent upsert keyed by (channel, WooCommerce order ID) |
| Order polling fallback | Every 5 minutes | Fetch orders modified since the last sync, catching missed webhooks |
| Status push | ERP order state changes | Update WooCommerce status and add a customer-visible note with courier and tracking number |
| Refund record | `RefundApproved` | Create a WooCommerce refund record without triggering a gateway refund (Finance pays through the original method) |

**Order status mapping**

| WooCommerce status | ERP order state | Notes |
|---|---|---|
| `pending` | Not imported, or `PENDING_PAYMENT` without reservation | Avoids reserving stock for abandoned online payments |
| `on-hold` | `ON_HOLD` | e.g., awaiting manual payment verification |
| `processing` | `PENDING_CONFIRMATION` (COD) or `CONFIRMED` (prepaid) | Stock reserved |
| `completed` | `COMPLETED` | Set by the ERP after delivery |
| `cancelled` | `CANCELLED` | Reservation released |
| `refunded` | Handled through the returns flow | — |
| `failed` | Ignored and logged | — |
| Custom `shipped` / `delivered` | Only if the site registers custom statuses (Q-47) | Otherwise tracking goes in order notes |

**Security and operations**

- A dedicated WordPress user (Shop Manager role) owns the API keys; keys are stored encrypted in the ERP and rotated yearly or whenever staff with access leave.
- Webhooks are verified with the `X-WC-Webhook-Signature` header (base64 HMAC-SHA256 of the raw body using the webhook secret); unsigned or invalid deliveries are rejected and alerted.
- The ERP's outbound IP is allow-listed in Cloudflare (WAF/bot rules) and Wordfence so API calls are never challenged or rate-limited.
- WooCommerce disables a webhook after repeated delivery failures, so the ERP monitors webhook health and the polling fallback covers gaps.
- Each stock update purges LiteSpeed's cache for that product page — hence pushing only changed SKUs in batches, and running full reconciliations off-peak.
- All integration work is tested first against a **staging copy of the website** (Q-47).

### 16.4 Courier integration design

- One `CourierProvider` interface per courier: book parcel, cancel, get status, parse callback, import settlement.
- Provider differences are absorbed in adapters — e.g., integration libraries report that one courier expects weight in grams and another in kilograms, and each has its own city/zone/area IDs. Official API documentation must be obtained from each courier's merchant support before Phase 3.
- Raw courier statuses are stored, then mapped to the normalized shipment states (§15.3).
- **COD reconciliation:** each payout line is matched by consignment ID; expected COD vs collected, expected charge (rate card) vs deducted, and returned parcels are compared; mismatches go to an exceptions queue for Finance.

### 16.5 Payment settlement design

- Each payment method posts to its own **clearing account** (card, SSLCommerz, bKash, Nagad, courier COD).
- Settlement files or APIs are imported, matched by transaction ID, and fees are posted; the clearing account should net to zero over time.
- Unmatched items appear in a daily exceptions list; ageing clearing balances trigger alerts.

---

## 17. Security architecture

### 17.1 Threat model

| Threat | Example in this business | Main controls |
|---|---|---|
| Account takeover | Phished finance user's password | MFA, breached-password check, login throttling, new-device alerts |
| Insider fraud | Fake refunds, stock write-offs, changed supplier bank account, cash variances | SoD rules (§8.7), approvals, audit trail, anomaly alerts, cycle counts |
| Privilege escalation | Staff grants themselves cost or salary access | Backend authorization, four-eyes on sensitive grants, access reviews |
| Data exfiltration | Exporting the full customer list or cost prices | Export permissions, masking, row limits, audited exports, alerts on mass export |
| Injection and XSS | Malicious input in product descriptions or comments | Parameterized queries, validation, output encoding, HTML sanitization, CSP |
| Insecure direct object reference | Guessing another branch's invoice ID | Scoped queries, 404 on out-of-scope, non-sequential UUIDs |
| Webhook spoofing | Fake "order paid" webhook | HMAC signature verification, replay protection, payment re-validation |
| Ransomware / data loss | Server compromise or operator error | Encrypted off-site backups, point-in-time recovery, restore drills |
| Misconfiguration | Public storage bucket, debug mode on | Infrastructure as code, security checklist in CI/CD, private-by-default storage |
| Supply chain | Vulnerable dependency | Dependency scanning, pinned versions, update cadence |

### 17.2 Layered controls

```mermaid
flowchart TB
  A["Users and integrations"] --> B["Cloudflare<br/>TLS · WAF · DDoS · rate limits · bot rules"]
  B --> C["Nginx<br/>security headers · request limits · only Cloudflare ingress"]
  C --> D["Authentication<br/>session + CSRF · MFA · throttling · device alerts"]
  D --> E["Authorization<br/>permission · data scope · limits · SoD · field masking"]
  E --> F["Domain services<br/>validation · invariants · audit events"]
  F --> G[("PostgreSQL<br/>constraints · least-privilege roles · encryption at rest")]
  F --> H[("Object storage<br/>private · signed URLs · AV-scanned")]
  F --> I["Append-only audit log"]
  G --> J[("Encrypted off-site backups")]
```

### 17.3 Authentication and sessions

| Control | Policy |
|---|---|
| Passwords | Minimum 12 characters; checked against known-breached passwords; hashed with Argon2id (or bcrypt); no forced periodic rotation unless compromise is suspected |
| MFA | TOTP authenticator app; **mandatory** for Super Admin, Directors, Finance, HR, Payroll and any role with sensitive permissions; available to all; recovery codes; MFA resets require admin + identity check |
| Login throttling | Progressive delays and temporary lockout after repeated failures, per account and per IP; alerts on spikes |
| Sessions | HttpOnly, Secure, SameSite cookies; idle timeout 30 minutes (configurable per role); absolute lifetime 12 hours; POS sessions bound to the shift with PIN re-authentication for sensitive actions |
| Session control | Users see and end their own sessions; admins can end anyone's; all sessions end on password change or deactivation |
| Password reset | Single-use hashed token, 30-minute expiry, no user enumeration, user notified, all sessions revoked after reset |
| Integration access | Scoped, expiring API tokens for service accounts; no interactive login |

### 17.4 Data protection

- TLS 1.2+ everywhere with HSTS; encryption at rest for disks and backups.
- Application-level encryption for NID, TIN, bank and salary payment accounts and influencer contacts (`_enc` columns), with a key-rotation procedure.
- Secrets live in environment configuration or a secrets manager — never in the repository.
- Masking in the UI and exports for sensitive classes (§8.4).
- PDPO alignment: data inventory and classification, purpose limitation, marketing consent captured with timestamp, retention schedule (§15.6), process for access/correction/deletion requests, and a breach-response plan.

### 17.5 Application security

| Area | Control |
|---|---|
| Input | Server-side validation of every request (form requests / schemas); file type and size allow-lists |
| Database | ORM and parameterized queries only; raw SQL reviewed |
| Output | React's escaping by default; rich text sanitized server-side with an allow-list; strict Content Security Policy |
| CSRF / CORS | SameSite cookies + CSRF tokens; CORS limited to the ERP's own origin |
| Uploads | Antivirus scan before availability; served from a private bucket with `Content-Disposition: attachment`; never executed |
| Outbound calls | Allow-listed integration hosts only (SSRF protection) |
| Rate limiting | Login, password reset, search, exports and API tokens |
| Mass assignment | Explicit fillable fields; DTOs for commands |
| Dependencies | Composer and npm audits plus automated update PRs; secret scanning |
| Testing | Static analysis in CI; OWASP ZAP baseline against staging; external penetration test before MVP go-live and yearly after |

### 17.6 Audit and monitoring

**Always audited:** logins (success and failure), MFA changes, permission and role changes, approvals and rejections, postings and cancellations of financial and stock documents, price changes, refunds, stock adjustments, supplier bank-detail changes, exports, payroll views, settings changes and integration credential changes.

**Alerts:** failed-login spikes; mass exports; privileged actions outside business hours; sensitive role grants; refunds or adjustments above thresholds; webhook signature failures; backup failures.

Logs are centralized, kept per §15.6, and readable only by authorized roles.

### 17.7 Infrastructure security

- Only Cloudflare can reach the origin on HTTP/HTTPS; administrative access via VPN or tunnel with key-based authentication and MFA — no public SSH.
- Monthly OS and container patching; container image scanning.
- Separate credentials per environment; production data never copied to development; staging uses anonymized copies.
- Least-privilege database roles (§15.5).

### 17.8 Incident response

Severity levels and contacts defined before go-live; steps: contain → assess → eradicate → recover → review. Personal-data breaches follow the PDPO notification requirements (legal to confirm timelines). Post-incident reviews are written and shared with management.

---

# Part D — User experience

This part defines structure and content, not visual design. Wireframes and visual design follow in Phase 0 after requirements are confirmed.

## 18. Navigation and sitemap

### 18.1 Principles

- **Show only what the user may use.** Menus, quick actions, search results and dashboard widgets are filtered by permission; empty modules never appear.
- **One pattern everywhere:** list (filters, saved views, bulk actions) → detail (header, status, tabs: details · lines · activity · approvals · attachments) → actions.
- **Role-based landing page:** each user lands on the dashboard for their primary role.
- **Work comes to the user:** "My Tasks", "My Approvals" and notifications are always one click away.
- **Fast entry:** keyboard shortcuts, barcode scanning in any SKU/serial field, Ctrl+K global search.

### 18.2 Application shell

```text
┌────────────────────────────────────────────────────────────────────────────────────────┐
│ ☰ TD ERP │ Search SKU, serial, order, phone… (Ctrl+K) │ + New ▾ │ Approvals 5 │ Alerts 3 │ Branch: Uttara ▾ │ Sales · A. Karim ▾ │
├──────────────────┬─────────────────────────────────────────────────────────────────────┤
│ Dashboard        │ Breadcrumb › Page title                         [Primary action]    │
│ My Work          │ ─────────────────────────────────────────────────────────────────── │
│   My Tasks       │ Filters · saved views · date range                                  │
│   My Approvals   │                                                                     │
│   My Requests    │ Table / form / detail with tabs                                     │
│ My Department    │                                                                     │
│ ── Modules ──    │                                                                     │
│ Sales            │                                                                     │
│ Inventory        │                                                                     │
│ Procurement      │                                                                     │
│ …only permitted  │                                                                     │
│ Reports          │                                                                     │
│ ──────────────   │                                                                     │
│ Administration   │                                                                     │
│ Profile/Settings │                                                                     │
└──────────────────┴─────────────────────────────────────────────────────────────────────┘
```

**Top bar:** global search · "+ New" quick actions (task, POS sale, order, transfer, expense claim, leave, ticket, RMA intake — filtered by permission) · approvals counter · notifications · branch/location switcher (for users with several scopes) · department indicator · user menu (profile, MFA, sessions, notification preferences, sign out).

### 18.3 Sitemap

```text
/                                Dashboard (role-based)
/my/tasks                        My tasks — list · board · calendar
/my/approvals                    Approvals inbox — pending · history · delegations
/my/requests                     Leave · expense claims · access · purchase requisitions
/my/profile                      Profile · security (MFA, sessions) · notification preferences
/notifications
/department                      Department dashboard · team tasks · requests · reports
/projects                        Projects and boards (all departments)

/sales
  /pos                           POS (full screen) · /pos/sessions (open, close, day-end)
  /orders                        All channels · order detail · confirmation queue
  /fulfillment                   Pick lists · packing · shipments · courier settlements
  /quotations                    Corporate and dealer quotations
  /invoices                      Invoices · credit notes
  /returns                       Returns · exchanges · refunds
  /dealers                       Dealer accounts · statements · credit
  /promotions                    Discounts · coupons · gift rules
  /reports

/inventory
  /stock                         Stock by SKU and location · availability lookup
  /products                      Catalog: products · variants · barcodes · bundles · labels
  /pricing                       Price lists · price-change requests
  /transfers · /adjustments · /counts
  /serials                       Serial lookup and history
  /loans                         Demo, display and review-unit loans
  /assembly                      Build orders
  /reports

/procurement
  /requisitions · /quotations · /purchase-orders · /shipments (imports)
  /receipts (GRN) · /supplier-invoices · /supplier-returns · /suppliers · /reports

/finance
  /overview · /journals · /receivables · /payables · /payments · /expenses · /claims
  /petty-cash · /banking (accounts · statements · reconciliation) · /settlements
  /budgets · /tax (VAT · withholding) · /periods · /reports

/crm
  /customers · /tickets · /interactions · /feedback · /reports

/rma
  /intake · /cases · /warranty-lookup · /supplier-claims · /reports

/marketing
  /campaigns · /calendar · /assets · /influencers · /budget-requests · /analytics

/website
  /requests · /listings · /banners · /issues · /deployments · /maintenance
  /monitoring (uptime · sync health) · /analytics

/hr
  /employees · /onboarding · /attendance · /leave · /schedules · /reviews · /documents
  /payroll (restricted) · /reports

/reports                         Report catalogue · scheduled reports · my exports

/admin
  /users · /roles · /access-requests
  /organization (legal entity · branches · locations · departments · designations)
  /approval-policies · /numbering · /settings · /integrations
  /announcements · /audit-log · /sessions
```

---

## 19. Dashboards by role

### 19.1 Common layout

```text
┌──────────────────────────────────────────────────────────────────────────┐
│ Good morning, <name> · <date> · <branch/department>   [date range ▾]     │
├────────────┬────────────┬────────────┬────────────┐                      │
│  KPI 1     │  KPI 2     │  KPI 3     │  KPI 4     │  role-specific cards │
├────────────┴────────────┴────────────┼────────────┴─────────────────────────┤
│ Primary widget (trend or work queue)  │ My approvals (oldest first)          │
├───────────────────────────────────────┼──────────────────────────────────────┤
│ My tasks and deadlines                │ Alerts (low stock, SLA, sync, cash)  │
├───────────────────────────────────────┴──────────────────────────────────────┤
│ Announcements · recent activity                                               │
└───────────────────────────────────────────────────────────────────────────────┘
```

### 19.2 Content by role

| Role | KPI cards | Main widgets | Quick actions |
|---|---|---|---|
| Director | Revenue today / month-to-date vs last month; gross margin %; cash position (bank + cash + MFS); stock value | Sales by channel and branch; top brands and products; receivables and payables aging; RMA backlog and turnaround; overdue tasks by department; marketing spend vs ROAS; major pending approvals | Approve, open reports |
| Department manager (overlay) | Open / overdue team tasks; pending department approvals; budget used %; team attendance today | Task status by member; department KPIs; leave calendar | Assign task, approve |
| Branch manager | Today's sales vs target; transactions; average basket; cash in drawer | Hourly sales; low stock at branch; incoming transfers; pending returns; staff on duty | Open POS, request transfer, close day |
| Retail sales / cashier | My sales today; open POS session | Recent invoices; stock lookup | New sale, return, RMA drop-off |
| Online order desk | Orders awaiting confirmation; to pack; shipped today; returns to origin this week | Orders by status; overdue dispatches; delivery exceptions | Confirm orders, book courier |
| Wholesale / corporate sales | Dealer sales MTD; overdue dealer receivables; open quotations | Quotations expiring; dealer statements; credit-limit warnings | New quotation, new dealer order |
| Warehouse | Picks pending; transfers to dispatch/receive; receipts expected today; count tasks | Discrepancies; low stock; aging stock | Receive goods, dispatch transfer, start count |
| Procurement | POs pending approval; shipments in transit; overdue deliveries | ETA timeline; reorder suggestions; supplier performance | New PO, update shipment |
| Finance | Cash and bank balances; receivables due; payables due this week; pending payment approvals | Expense claims queue; budget utilization by department; unreconciled settlements (COD, gateway, MFS); VAT estimate this month | Record receipt, pay supplier, reconcile |
| Marketing | Active campaigns; spend vs budget; ROAS/ROI; content due this week | Content calendar; pending content approvals; influencer deliverables due | New campaign, new budget request |
| Website team | Open requests by type; open bugs by severity; 30-day uptime; sync errors | Last stock/price push; failed sync items; deployments this week; listings pending | New request, retry sync |
| Customer support | Open tickets; at risk of SLA breach; first response time; CSAT | Tickets by category; escalations; today's new tickets | New ticket, customer lookup |
| RMA | Cases by stage; average turnaround; SLA breaches; awaiting supplier | Today's intake and deliveries; supplier claims pending; defect rate by brand | New intake, warranty lookup |
| HR | Headcount; present / late / absent today; pending leave | Probation ending; expiring documents; onboarding in progress | Add employee, approve leave |
| Every employee | My open tasks; pending requests; leave balance | Announcements; my deadlines | New task, apply leave, expense claim |

### 19.3 Dashboard rules

- Every widget respects permissions and data scope; numbers link to the filtered list behind them.
- One definition per KPI (e.g., "revenue = posted invoices net of VAT and credit notes"), documented in the report catalogue so every dashboard agrees.
- Branch and date-range selectors apply to the whole dashboard; operational widgets refresh in near real time, financial ones on load.

---

# Part E — Delivery

## 20. Development roadmap

### 20.1 Changes to the phases proposed in the brief (D-07)

| Brief's phase plan | Proposed change | Why |
|---|---|---|
| Finance, Marketing and Website in Phase 2, before Inventory and Sales | Move **Catalog, Inventory, Procurement, Sales/POS and Finance core** into Phase 2 as the MVP; Marketing and Website department modules move to Phase 4 | Finance postings, website sync and RMA all depend on products, stock and sales. Building Finance first means building it on manual entries and reworking it later |
| Task management and approvals in Phase 2 | Move into **Phase 1** | They are platform services every module needs; they give every department daily value early, which drives adoption |
| Website synchronization in Phase 5 | Move **stock, price and order sync into Phase 2** | Overselling and re-keying website orders are among the costliest problems; sync is the main reason to centralize stock |
| Returns and refunds in Phase 4 | Basic returns and exchanges in **Phase 2** (POS needs them on day one); full flow in Phase 3 | A shop cannot go live without returns |
| HR entirely in Phase 5 | **Leave applications in Phase 1** (first approval use case); the rest in Phase 5 | Simple, high-adoption feature that exercises the approval engine early |

Marketing and Website teams are not left waiting: from Phase 1 they run their work on the task engine (department boards, request templates, approvals); Phase 4 adds their specialized modules.

### 20.2 Indicative timeline

Assumes about four full-stack developers, one QA engineer, a part-time designer and a product owner (Q-02). Estimates are ±30% until §26 is answered.

```mermaid
gantt
  title Tech Diversity ERP — indicative timeline
  dateFormat YYYY-MM-DD
  axisFormat %b %Y
  section Discovery
  Phase 0 Discovery and design             :p0, 2026-12-01, 4w
  section Build and rollout
  Phase 1 Foundation and collaboration     :p1, after p0, 10w
  Phase 2A Catalog inventory procurement   :p2a, after p1, 8w
  Phase 2B Sales POS website sync finance  :p2b, after p2a, 8w
  MVP cut-over on FY start                 :milestone, m1, 2027-07-01, 0d
  Phase 3 Customer and service operations  :p3, after p2b, 10w
  Phase 4 Department ops and finance depth :p4, after p3, 10w
  Phase 5 HR payroll and analytics         :p5, after p4, 12w
```

Avoid rollouts in Eid weeks (approximately March and May 2027), during big campaigns (e.g., 11.11) and in the last fortnight of June except for the planned cut-over.

### 20.3 Phase 0 — Discovery and design (≈4 weeks)

| Aspect | Detail |
|---|---|
| Scope | Turn this draft into an approved baseline and remove the biggest unknowns |
| Activities | Management answers §26; one 90-minute workshop per department; approval thresholds and permission matrix signed off; data audit (product master, stock sheets, customer lists); wireframes for POS, order processing, transfers, RMA intake, approvals inbox; technical spikes (WooCommerce API on a staging site, Bangla PDF rendering, one courier sandbox); repository, CI and environments set up; ADRs written |
| Dependencies | Executive sponsor and product owner named; access to a staging copy of the website |
| Deliverables | Spec v1.0 (baseline); prioritized backlog; data clean-up plan; UX wireframes; environment and CI ready |
| Completion criteria | Spec v1.0 signed by the Managing Director and department heads; ★ questions answered; staging site and API keys available |

### 20.4 Phase 1 — Foundation and collaboration (≈10 weeks)

| Aspect | Detail |
|---|---|
| Scope | Platform services and the tools every department uses daily |
| Features | Login, MFA, sessions, password reset · users and core employee records · org structure (legal entity, branches, locations, departments, designations) · RBAC engine and admin UI · audit log · settings, number series, fiscal years · files and comments · in-app and email notifications · announcements · approval engine and inbox · tasks and projects (boards, comments, attachments, reminders) · leave applications · access requests · expense claims (request and approval; payment recorded manually until Phase 2) · basic dashboards |
| Dependencies | Phase 0 |
| Database tables | Organization/identity/access, settings, fiscal years/periods, number_series, files, comments, audit_logs, notifications, announcements, approval_*, projects, tasks*, leave_types, leave_balances, leave_applications, holidays, access_requests, expense_claims, expense_claim_lines |
| Backend | Authorization middleware, policies and query scopes; audit pipeline; notification dispatcher; approval engine with SLA/escalation jobs; task API; scheduler (reminders, role expiry); OpenAPI docs |
| Frontend | App shell and navigation; login and MFA; admin screens (users, roles, policies, settings); tasks (list, board, calendar); approvals inbox; announcements; notification center; profile |
| Testing | Permission matrix tests for every endpoint; approval engine unit tests (routing, SoD, delegation, escalation, versioning); authentication and rate-limit security tests; E2E: login with MFA, leave request and approval, task lifecycle |
| Completion criteria | All staff onboarded with correct roles; two weeks of real use for tasks, approvals and leave; no open critical/high security findings; every admin action visible in the audit log |

### 20.5 Phase 2 — Retail core, the MVP (≈16 weeks: 2A + 2B)

| Aspect | Detail |
|---|---|
| Scope | One source of truth for products, stock, sales and money; website synchronized |
| Features — 2A | Catalog (products, variants, barcodes and labels, bundles, price lists, price-change approval, margin guard) · stock locations · stock ledger, transfers, adjustments, counts, serials, reservations, reorder alerts, valuation · suppliers · requisitions · purchase orders · goods receipts · supplier invoices · basic import shipments with manual landed cost · WooCommerce product mapping and stock/price push |
| Features — 2B | POS (sessions, split payments, discounts with approval, receipts/invoices, returns and exchanges) · sales orders for all channels with COD confirmation · fulfillment basics (pick, pack, manual courier consignment) · Mushak 6.3 invoice format · customer payments and refunds · WooCommerce order import and status push · Finance core (chart of accounts, automatic postings, payment accounts, cash and bank books, receivables, payables, supplier payments with approval, expenses, petty cash, claim payments, trial balance) · daily summaries · data migration |
| Dependencies | Phase 1; catalog owner named; VAT consultant reviews invoice format and posting rules; WooCommerce API keys and staging site |
| Database tables | Catalog, inventory, procurement, sales/POS/fulfillment and finance-core tables in §15.3; integration_connections, external_refs, sync_jobs, sync_job_items, webhook_inbox, outbox_events |
| Backend | Stock posting service with row locks; moving-average costing; posting engine and account mappings; document numbering; WooCommerce connector (batching, webhooks, polling, reconciliation); PDF generation; idempotent POS endpoints |
| Frontend | POS (keyboard and scanner first, full screen); stock lookup; transfer/count/receipt screens for tablets; order desk queue; finance screens; sync-health dashboard |
| Testing | Ledger invariants (stock and GL); costing and posting unit tests; WooCommerce contract tests against staging; E2E: POS sale with serial, return/exchange, transfer, receipt, website order to dispatch; performance test of POS and stock push; external penetration test; two mock cut-overs with real data |
| Completion criteria | Cut-over completed with a signed opening stock count; daily trial balance balanced; stock-level vs ledger check clean for 2 weeks; website sync error rate < 0.5% with every error visible; POS checkout < 2 s p95; UAT signed by Sales, Warehouse, Finance and Website heads; first month-end close (July 2027) run in parallel with the old method and agreed |

### 20.6 Phase 3 — Customer and service operations (≈10 weeks)

| Aspect | Detail |
|---|---|
| Scope | Customers, warranty, dealers and delivery |
| Features | RMA (warranty registry, intake, inspection, repair, replacement, supplier and dealer claims, paid repair, branch drop-off) · CRM (customer 360, tickets, follow-ups, feedback, SLAs, escalation) · full returns and refunds · courier API integration and automated COD reconciliation · SMS notifications · pre-orders with deposits and 60-day alerts · dealer accounts (price tiers, credit control, statements) and quotations · stock loans · assembly orders · back-in-stock alerts |
| Dependencies | Phase 2 (sales with serials); courier API credentials; SMS provider and sender ID |
| Database tables | Warranty/RMA, CRM, courier settlement, quotations, stock_loans, assembly_*, stock_alert_subscriptions |
| Testing | RMA lifecycle E2E (customer, dealer, supplier claim); courier contract tests; COD reconciliation with real payout files; SMS template tests (Bangla) |
| Completion criteria | All open RMA cases migrated and tracked; customer SMS live; COD reconciliation automated for the main courier(s); RMA and CRM managers sign off |

### 20.7 Phase 4 — Department operations and finance depth (≈10 weeks)

| Aspect | Detail |
|---|---|
| Scope | Marketing, website operations and full financial management |
| Features | Marketing (campaigns, calendar, assets, influencers, budget requests, spend, ROI with coupon attribution) · Website (request intake, listings checklist, banners, bugs, deployments, maintenance, incidents with uptime webhook) · budgets and budget vs actual · full financial statements by branch/department/channel · VAT registers and return workpaper · withholding certificates · bank reconciliation · gateway/MFS settlement reconciliation · supplier performance · automated landed cost |
| Dependencies | Phase 2 finance core; VAT consultant validation; bank statement formats |
| Testing | Budget and commitment calculations; VAT register reconciliation to postings; reconciliation matching tests; UAT with Finance and the VAT consultant |
| Completion criteria | A month-end close completed fully in the ERP; VAT workpaper accepted by the consultant; marketing budget workflow in use for a live campaign |

### 20.8 Phase 5 — HR, payroll and analytics (≈12 weeks)

| Aspect | Detail |
|---|---|
| Scope | People management and advanced insight |
| Features | Full HR (attendance devices, rosters, reviews, documents, onboarding/offboarding) · payroll (restricted schema) · scheduled reports and comparisons · automation rules · Meta Ads and GA4 integrations · optional offline-capable POS and mobile scanning PWA · read replica for BI |
| Dependencies | Device model (Q-43); payroll policy decisions (Q-44, Q-45) |
| Testing | Payroll calculations against two months of real payroll (parallel run); access tests for payroll data; analytics reconciliation to ledgers |
| Completion criteria | Two consecutive payroll runs match the existing process; Directors use dashboards and scheduled reports in place of manual MIS |

---

## 21. MVP feature list

**MVP = Phase 1 + Phase 2.** It is what must work on cut-over day.

| Area | In the MVP |
|---|---|
| Access and administration | Login with MFA, users, roles and scopes, approval policies, audit log, settings, numbering, announcements |
| Collaboration | Tasks and projects for every department, approvals inbox, notifications (in-app + email), leave and expense-claim requests |
| Catalog | Products, variants, barcodes, labels, bundles, price lists, price-change approvals, margin guard |
| Inventory | Multi-location stock, ledger, transfers, adjustments with approval, counts, serials, reservations, reorder alerts, valuation |
| Procurement | Suppliers, requisitions, purchase orders, goods receipts, supplier invoices, basic import shipments with manual landed cost |
| Sales | POS with sessions and day-end close, split payments, discounts with approval, returns/exchanges, orders for every channel, COD confirmation, basic fulfillment, invoices, refunds |
| Website | Product mapping, stock and price push, order import, status and tracking push, sync-health screen |
| Finance | Chart of accounts, automatic postings, cash and bank books, receivables, payables, supplier payments, expenses, petty cash, claim payments, trial balance, daily summaries |
| Reporting | Role dashboards; standard sales, stock, purchase and cash reports; Excel/PDF export |

**Not in the MVP (planned later):** RMA module and CRM tickets (Ph3 — RMA continues on its current method for about 10 weeks, with serials already captured from day one); courier APIs and automated COD reconciliation (Ph3); SMS (Ph3); dealer credit control and quotations (Ph3); pre-order deposits automation (Ph3); assembly orders and stock loans (Ph3); marketing and website department modules (Ph4); budgets, full financial statements, VAT workpapers, bank reconciliation (Ph4); attendance, reviews and payroll (Ph5); analytics integrations, offline POS, mobile app (Ph5/Future).

If warranty is the most painful problem today (Q-03), a **lightweight RMA tracker** (intake, status, notifications) can move into Phase 2B in exchange for deferring part of the Finance core.

---

## 22. Testing strategy

### 22.1 Test levels

| Level | What | Tools / approach | Gate |
|---|---|---|---|
| Unit | Domain logic: costing, posting rules, pricing and margin guard, approval routing, permission evaluation, SLA calculations | Pest/PHPUnit; Vitest for frontend logic | ≥ 80% line coverage on finance, inventory and authorization code |
| Integration | API endpoints with a real PostgreSQL database; transactions; constraints | Laravel HTTP tests in CI with a disposable database | All green |
| Authorization matrix | Every endpoint × every role → expected allow/deny; data-scope leakage tests | Generated from the permission matrix (§8.6) | Any unexpected allow fails the build |
| Contract | WooCommerce, courier and SMS payloads | Recorded fixtures + scheduled runs against staging/sandboxes | Run before each release touching integrations |
| End-to-end | Critical journeys (below) | Playwright on staging | Must pass before release |
| Performance | POS checkout, stock push bursts, report queries, 11.11-style order spikes | k6 against staging with production-like data volumes | NFR-01 to NFR-05 met |
| Security | Static analysis, dependency audit, DAST baseline, penetration test | Larastan, Composer/npm audit, OWASP ZAP, external tester | No open critical/high findings at go-live |
| Accessibility | Core flows | axe in CI + manual keyboard checks | WCAG 2.2 AA issues fixed on core flows |
| Data migration | Every migrated data set | Reconciliation reports (§15.7) | Signed off by data owners |
| UAT | Real scenarios per department | Department champions with scripted + exploratory tests | Written sign-off per department |
| Parallel run | First ERP month-end close vs the old method | Finance compares results | Differences explained and agreed |

### 22.2 Critical journeys (E2E)

1. POS sale with a serial-tracked item, split payment and printed invoice; same-day return and exchange.
2. Website order (COD) → import → confirmation call → pick/pack → invoice → shipment → delivered → COD remittance.
3. Purchase requisition → PO approval → goods receipt with serials → supplier invoice → payment with approval.
4. Transfer request → dispatch → receive with a discrepancy → adjustment approval.
5. Stock count → variance review → approval → posting.
6. Price change below margin → Director approval → new price on POS and website.
7. Marketing budget request → three-level approval → expense against the campaign (Ph4).
8. RMA intake → inspection → replacement from stock → supplier claim → settlement (Ph3).
9. Permission change → effect visible immediately → audit entry recorded.

### 22.3 Invariants checked automatically

- Stock levels equal the sum of the stock ledger for every SKU and location.
- Every journal entry balances; the trial balance is always zero.
- Inventory GL balance equals the stock valuation report.
- No posted document or audit row was modified.
- Every serial number's status matches its last movement.
- No user can see records outside their data scope (randomized scope tests).

### 22.4 Environments and test data

- **Local** (developers) → **CI** (disposable) → **Staging** (production-like, connected to the WooCommerce staging site and courier sandboxes) → **Production**.
- Staging uses an anonymized copy of production data (phones, names, NIDs masked); production data is never used on developer machines.
- Seeded demo data for training: realistic products, branches and roles.

### 22.5 Defects and release gates

| Severity | Example | Release rule |
|---|---|---|
| Critical | Wrong stock or ledger posting; data leak; POS unusable | Blocks release; hotfix immediately in production |
| High | A department's main flow broken with no workaround | Blocks release |
| Medium | Workaround exists | Fix in the next release |
| Low | Cosmetic | Backlog |

---

## 23. Deployment and maintenance

### 23.1 Environments and hosting

| Environment | Purpose | Indicative size |
|---|---|---|
| Production | Live system | App host 4 vCPU / 8 GB; managed PostgreSQL (or a dedicated DB host) 2–4 vCPU / 8 GB with point-in-time recovery; Redis; object storage |
| Staging | UAT, integration tests, training | Smaller single host |
| CI | Automated tests | Hosted runners |

**Hosting location (D-03):** the nearest international cloud region (India or Singapore) or a Bangladeshi data center — decided after legal review of the PDPO. The containerized setup runs in either.

### 23.2 CI/CD pipeline

1. Pull request → linting, static analysis, unit/integration tests, authorization matrix tests, dependency audit, build.
2. Code review by a second developer (required for merge).
3. Merge to main → build container images → deploy to staging → E2E and contract tests.
4. Release approval by the product owner → deploy to production outside business hours (after 22:00 Asia/Dhaka) → smoke tests → automatic rollback on failure.
5. Database migrations use expand-and-contract (backward-compatible first, cleanup later) so releases need no downtime.

### 23.3 Release and change management

- Release every two weeks; hotfixes any time with post-release review.
- Feature flags for partially built features and integrations.
- Release notes to department champions; change freezes around Eid, big campaigns and fiscal year-end.
- Changes to roles, approval policies and tax rates are configuration changes, made by authorized admins and audited — no deployment needed.

### 23.4 Monitoring and alerting

Uptime checks (app and key endpoints) · error tracking · response times · queue length and failed jobs · database health (connections, slow queries, replication lag, disk) · backup success · certificate expiry · integration health (webhook failures, sync drift, settlement exceptions) · security alerts (§17.6). Alerts go to the on-call developer and the system admin; critical ones also to the product owner.

### 23.5 Backup and disaster recovery

| Item | Policy |
|---|---|
| Database | Continuous WAL archiving for point-in-time recovery (RPO ≤ 15 min); daily full backup |
| Retention | Daily for 35 days; monthly for 12 months; yearly per §15.6 |
| Location | Encrypted, off-site, in a different provider/region from production |
| Files | Object storage versioning; deleted files recoverable for 30 days |
| Restore drills | Quarterly full restore to a clean environment, timed against RTO ≤ 4 h, results recorded |
| Runbook | Step-by-step recovery for database loss, host loss, region outage and ransomware |
| Branch fallback | Pre-numbered manual invoice books and a back-entry procedure for outages (D-10); backup 4G connection and UPS per branch |

### 23.6 Support model

| Level | Who | Handles |
|---|---|---|
| L1 | Department champions | "How do I…", basic data fixes, first triage |
| L2 | System administrator | Users, roles, settings, master data, integration retries |
| L3 | Development team | Defects, changes, incidents |

| Severity | Example | Response | Target restore/fix |
|---|---|---|---|
| S1 | POS or the whole ERP down; wrong postings | 30 min | 4 h |
| S2 | One module or integration down; workaround painful | 1 h | 1 business day |
| S3 | Minor defect with workaround | 1 business day | Next release |
| S4 | Request or cosmetic issue | 3 business days | Backlog |

### 23.7 Training and change management

- Train-the-trainer: champions trained first, then they train their teams.
- Short role-based sessions (POS, warehouse, finance, approvals) on the staging environment with demo data.
- Quick-reference guides per role and short screen recordings; Bangla explanations where helpful.
- Management visibly uses the system (approvals, dashboards) from Phase 1 — the strongest adoption signal.
- Old tools for a process are retired on a fixed date after go-live, so parallel spreadsheets don't linger.

### 23.8 Cut-over checklist (MVP)

1. Master data frozen and validated (products, customers, suppliers, price lists).
2. All users created with verified roles; MFA enrolled for privileged users.
3. Printers, scanners, label templates and invoice formats tested at every branch.
4. WooCommerce mapping verified on staging; webhooks configured; IP allow-listing done.
5. Stock movements frozen at close of business on cut-over eve; full count per location; serials scanned; counts signed.
6. Opening stock with cost, opening balances, open orders, deposits and supplier/customer open items imported and reconciled.
7. Go/no-go meeting with the Managing Director and department heads; rollback plan agreed.
8. Go-live; developers and champions on site at both branches and the order desk on day one.
9. Four weeks of hypercare: daily stand-up, issue log, daily reconciliation reports.

### 23.9 Indicative operating costs (to be quoted)

| Item | Order of magnitude |
|---|---|
| Hosting (production + staging + backups) | Low hundreds of US dollars per month |
| Email sending | Low (tens of dollars per month at these volumes) |
| SMS | Per message; Bangla (Unicode) messages cost more per character |
| Courier and payment APIs | Usually included with merchant accounts |
| Error tracking / monitoring | Free to low tiers at this scale |
| Penetration test | One-off before go-live, then yearly |

### 23.10 Maintenance calendar

| Frequency | Activity |
|---|---|
| Daily | Backup verification, integration exceptions review, integrity-check results |
| Weekly | Dependency update review, queue and error trends |
| Monthly | OS and container patching, security alert review, partition creation (audit logs), performance review |
| Quarterly | Restore drill, access review, DR runbook review |
| Yearly | Framework/runtime upgrades, penetration test, API key rotation, retention purge per §15.6, tax-rate review after the June budget |

---

## 24. Risks and bottlenecks

### 24.1 Risk register

| ID | Risk | Likelihood | Impact | Mitigation | Owner |
|---|---|---|---|---|---|
| R-01 | Scope creep — trying to build everything at once | High | High | Phased MVP; product owner with authority; change control against this spec | Product owner |
| R-02 | Team too small, or knowledge held by one developer | Medium | High | Staffing per Q-02; code reviews; documentation and ADRs; pairing on core modules | Sponsor |
| R-03 | Poor master data (duplicate products, inconsistent SKUs, brand inside categories) | High | High | Phase 0 data audit and clean-up; named catalog owner; validated imports | Catalog owner |
| R-04 | Inaccurate opening stock | Medium | High | Full count at cut-over (fiscal year-end); signed count sheets; mock cut-overs | Warehouse manager |
| R-05 | Website sync failure causes overselling | Medium | High | Safety buffers, nightly reconciliation, monitoring and alerts, manual fallback | Website lead |
| R-06 | Low adoption — staff stay on chat and spreadsheets | Medium | High | Champions, training, simple UX, management using it daily, retiring old tools on a date | Department heads |
| R-07 | VAT or accounting non-compliance, including rules for software that issues Mushak 6.3 | Medium | High | VAT consultant and auditor review invoice format, postings and registers before go-live; rates as configuration | Finance manager |
| R-08 | Branch internet or power outage stops sales | Medium | Medium | Backup 4G and UPS; manual invoice book with back-entry procedure; offline POS later | Branch managers |
| R-09 | Security breach or insider fraud | Medium | High | MFA, RBAC, SoD, audit, alerts, penetration test | System admin |
| R-10 | Approvals bottleneck at Directors | High | Medium | Sensible thresholds, delegation, SLAs with escalation, mobile approvals, approval analytics | Directors |
| R-11 | Courier or payment API changes, limits or downtime | Medium | Medium | Adapter pattern, monitoring, CSV fallbacks | Developers |
| R-12 | PDPO non-compliance (hosting location, consent, retention) | Medium | High | Legal review before choosing hosting; data classification; consent capture | Sponsor + legal |
| R-13 | Report performance degrades with growth | Low | Medium | Indexes, materialized views, background exports, read replica | Developers |
| R-14 | Cloudflare or Wordfence blocks ERP API traffic | Medium | Medium | Allow-listing, monitoring of 403/429 responses | Website lead |
| R-15 | Timeline collides with Eid, campaign peaks or year-end | Medium | Medium | Cut-over on 1 July; change freezes; realistic buffers | Product owner |
| R-16 | Long-term maintenance burden of a custom system | Medium | High | Standards, tests, documentation; conscious D-01 decision | Sponsor |

### 24.2 Likely operational bottlenecks the ERP should remove

| Bottleneck | How the ERP helps |
|---|---|
| Customers calling to ask for RMA status | Automatic SMS at each stage; status lookup for support staff |
| COD confirmation calls | Confirmation queue with call-outcome logging and auto-cancel rules |
| Re-keying website orders | Automatic import with status sync |
| Updating prices in two places | One price list feeding POS and website |
| Counting cash at closing without a reference | POS sessions with expected cash and variance approval |
| Approvals chased by phone | Approval inbox with SLAs, reminders and delegation |
| Branches running out of fast movers | Reorder rules and transfer requests |
| Finance reconciling COD and gateway payouts by hand | Settlement imports with automatic matching |

---

# Part F — Decisions and questions

## 25. Decisions required

| ID | Decision | Options | Recommendation | Needed by |
|---|---|---|---|---|
| D-01 | Build approach | Custom build · adopt ERPNext · hybrid with existing accounting | Custom modular monolith **if** a dedicated team is committed; otherwise run a 2-week ERPNext proof-of-concept first (§13.2) | Start of Phase 0 |
| D-02 | Technology stack | Laravel + React/TS + PostgreSQL · NestJS · Django | Laravel + React/TypeScript + PostgreSQL + Redis (§13.3) | Phase 0 |
| D-03 | Hosting location | International cloud region (India/Singapore) · Bangladeshi data center | Decide after PDPO legal review; architecture stays portable | Phase 0 |
| D-04 | System of record split | ERP masters SKU/price/stock/orders · WooCommerce masters more | ERP: SKU, price, stock, customers, orders, invoices. WooCommerce: web content (§16.3) | Phase 0 |
| D-05 | Inventory valuation | Moving weighted average · FIFO | Moving weighted average (simple, IAS 2-compliant) unless the auditor prefers FIFO | Phase 0 |
| D-06 | Accounting scope | Full GL in the ERP · export to existing accounting software | Full GL in the ERP from Phase 2 (one source of truth); export option only as a transition aid | Phase 0 |
| D-07 | Phase order | Retail core first · departments first (brief) | Retail core first (§20.1) | Phase 0 |
| D-08 | Serial capture point | At receipt · at sale · per category | Per category: high-value items at receipt, others at sale (Q-22) | Phase 0 |
| D-09 | Revenue recognition for online/COD | At dispatch (invoice) · at delivery | Auditor to decide (Q-37); the system supports both | Phase 2 design |
| D-10 | Branch resilience | Offline POS in MVP · connectivity redundancy + manual fallback | Redundancy + manual fallback for MVP; offline POS later if outages are frequent | Phase 0 |
| D-11 | Customer identity | Phone · email · both | Normalized mobile number as the primary match key | Phase 0 |
| D-12 | Task statuses | Brief's seven · add "Cancelled" | Add "Cancelled" (creator withdraws) distinct from "Rejected" | Phase 0 |
| D-13 | Negative stock | Allowed · blocked | Blocked by default; configurable per location | Phase 0 |
| D-14 | Staff login | ERP accounts with MFA · SSO with Google/Microsoft | ERP accounts with MFA now; SSO later if the company uses Workspace/365 | Phase 1 |
| D-15 | MVP cut-over date | 1 July 2027 · another month start | 1 July 2027 (FY 2027-28 start) | End of Phase 1 |

---

## 26. Questions for management

★ = needed before the design can be finalized. The "working assumption" column shows what this draft assumes if no answer is given.

### A. Strategy, scope and team

| ID | Question | Why it matters | Working assumption |
|---|---|---|---|
| Q-01 ★ | Is a custom-built ERP a firm decision, or should we first evaluate adopting an open-source ERP (e.g., ERPNext) and customizing it? | Changes cost, timeline and long-term ownership (D-01) | Custom build |
| Q-02 ★ | Who will build and run the system — how many in-house developers and with which skills, an outside firm, or both? Who will be the product owner with authority over scope? | The plan assumes ~4 developers + QA + product owner | In-house team of ~4 |
| Q-03 ★ | What are the three most painful problems today (stock mismatches, untracked warranty, slow approvals, no margin visibility, re-keying orders…)? | Decides what goes live first | Stock and website sync first |
| Q-04 | Are there dates the go-live must hit or avoid (Eid, 11.11 and other campaigns, June year-end)? | Cut-over planning | 1 July 2027 cut-over |
| Q-05 | What monthly budget is acceptable for hosting and services (SMS, email, APIs)? | Hosting choices | Low hundreds of USD/month |

### B. Organization and people

| ID | Question | Why it matters | Working assumption |
|---|---|---|---|
| Q-06 ★ | How many employees work in each department and location, and how many will use the ERP now and in two years? | Licences, sizing, training, roles | 40–80 staff, 30–60 users |
| Q-07 | Is Tech Diversity Ltd one legal entity with one trade licence and one VAT BIN (central registration), or are there sister concerns or separately registered branches? | Multi-entity design, VAT returns, transfer challans | One entity, central registration |
| Q-08 | What is at the Turag (Dolipara) address, and where is stock physically held — separate warehouse/godown, corporate office, branches? | Stock location model | Stock at branches and the corporate office |
| Q-09 | Who heads each department? Do some people work across departments (e.g., website and marketing)? Who should own product data and online order fulfillment? | Roles, approvals, ownership | — |
| Q-10 | What are each branch's working hours, weekly closing day and shift patterns? | Calendars, SLAs, attendance | Per-branch calendars |

### C. Sales, pricing and customers

| ID | Question | Why it matters | Working assumption |
|---|---|---|---|
| Q-11 ★ | What share of revenue comes from the website, walk-in at Multiplan and Uttara, phone/Facebook/WhatsApp orders, dealers, corporate customers and marketplaces (e.g., Daraz)? | Prioritization of channels | Website + branches dominant |
| Q-12 | What do branches use for billing today (software, WooCommerce POS, manual)? Has NBR required any branch to use an EFD/SDC fiscal device? | POS design, migration, compliance | Standalone billing tool; no EFD |
| Q-13 | Which payment methods are accepted per channel (cash, card terminals and which banks, bKash/Nagad merchant, SSLCommerz, bank transfer, cheque, COD, EMI)? Which banks provide EMI? | Clearing accounts and reconciliation | All listed except cheques at branches |
| Q-14 | Is the price the same online and in-store? Are there dealer or corporate price tiers? Who may give discounts, and up to how much? | Price lists and discount limits | Same price; dealer tiers exist |
| Q-15 | Is every COD order confirmed by phone before dispatch? Which couriers do you use, do you have API credentials, and how are COD remittances reconciled today? | Fulfillment flow and integration plan | Confirmation calls; 1–3 couriers; manual reconciliation |
| Q-16 | How many pre-orders per month, what deposit is required, and how are customers kept informed? | Pre-order design | Deposit required; manual updates |
| Q-17 | What do the website product badges TD, TG, THO, TSO, TDH, MM, EE, HD and MO mean? | They may be manually maintained stock-location or campaign codes the ERP should generate | Campaign/merchandising tags |
| Q-18 | How many dealers are there, what credit terms and limits apply, how do dealer orders arrive, and do dealers send warranty claims to you? | Dealer module and dealer RMA | Dealers buy on credit and send claims |
| Q-19 | Are sales staff paid commissions or incentives? On what basis? | Sales targets and incentive features | Not in MVP |
| Q-20 | How many PC builds and custom keyboard builds per month? Is assembly charged? Are component serials recorded? | Assembly orders and warranty | Low volume; Ph3 |

### D. Inventory and procurement

| ID | Question | Why it matters | Working assumption |
|---|---|---|---|
| Q-21 ★ | How is inventory tracked today (software or spreadsheets)? How many active SKUs, including variants? Do all products have a barcode? | Migration effort and labelling | Spreadsheets; several thousand SKUs; partial barcodes |
| Q-22 ★ | Which product categories need serial numbers, and should serials be captured at goods receipt or at sale? | Warranty accuracy vs workload (D-08) | High-value at receipt, others at sale |
| Q-23 | Which stock locations should count as "available online", and should a safety buffer be held back? | Website availability rule | Warehouse + Multiplan; small buffer |
| Q-24 | What share is imported vs bought locally? LC or TT? Which C&F agents? Typical lead times? Is landed cost calculated per product today? | Import module scope | Mostly TT imports from China |
| Q-25 | Which inventory valuation method do your accountants use? | Costing engine (D-05) | Weighted average |
| Q-26 | How often are stock counts done, and who approves variances and write-offs? | Count workflow and approvals | Monthly cycle counts; manager approval |
| Q-27 | How are display/demo units and review samples (influencers, YouTube) tracked? Are they later sold as open-box? | Stock loans and open-box condition | Not tracked systematically |
| Q-28 | Who approves purchase requisitions and purchase orders, and at what amounts? | Approval policies | See §9.2 placeholders |

### E. Warranty and RMA

| ID | Question | Why it matters | Working assumption |
|---|---|---|---|
| Q-29 ★ | How do warranty claims arrive (RMA center walk-in, branch drop-off, courier, dealers)? How many per month? How are they tracked now, and what turnaround do you promise? | RMA design and phase priority | Several channels; spreadsheet tracking |
| Q-30 | Is warranty validated by serial number, invoice, warranty sticker — or a combination? Do terms differ by brand or product? | Warranty policies and intake checklist | Invoice + serial + sticker; varies by brand |
| Q-31 | For dead-on-arrival units, do you replace immediately from stock? What happens if that model is out of stock? | Replacement rules | Immediate replacement within DOA window |
| Q-32 | How are Ajazz claims settled with the brand (batched shipments, replacement units, credit)? Which local distributors handle claims for other brands? | Supplier claim flow | Batched claims; replacement units |
| Q-33 | Do you offer paid repairs, and do you keep spare parts? | Paid repair and spares stock | Yes, limited spares |
| Q-34 | How should customers be updated on RMA status (SMS, WhatsApp, phone, online lookup)? | Notification channels | SMS |

### F. Finance and compliance

| ID | Question | Why it matters | Working assumption |
|---|---|---|---|
| Q-35 ★ | Which accounting system is used today (Tally, other software, Excel)? Should the ERP replace it or feed it? Who is the external auditor? | Finance scope and migration (D-06) | ERP replaces it from FY 2027-28 |
| Q-36 ★ | VAT: central registration or per branch? Which Mushak forms are prepared today, and by whom? Does issuing Mushak 6.3 from an in-house ERP require NBR software enlistment or approval? | Compliance gate for go-live (R-07) | Central registration; consultant prepares returns |
| Q-37 | Should revenue for online/COD orders be recognized at dispatch (invoice) or on delivery? | Posting rules (D-09) | At dispatch, reversed on return |
| Q-38 | How is branch cash handled (daily bank deposit or handover to corporate)? How many bank accounts, MFS merchant wallets and petty-cash floats exist? | Payment accounts and cash procedures | Daily deposit; a few accounts and wallets |
| Q-39 ★ | What amount limits apply to expenses, purchases, supplier payments, refunds, discounts and stock write-offs — and who signs bank payments? | Approval policies (§9.2) | Placeholders in §9.2 |
| Q-40 | Are annual department budgets prepared today? Who approves them? How is the marketing budget planned? | Budget module design | Informal budgets |
| Q-41 | Is the fiscal year July–June? What monthly MIS do directors, banks or investors expect? | Reporting calendar and formats | July–June; monthly MIS to Directors |
| Q-42 | Which roles may see cost prices and margins? Which managers may see company-level financials? | Field masking and access (A-14) | Finance, Procurement, Directors only |

### G. HR and payroll

| ID | Question | Why it matters | Working assumption |
|---|---|---|---|
| Q-43 | How is attendance recorded today (biometric device — which brand/model — or manual)? | Attendance integration | Biometric device at the corporate office |
| Q-44 | What is the leave policy (types, quotas, carry-forward), festival bonus practice and salary structure? Is salary paid by bank or MFS? Is payroll run in-house? | HR and payroll configuration | Labour Act defaults; bank transfer |
| Q-45 | Who may view individual salaries? Should payroll be in the ERP at all, or stay separate? | Payroll scope and access | Payroll officer only; Phase 5 |
| Q-46 | How are performance reviews done today (frequency, KPIs)? | Review module design | Yearly, informal |

### H. Website and marketing

| ID | Question | Why it matters | Working assumption |
|---|---|---|---|
| Q-47 | Who maintains the WooCommerce site (in-house or agency)? Is there a staging site? May we add a small connector plugin if needed (e.g., custom order statuses)? | Integration testing and options | In-house; staging can be created |
| Q-48 | What should the ERP control on the website — stock and price only, or also titles, categories and publish status? | Data ownership (D-04) | Stock and price; publish via approval |
| Q-49 | Which ad platforms and agencies do you use, roughly how much is spent per month, how many influencer collaborations run, and how is ROI measured today? | Marketing module scope | Meta-heavy; ROI measured informally |
| Q-50 | Is "TD Studio" (YouTube) an internal production team needing production and review-unit tracking? | Content calendar and stock loans | Yes, small internal team |

### I. Data, security and IT

| ID | Question | Why it matters | Working assumption |
|---|---|---|---|
| Q-51 | Do you prefer hosting in a Bangladeshi data center or an international cloud? Has legal advice been taken on the PDPO? | Hosting decision (D-03) | International cloud pending legal review |
| Q-52 | How reliable are internet and power at each branch? Is there backup connectivity? | Resilience design (D-10) | Occasional outages; no backup line |
| Q-53 | Which devices exist at branches and the warehouse (PCs, receipt and label printers, scanners)? | Hardware compatibility and budget | Windows PCs; some printers and scanners |
| Q-54 | Does the company use Google Workspace or Microsoft 365 for email? | Single sign-on (D-14) | Unknown |
| Q-55 | How much history should be migrated (products, customers, orders, open warranty cases, balances)? | Migration scope (§15.7) | Masters + open items + summarized history |

---

## 27. Next steps

1. **Review this document** with the Managing Director and department heads; answer the ★ questions first — a two-hour session per question group works well.
2. **Name the people:** executive sponsor, product owner, catalog/product-data owner, and one champion per department.
3. **Give technical access:** a staging copy of the website, WooCommerce API keys for staging, and the current invoice formats.
4. **Share samples:** current invoices and Mushak forms, product master export, stock sheets, warranty logs, approval practices, courier payout files, bank/MFS statements.
5. **Run department workshops** (90 minutes each) to confirm processes and approval limits.
6. **Revise to v0.2** (requirements baseline), then finalize the database design and wireframes, and sign off v1.0 before Phase 1 starts.

---

## Appendix A. Glossary

| Term | Meaning |
|---|---|
| AIT | Advance Income Tax — income tax collected at import or at source, adjustable against final tax |
| AT | Advance Tax — VAT-related tax collected at import stage |
| BIN | Business Identification Number — VAT registration number |
| BRD / FRS / NFR | Business requirements / functional requirements / non-functional requirements |
| C&F agent | Clearing and forwarding agent who clears imports through customs |
| CD / RD / SD | Customs duty / regulatory duty / supplementary duty |
| COD | Cash on delivery — courier collects payment from the customer |
| COGS | Cost of goods sold |
| DOA | Dead on arrival — defective at delivery |
| EFD / SDC | Electronic fiscal device / sales data controller (NBR's retail VAT devices) |
| GRN | Goods received note — record of goods received into stock |
| GRNI | Goods received not invoiced — accrual between receipt and supplier invoice |
| IVAS | NBR's online VAT system used for VAT returns |
| Landed cost | Purchase price plus freight, duties, taxes and charges needed to bring goods into stock |
| LC / TT | Letter of credit / telegraphic transfer — import payment methods |
| Lakh / crore | 1,00,000 / 1,00,00,000 |
| MFS | Mobile financial services (bKash, Nagad, Rocket, Upay) |
| Mushak | NBR's prescribed VAT forms (e.g., Mushak 6.3 = tax invoice) |
| NBR | National Board of Revenue |
| PDPO | Personal Data Protection Ordinance 2025 |
| RMA | Return merchandise authorization — warranty and repair case |
| RTO | Return to origin — parcel returned by the courier after failed delivery |
| SKU | Stock keeping unit — one sellable variant |
| SoD | Segregation of duties |
| TDS / VDS | Tax deducted at source / VAT deducted at source |
| TIN | Taxpayer Identification Number |

---

## Appendix B. Research evidence and sources

**Observed directly (14 Nov 2026)** — the homepage, the public REST index and `robots.txt` of [techdiversitybd.com](https://techdiversitybd.com/), fetched once; nothing further was fetched once `robots.txt` showed that AI crawlers are blocked:

- HTTP headers: Cloudflare, LiteSpeed Cache; `wp-json` link header (WordPress REST API).
- Homepage meta: WordPress 7.0.3; Elementor 4.4.0.
- Theme and plugins referenced: custom `tech-diversity` theme (WoodMart-based), Elementor and Qi Addons, Rank Math Pro, Safe SVG, GTM Server Side, Deposits for WooCommerce; EMI calculator styles; backorders styled as "Pre-order".
- REST namespaces: `wc/v1–v3`, `wc/store/v1`, `wc-analytics`, `wc/pos/v1/catalog`, `wordfence/v1`, `activity-log/v1`, `ctxfeed/v8`, `jetpack/v4`, `rankmath/v1`, `elementor/v1`, `code-snippets/v1`, `mcp`, among others.
- Footer: branches (Multiplan Center, Uttara), Corporate Office (Wholesale / Online Order), RMA service center, a Turag address; policy links; YouTube, WhatsApp, Facebook and Instagram links; SSLCommerz logo.
- Menus: category tree with brand sub-categories; campaign pages ("Matha Gorom 11.11 offer", "Mouse Madness"); Keyboard Builder.

**Search results used (not crawled):**

- Ajazz distributor statement on Tech Diversity's product page: [techdiversitybd.com/?p=20902](https://techdiversitybd.com/?p=20902)
- Policy copies: [refund and returns](https://techdiversity.pages.dev/refund-and-returns-policy), [after-sales policy](https://techdiversity.pages.dev/after-sales-policy), [refund and returns (second copy)](https://techdiversity-cvd.pages.dev/refund-and-returns-policy), [FAQ](https://techdiversity-cvd.pages.dev/faq)
- Bangladesh VAT and e-invoicing: [VATupdate — Bangladesh e-invoicing country booklet (Aug 2026)](https://www.vatupdate.com/2026/08/28/bangladesh-e-invoicing-e-reporting-country-booklet/), [KPMG — Bangladesh Tax 2026](https://assets.kpmg.com/content/dam/kpmg/bd/pdf/Tax/Bangladesh_Tax_2026.pdf), [lookuptax — Bangladesh VAT guidelines](https://lookuptax.com/docs/country/bangladesh)
- EFD/SDC programme: [The Financial Express — VAT through EFD and SDC](https://thefinancialexpress.com.bd/trade/vat-through-efd-and-sdc-nbr-to-offer-commission-for-genex), [BSS — EFD/SDC mandatory at highway hotels and restaurants](https://b.bssnews.net/business/251078)
- Personal Data Protection Ordinance 2025: [Dhaka Tribune — government approves PDPO](https://www.dhakatribune.com/amp/bangladesh/393590/bangladesh-government-approves-personal-data), [Mahbub & Company — key highlights for businesses](https://mahbub-law.com/key-highlights-of-the-personal-data-protection-ordinance-2025-for-businesses), [Jural Acuity — PDPO](https://juralacuity.com/personal-data-protection-ordinance/), [BSS — no provision mandates data localization](https://b.bssnews.net/news/324658), [CCIA — views on the PDPO (Apr 2026)](https://ccianet.org/wp-content/uploads/2026/04/CCIA-Views-on-Bangladeshs-Personal-Data-Protection-Ordinance.pdf)
- Courier integration references (third-party, not official documentation): [SteadFast API plugin](https://wordpress.org/plugins/steadfast-api/), [BC CourierHub BD plugin](https://wordpress.org/plugins/bc-courierhub-bd/), [centrex/laravel-courier](https://packagist.org/packages/centrex/laravel-courier), [shipkit-bd/laravel-courier-bd](https://packagist.org/packages/shipkit-bd/laravel-courier-bd)

Regulatory points above come from secondary sources and must be confirmed by the company's VAT consultant, auditor and legal adviser before they become requirements.
