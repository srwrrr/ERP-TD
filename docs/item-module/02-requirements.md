# Item module: scope and requirements

Source: observations in [01-observed-sors.md](01-observed-sors.md). "Baseline" requirements reproduce Sors
behaviour (including its weaknesses) so the before/after comparison is fair. "Improvement" requirements are the
contribution, mostly the CQARS rules engine and review workflow brought into the ERP.

## 1. Scope

| Sors screen | In ERP-TD today | Decision |
|---|---|---|
| Category (tree) | Yes, basic (name, parent, active) | Keep; add position, description |
| Brand | Yes, basic | Keep; add description |
| Items | Yes: core fields, flags, variants, POS/eCommerce channels | Extend with the eCommerce fields below |
| Units | Free-text `unit` column | Replace with a Units table (code, plural, multiplier) |
| Attribute Sets | No | Build (needed for variants and specs) |
| Specification Templates | No | Build (central to quality rules) |
| Item History | No | Build (field-level change log) |
| Q&A / Shipping templates | No | Out of scope: plain text blocks, nothing new to show |
| Promotions, Packages | No | Out of scope (pricing, belongs with Sales) |
| Barcode templates / generator | No | Out of scope (printing) |
| Price Watch | No | Out of scope (external scraping) |
| AI Item Builder | No | Not rebuilt; its house-style settings become **quality rules** (FR-Q2) |

## 2. Baseline functional requirements (reproduce Sors)

- **FR-B1** Manage categories as a tree (parent/child), with status and position.
- **FR-B2** Manage brands and units.
- **FR-B3** Manage attribute sets (code, required flag, values) and specification templates (ordered rows).
  Generate item variants from attribute sets (pick sets, tick values, one variant per combination, one default),
  as Sors does; the server rejects unknown values, missing required sets and duplicate combinations.
- **FR-B4** Create/edit items: name, SKU (generator, `TD-BRAND-MODEL-...`), barcode, brand, type, status,
  behaviour flags, categories, unit, warranty days, tags, low-stock threshold, weight, dimensions, selling price,
  regular price, VAT %, channels (POS, eCommerce).
- **FR-B5** eCommerce data: slug, images, short and long description, key features, specifications (from a
  template), SEO meta title and description.
- **FR-B6** Save as draft; show a completeness percentage while editing.
- **FR-B7** Item list with search, filters (type, category, brand, status) and summary cards (total, active,
  low stock, out of stock).
- **FR-B8** Item history: who changed which field, from what to what, when.
- **FR-B9** Import / export items as CSV.

Baseline keeps Sors' gaps on purpose: an item can be published with price 0, no images or no specs; there is no
review step; completeness is not stored.

## 3. Improvement requirements (the contribution)

From CQARS (rules, scoring, issues, review workflow), adapted to ERP items:

- **FR-Q1 Quality rules.** Admin-editable rules per field: required, minimum/maximum length, allowed values, valid
  URL, numeric range, cross-field (selling ≤ regular price, price > 0), image count, image alt text, specification
  rows filled from the category's template. Each rule has a severity (error / warning) and an optional scope
  (category, type, channel).
- **FR-Q2 House style.** The AI Item Builder settings in Sors (name 50–60 characters, short/long description
  word counts, number of key features) become ordinary quality rules per category.
- **FR-Q3 Quality score.** Every item gets a stored 0–100 score from the rules that apply to it; recomputed on
  save and by a scheduled full run.
- **FR-Q4 Issues.** Each failed rule opens an issue (item, rule, severity, message). Issues can be assigned,
  resolved, dismissed with a reason and reopened; fixing the item and re-checking closes it. Full history kept.
- **FR-Q5 Duplicate detection.** Flag likely duplicate items (similar names / same brand+model), for a person
  to confirm, never merged automatically.
- **FR-Q6 Review workflow.** Item content moves through Draft → In review → Needs changes / Approved; only
  Approved items with no error-level issues can be published to eCommerce (publish gate).
- **FR-Q7 Separation of duties.** The person who edits an item cannot approve its publication (reuses the I-3
  approval engine: no self-approval). Price changes above a set percentage also need approval.
- **FR-Q8 Reasons on sensitive changes.** Price and status changes require a short reason, stored in history.
- **FR-Q9 Quality dashboard and reports.** Score distribution, open issues by rule/severity, items blocked from
  publishing, issues resolved per week; CSV export matching the screens.
- **FR-Q10 Consistent counts.** Summary cards (out of stock, active brands) come from one shared query used by
  every screen (fixes IC-1, IC-2).

## 4. Non-functional requirements

- **NFR-1 Security.** Every screen and action behind a permission; data scopes (I-1) apply; all decisions audited.
- **NFR-2 Integrity.** Rule results and issue history are append-only; a decided review cannot be changed.
- **NFR-3 Performance.** A full quality run over 5,000 items finishes in under 60 seconds; item save with
  re-check under 500 ms.
- **NFR-4 Usability.** Each issue states what is wrong and how to fix it in plain words; works at phone width.
- **NFR-5 Testability.** Every rule type and workflow transition covered by automated tests; an evaluation set
  with known defects gives precision and recall.
- **NFR-6 Data.** Synthetic data only; no Sors data copied.

## 5. Weakness → requirement trace

| Weakness | Fixed by |
|---|---|
| IQ-1, IQ-10 missing specs | FR-Q1 (spec rows rule), FR-B3 |
| IQ-2, IP-4 price 0 published | FR-Q1 (price > 0), FR-Q6 gate |
| IQ-3 selling > regular | FR-Q1 cross-field rule |
| IQ-4 no images / weight | FR-Q1 |
| IQ-5 duplicates | FR-Q5 |
| IQ-9 house style unchecked | FR-Q2 |
| IP-1 no review | FR-Q6, FR-Q7 |
| IP-2 completeness not stored | FR-Q3 |
| IP-3 price changes ungated | FR-Q7, FR-Q8 |
| IC-1, IC-2 inconsistent counts | FR-Q10 |
| IQ-6, IQ-7, IQ-8, IQ-11, IC-3, IC-4 | Reported as findings only |
