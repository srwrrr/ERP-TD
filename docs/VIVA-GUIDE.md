# Viva guide: Item Quality in the Tech Diversity ERP

This is a study guide, not a script. Each answer is a list of points. **Practise saying them in your own words.**
Examiners can tell when someone is reciting, and they will probe whatever sounds memorised.

How to use it:
1. Learn §1 (the pitch) and §2 (the five-step story) first. Almost every question fits into one of the five steps.
2. Learn the numbers in §3. Read them aloud until you can say them without looking.
3. For each part in §4, open the linked code and find the line yourself. Examiners like to ask "show me where".
4. Practise the demo in §5 twice, with Docker already running.
5. Rehearse §6 (hard questions) out loud, ideally with a friend asking them in a random order.
6. Before the viva, fix everything in §7. Some of it contradicts the report, and an examiner who spots it will ask.

---

## 1. The 60-second pitch

Hit these points in this order:

- **Company:** Tech Diversity Ltd. sells computer peripherals through outlets and an online shop. It runs on Sors ERP, which the company develops in-house. I was assigned the Item module, and **I built the Item module that is live in Sors today**.
- **Problem:** the Item module is the master data for everything: POS, warehouse, purchasing and the website. It accepts any data and checks none of it, and one person can both edit and publish. I observed ৳0 items live on the website, sale price above regular price, missing images and specs, duplicates, and counts that disagree (1,388 vs 121 out of stock).
- **What I did:** I built a prototype of the Item module whose **baseline** behaves like the live Sors module, *including its weaknesses* (my own code, written from scratch). Then I added **Item Quality**, a port of CQARS (my October project): rules, a stored score, an issue lifecycle, duplicate detection, a review workflow with a second approver, a publish gate, price-change control and one shared source for counts.
- **Result:** on 941 synthetic items with 437 planted defects, it caught every planted defect with no false alarms. It kept all 141 error items off the website, where the baseline published all 141, and it blocked no clean item.
- **Honest limit:** I wrote both the rules and the test data, so this shows the rules are *implemented correctly*, not how well they'd do on real data. It also missed all 78 "blind spot" problems, which no rule covers. The next step is a real-data audit.

---

## 2. The backbone: five steps

Every question maps to one of these. If you get lost in the viva, say "that was step N" and walk forward from there.

| # | Step | What came out of it | Where |
|---|---|---|---|
| 1 | **Observe** Sors read-only | 20 weaknesses with IDs (IQ, IC, IP, IA) | [01-observed-sors.md](item-module/01-observed-sors.md), report §5.1 |
| 2 | **Specify** | FR-B1–B8 (copy Sors), FR-Q1–Q10 (improve), NFR-1–6, and a weakness → requirement trace | [02-requirements.md](item-module/02-requirements.md), report §5.2 |
| 3 | **Rebuild the baseline** | Item module that behaves like Sors; tests *pin* the weaknesses | [ItemController.php](../app/Http/Controllers/Modules/Item/ItemController.php), `tests/Feature/Baseline/` |
| 4 | **Improve** (port CQARS) | `app/Quality/` namespace, 7 sub-features | [03-item-quality-design.md](item-module/03-item-quality-design.md), report §5.5–5.6 |
| 5 | **Evaluate** | Planted defects, decoys and blind spots, run in both modes | [04-evaluation.md](item-module/04-evaluation.md), report ch. 6 |

**The one idea that ties it together:** *build a fair "before" on purpose, so the "after" is a measurement and not a claim.*

### Timeline (say it the same way every time)

| Month | What happened |
|---|---|
| September | Orientation: the company, its products, how staff use the ERP, my role |
| October | Built CQARS (Content Quality Assurance and Review System) |
| November | ERP rebuild (from 14 Nov), Item module review and baseline (20 Nov), Item Quality port (23 Nov), evaluation (24 Nov) |
| December | Report writing and checking |

---

## 3. Numbers to know cold

| What | Number |
|---|---|
| Sors items / brands / categories | 2,194 items, 121 brands, 3 parents + 124 subcategories, 6 spec templates |
| Weaknesses found | **20**: IQ-1…11, IC-1…4, IP-1…4, IA-1 |
| Requirements | FR-B1–B8 (baseline), FR-Q1–Q10 (Item Quality), NFR-1–6 |
| Rule types | **10**: required, length, word_count, numeric_range, not_above_field, min_count, allowed_values, valid_url, img_alt, specs_filled |
| Default rules | **18** = 17 scored rules + 1 built-in "Possible duplicate" (not scored) |
| Tests | **197 tests, 1,257 assertions**, all passing |
| Evaluation | 3 seeds (2026, 7, 42) → **941 items**, **437** planted defects, **17** defect types, **464** expected flags |
| Detection | 464/464 caught, 0 false positives, precision = recall = F1 = 1.0 |
| Decoys | **0 of 155** falsely flagged |
| Blind spots | **0 of 78** caught (expected: no rule exists) |
| Website, baseline vs IQ | Error items live: **141 vs 0**. Clean items live: 486 vs 486 |
| Speed | ~6 ms per item check; duplicate scan 22–40 ms for ~310 items |
| Scale (NFR-3) | 1,569 items: 11.4 s measured. 5,000 items: ~40 s **estimated** (target < 60 s) |
| Price approval limit | selling-price change > **20%** needs a second person |
| Nightly check | `quality:check` at **02:00** |

**Why 464 flags from 437 defects?** A ৳0 price breaks two rules ("price above zero" *and* "not sold below purchase price"), and a duplicate flags both items in the pair.

---

## 4. Each part: what, why, where

For each part, be ready to answer: **What does it do? Why this way? Where is the code? What's its weakness?**

### 4.1 Stack and architecture

- **What:** Laravel 12 (PHP 8.4) + Inertia 2 + Vue 3/TypeScript + Tailwind/shadcn-vue + PostgreSQL 17, in Docker Compose.
- **Layers:** Vue pages → thin controllers (permission check, validation) → domain services in `App\Quality` → PostgreSQL. Report figure 5.1.
- **Why Inertia:** Vue pages without a separate public API, so there's no extra API surface to secure. It's also the same stack as Sors.
- **Why PostgreSQL:** partial unique indexes (one live issue per item and rule), `FILTER` aggregates for counts, JSONB for rule parameters.
- **Why a pure Validator:** it has no database access, so it can be unit-tested quickly. This is Fowler's domain-layer separation.

### 4.2 Rules, the snapshot and the score (FR-Q1, Q2, Q3)

- **A rule** = field + type + params + severity (error/warning) + category + optional scope (for example "only items meant for the website").
- **ItemSnapshot** flattens an item and its brand, categories, images and specs into plain data. [ItemSnapshot.php](../app/Quality/ItemSnapshot.php)
- **Validator::check** is one `match` on rule type. [Validator.php:17](../app/Quality/Validator.php#L17), scope check in `applies()` at [line 43](../app/Quality/Validator.php#L43)
- **Score** = passed ÷ (passed + failed) × 100, or `null` when no rule applies. This is the same formula as CQARS. [Scorer.php](../app/Quality/Scorer.php)
- **Stored** in `items.quality_score`, updated on every save and nightly. This fixes IP-2 (Sors showed completeness while typing but never stored it).
- **House style (IQ-9) becomes ordinary rules.** Only "name 50–60 characters" was read from Sors. The word counts and the 3+ key features are *my defaults*, editable on screen. Say this if asked.
- **The 18 defaults:** [QualityRuleSeeder.php](../database/seeders/QualityRuleSeeder.php)
- **Deliberate change from CQARS:** empty values fail *only* `required`. Length, range and similar rules pass on empty. In CQARS one empty description raised two issues, which inflated the counts.
- **Main loop:** [QualityChecker.php:25](../app/Quality/QualityChecker.php#L25). Know what it does in order: load snapshot → for each rule in scope, pass or fail → open, close or reopen issues → close issues for rules that no longer apply → store score → `enforce()` the publish gate.

### 4.3 Issue lifecycle (FR-Q4)

- States: `open → in_progress → resolved → closed`, plus `dismissed` (needs a reason) ↔ `reopen`. Report figure 5.3.
- **The checker moves issues too:** a pass closes a live issue; a fail on a resolved issue sends it back to in progress; a dismissed issue is never raised again until reopened.
- **Append-only history** in `quality_issue_events` (who, from, to, comment). This is NFR-2.
- **One live issue per (item, rule)** is enforced in the database by a partial unique index. Closed issues stay as history.
- Code: [IssueService.php](../app/Quality/IssueService.php)
- **Rules with history can't be deleted, only switched off**, so the issue history stays intact.

### 4.4 Duplicate detection (FR-Q5, IQ-5)

- Two items match if **any** of these holds:
  1. same normalised name (lower case, punctuation and spaces removed), any brand;
  2. same brand, same words in a different order;
  3. same brand, Levenshtein ≤ 2, name ≥ 12 characters, **and identical digits** (model numbers).
- **The digit guard is my addition.** It stops "Keycap Set E148" and "E149" being called duplicates.
- **It never merges.** It's a warning for a human to confirm. It's not counted in the score, because it says nothing about the item's own content.
- Code: [DuplicateFinder.php:79](../app/Quality/DuplicateFinder.php#L79) (`findMatches`), [line 116](../app/Quality/DuplicateFinder.php#L116) (`nearlySame`)
- **Weaknesses (say them before you're asked):** O(n²) within each brand, so a big catalogue would need `pg_trgm`. Levenshtein counts bytes, which breaks Bangla names. Cross-brand typos are missed, which is one of the blind spots.

### 4.5 Review workflow and publish gate (FR-Q6, Q7; fixes IP-1, IP-4)

- **The key design decision:** Sors used **one flag** for "meant for the website" *and* "live". I split it:
  - `available_in_ecommerce` = *meant* for the website (Sors meaning, kept);
  - `published_at` = *actually* live (new).

  This is how a ৳0 item went live in Sors the moment it was saved.
- States: `draft → in_review → approved`, with `needs_changes` in between (needs a note). Editing website content sends the item back to draft.
- **Submit** is refused while the item has error-level issues, so reviewers never waste time on items that would fail.
- **Approve** has two separation-of-duties checks:
  1. the approval engine refuses self-approval: [ApprovalService.php:49](../app/Services/ApprovalService.php#L49);
  2. **anyone who edited website content since the last approval** can't approve. This is read from item history: [ReviewWorkflow.php:147](../app/Quality/ReviewWorkflow.php#L147) and [line 170](../app/Quality/ReviewWorkflow.php#L170).
- **The gate:** an item is live only while it's approved, marked online, *and* has no error issues: [ReviewWorkflow.php:136](../app/Quality/ReviewWorkflow.php#L136). After every check, `enforce()` takes a live item offline if it now fails: [line 121](../app/Quality/ReviewWorkflow.php#L121).
- **Website moderators** (the company's request) publish their own items in one click, with no second approver: `ReviewWorkflow::publishDirectly`.
  - It's a separate permission, `item.items.publish-direct`. It's **never implied**: the admin's full access and the manager role don't include it (`User::canPublishDirectly` checks the role's own grants).
  - **The error gate still applies**, so a moderator can't publish a ৳0 item or one with no image.
  - The decision is stored as an approval by the moderator (requested_by = decided_by), so the history shows who published it.
  - Demo account: `moderator@demo.test`.
- **Warnings never block.** That's a design choice: house style guides editors but shouldn't stop sales.
- **Baseline switch:** `QUALITY_PUBLISH_GATE=false` → Sors behaviour (ticking "online" publishes). [config/quality.php](../config/quality.php). This is how the evaluation runs both modes on the same code.

### 4.6 Price and status changes (FR-Q7, Q8; fixes IP-3)

- Changing any price or the status needs a **reason**, stored in `item_changes.reason` next to old → new.
- A **selling-price** change of **> 20%** is *parked* in `item_price_changes` with an approval request. A second person approves it; the rest of the save still applies.
- On approval the price is applied and **the checks run again**, so an approved price that breaks a rule is still flagged.
- A first price set from ৳0 never needs approval, because there's nothing to compare against.
- Code: [PriceChangeGate.php](../app/Quality/PriceChangeGate.php), `needsApproval` at [line 47](../app/Quality/PriceChangeGate.php#L47). Field lists: `Item::TRACKED` and `Item::SENSITIVE` in [Item.php:26](../app/Models/Item.php#L26) and [line 41](../app/Models/Item.php#L41).
- **Weakness:** several small steps under 20% dodge it. Each step still needs a reason and shows in history. Future work: a cumulative limit over 7 days.

### 4.7 History (FR-B8)

- Every tracked field change is logged automatically through a model event (`booted()`): [Item.php:59](../app/Models/Item.php#L59). It records who, field, old, new, when, and the reason for sensitive fields.
- The same history powers the "who edited since the last approval" check. One mechanism, two uses.

### 4.8 Dashboard and consistent counts (FR-Q9, Q10; fixes IC-1, IC-2)

- **One counting service** with written definitions: [CatalogCounts.php](../app/Support/CatalogCounts.php). It's used by Dashboard, Items, Stock Summary and Brands.
  - Out of stock = stock-tracked **item** with total on hand ≤ 0 (summed over the warehouses the viewer can see).
  - Low = 0 < on hand ≤ reorder level. Out + low + in = all stock-tracked items.
- **Likely cause of Sors IC-1 (1,388 vs 121):** one screen counted *warehouse lines* with zero stock, another counted *items*. An item can be empty in one warehouse and stocked in another.
- **Bug I found in my own baseline:** the dashboard "low stock" card counted the 6-row preview list, so it could never exceed 6. It's the same class of bug as IC-1. Tell this story; it shows honesty.
- CSV exports read the same `QualityReport` methods as the screen, so screen = file. [QualityReport.php](../app/Quality/QualityReport.php)

### 4.9 Evaluation (step 5)

- Command: `php artisan quality:evaluate --seed=N`. Generator: [SyntheticCatalog.php](../app/Evaluation/SyntheticCatalog.php). Runner: [EvaluateItemQuality.php](../app/Console/Commands/EvaluateItemQuality.php)
- Per run: ~300 items. **40%** get planted defects (30% of those get two, on *different* fields). **15%** decoys, **8%** blind spots, the rest clean.
- **Ground truth** at the level of (item, rule) → precision, recall and F1.
- **Decoys** (valid but suspicious-looking): model-number siblings, price = regular, offline with no content, HTML descriptions, a name of exactly 50 characters.
- **Blind spots** (real problems with no rule): filler text, wrong category, file-name alt text, cross-brand typo duplicate.
- **Reproducible:** fixed seed, and it runs inside a DB transaction that is **rolled back**. `EvaluationTest` proves it leaves the DB unchanged.
- **The evaluation tested itself:** the first run showed 1 "miss" (EVAL-214). It was a generator bug: two defects on the same field, where the second overwrote the first. Fixed with `FIELD_GROUP`: [SyntheticCatalog.php:57](../app/Evaluation/SyntheticCatalog.php#L57)

### 4.10 Testing

- 197 tests / 1,257 assertions. Feature tests go **through HTTP as a signed-in user with a real role**, so they test permissions too. They run on PostgreSQL, the same as production.
- Item-module tests: Validator (22), ItemQuality (8), DuplicateFinder (6), ReviewWorkflow (10), PriceChange (6), DashboardAndCounts (4), Evaluation (1), baseline item tests (22), VariantCombinations (7, unit), ItemVariantBuilder (5).
- **Three tests to mention:**
  1. A baseline test asserts the baseline *accepts* a ৳0 published item. This proves the comparison is fair.
  2. In Sors mode, a 99.99% price cut goes through silently.
  3. The counts test uses a catalogue designed to trip the counts up, and asserts that four screens agree.
- Run: `docker compose exec -T app php artisan test`

---

### 4.12 Variants from attribute sets (FR-B3, added 5 Dec)

**What:** on the item form, *Build from attribute sets*: tick sets (Color, Switch Type…), tick values, press
**Generate variants**. You get one row per combination (2 colours × 2 switches = 4 rows), each with a name, a suggested
SKU (`RK61-BLACK-RED-LINEAR`) and a **Default** radio. Delete the rows you don't sell. This copies how Sors does it.

**Where (one file per job):**

| Job | File |
|---|---|
| Database: `combination` (JSON) and `is_default` on `item_variants` | `database/migrations/2026_12_05_000001_add_combination_to_item_variants.php` |
| Browser: combinations, suggested SKU, keep existing rows | `resources/js/composables/useVariantBuilder.ts` |
| Form panel | `resources/js/pages/item/items/Form.vue` (Variants section) |
| Server rules | `app/Services/VariantCombinations.php` |
| Wiring (sends sets to the form, calls the rules, saves one default) | `ItemController` (`attributeSets()`, `validated()`, `syncVariants()`) |
| Tests | `tests/Unit/VariantCombinationsTest.php`, `tests/Feature/Baseline/ItemVariantBuilderTest.php` |

**Why check on the server if the browser generates the rows?** The browser can be bypassed. The server checks five
things: the set and value exist; a set is used once per variant; every **required** set (Color) is present; no two
variants have the same combination (order doesn't matter); at most one default. If none is ticked, the first becomes
the default.

**Why is Generate safe to press twice?** Rows are matched by combination, so an existing row keeps its id, SKU, price
and barcode; only new combinations are added. Rows typed by hand (no combination) are kept.

**Limit:** Generate refuses more than 100 combinations, which is almost always a mistake.

**Not copied from Sors (yet):** per-variant price adjustment (we use an optional variant price, blank = item price),
and per-variant images. (Stock is already per variant: `stocks.item_variant_id`.)

**Seen in Sors on 5 Dec (IQ-12, not yet counted in the report's 20 weaknesses):** the Color set has 539 values,
including "Box Brown" and "Box Red", which are not colours.

## 5. Live demo script (5–7 minutes)

Prepare beforehand: Docker Desktop running, `docker compose up -d`, the DB seeded, logged in as `admin@demo.test`, plus `manager@demo.test` (manager role, which can approve) in a private window. The demo password is in the seeder or README.

1. **Item list:** point to the quality score and open-issue columns.
2. **Open an item with errors → Quality tab:** each issue says in plain words what's wrong.
3. **Try "Submit for review":** it's refused while errors exist (the gate).
4. **Fix the item** (for example add a price or an image) → save → the score goes up and the issue closes automatically.
5. **Submit → try to approve as the same user:** refused ("you edited this item…").
6. **Approve as the second user:** the item goes live.
7. **Change the selling price by more than 20%:** a reason is required and the change is parked for approval. Show the History tab.
8. **Quality Rules screen:** a rule is data, not code. Show the scope and severity.
9. **Quality Dashboard:** the counts and the CSV export.
10. (Optional, in a terminal) `php artisan quality:evaluate --seed=2026`: the numbers print and nothing is saved.

If something breaks, stay calm: "this is the test that covers it" → open the test file.

### 4.11 The other two apps (report §1.2)

**CQARS** ([repo](https://github.com/srwrrr/CQARS--Content-Quality-Assurance-and-Review-System)), version 1.3.0:
- A plain PHP 8 + MySQL/MariaDB app with no framework. It is a **read-only review layer beside WordPress/WooCommerce**: it never writes to the website.
- It imports WooCommerce exports → checks rules (incl. price sanity, forbidden phrases, spec consistency, SEO) → scores items → tracks issues → finds duplicates and broken links → ranks by Google Analytics page views → produces a WooCommerce fix file *for a person to upload*.
- 213 tests and CI. In the 4,200-item benchmark, a full validation took 5.1 s.
- **How it links to the ERP:** Item Quality is CQARS's design moved *inside* the ERP, so problems are stopped at the source instead of found afterwards on the website.
- **What changed in the port** (see §4.2): empty values fail only `required`; there's no "manual" result; severity is error/warning; checks run on save; the digit guard for duplicates is new.

**AJAZZ Bangladesh page** ([repo](https://github.com/srwrrr/AJAZZ-WEBSITE)):
- A single-page promotional site for the AJAZZ range (the company is the official distributor). Plain HTML, CSS and JS, with no framework or build step.
- It has a product finder with colourway previews (inline SVG recoloured in JS), distributor info (warranty, showrooms, coupon), an FAQ, a typing-speed test and a reaction-time test that suggest a product, a shareable result card, a keyboard-sound "feel the click" area, and a dark/light theme saved in `localStorage`.
- Prices and ordering link to the company shop. The page holds no customer data.
- **Why no framework:** it's one static page, so it loads fast, has nothing to build, and can be hosted anywhere.

---

## 6. Hard questions: answer points

**"Your report says you built CQARS in October, but its GitHub history starts on 3 November."**
- I built it locally in October and pushed it to GitHub in November, so the history starts on 3 November. The report's footnote says this.
- Be ready for "can you show October work?": local file dates, screenshots or messages from October help if you have them.
- The 25 November commits are the 1.3 updates (shown as a separate Gantt bar).

### About the results

**"Precision and recall of 1.0? That's suspicious."**
- Agree: it's a **correctness** result, not real-world accuracy.
- The same person wrote the rules and the generator, so the defects are exactly what the rules look for.
- What it *does* show: every rule is implemented correctly, and none fires on look-alike valid data (0 of 155 decoys).
- That's why I added blind spots: 0 of 78 caught shows exactly where rule-based checking stops.
- The fix is a manual audit of ~30 real items with the supervisor. It's the first item in future work.

**"So what is the real contribution, then?"**
- The **process change**, not the detector: error items can't reach the website (141 → 0), and one person can't edit and publish alone.
- That part doesn't depend on the synthetic data. It's a property of the workflow, and tests prove it.

**"Why didn't you use real company data?"**
- Privacy and the internship agreement. I didn't own the data and only had read-only access.
- ⚠ **Be careful here.** The demo seed now contains real brand names and 20 real keyboard and mouse listings that you pasted from the shop. Say that accurately (see §7). Don't claim "all data is invented" if the examiner sees the demo.

**"The 5,000-item run failed. Did you meet NFR-3?"**
- Measured 1,569 items in 11.4 s; 5,000 items ~40 s is an **estimate**: linear for rules, roughly quadratic for duplicates.
- The 5,000 run stopped on a uniqueness collision in the *test generator*, not the app. It's labelled as an estimate in the report.

### About design choices

**"Why build a prototype instead of changing Sors directly?"**
- Sors is live: it serves the shop counters and the website every day, so you can't experiment in it.
- A prototype runs both behaviours side by side with one switch, so the comparison is fair.
- The team can review working, tested code and take it into Sors once it's accepted.

**"You built the live Item module. So these weaknesses are yours?"**
- Yes, say it plainly. Many were built as asked at the time; others only showed up once real staff used it at scale (2,000+ items, many editors).
- A strong answer: reviewing my own module against how it is actually used is how I found what to fix. The prototype is the improved version, built so it can go back into Sors.

**"Why reproduce Sors's weaknesses on purpose?"**
- Otherwise you'd compare against a straw man. Tests pin the weaknesses so the "before" is provably Sors-like.

**"Why rules and not machine learning?"**
- No labelled data (I couldn't use company data).
- Each flag must be explainable to an editor ("name is 42 characters, house style is 50–60").
- Admins can edit rules without a developer.
- The weakness is admitted and measured: blind spots. ML or an LLM checker could be future work *once real labelled data exists*.

**"Why don't warnings block publishing?"**
- A business trade-off: house style is guidance. Blocking would slow sales.
- Errors (৳0 price, no image, no description) do block. The reviewer sees warnings and decides.

**"Editing a typo takes a live item offline. Isn't that bad?"**
- Yes, it's a known trade-off. Without content versioning, it's the only way to guarantee the website shows reviewed text.
- Future work: keep the approved version live while the new draft is reviewed.

**"Doesn't the website moderator role break separation of duties?"**
- Yes, for that role, and on purpose: the company wanted moderators to post their own work without waiting.
- It's limited: it's one explicit permission that no other role gets by default, the error gate still blocks bad items, and history records who published.
- The trade-off: speed for trusted staff, against a second pair of eyes. Large price changes still need a second person, even for moderators.

**"Can someone get around the price approval?"
- Yes, with several steps under 20%. But every step needs a reason and is in history. A cumulative limit is future work.

**"Rollout: what happens on day one?"**
- Items that Sors had live without review would come off the website. On the seed data that was 35, all of which also had errors.
- A real rollout would batch-review them first or grandfather them.

**"What is separation of duties, and where is it?"**
- Saltzer and Schroeder's *separation of privilege*: two keys are safer than one. RBAC (Sandhu) supports SoD constraints.
- It's in two places: item publishing ([ReviewWorkflow.php:147](../app/Quality/ReviewWorkflow.php#L147)) and large price changes (the shared approval engine).

**"What is a partial unique index and why use one?"**
- A unique constraint that applies only to rows matching a condition (here: issues that aren't closed).
- So: at most one *live* issue per item and rule, while many closed ones stay as history. The database enforces it even if code has a bug or two requests race.

**"How long did Item Quality take? The Gantt shows two days."**
- The design was done in October as CQARS (rules, score, lifecycle, workflow, evaluation script), and refined in the requirements.
- November was mainly porting and integrating it into Laravel with tests.
- ⚠ **If you used AI tools to write code or text, say so plainly here.** See the next question.

### About you and the process

**"Did you use AI tools?"**
- Answer honestly and specifically: what you used them for (for example code generation, drafting, diagrams), and what you did yourself (decisions, observation of Sors, CQARS, checking and testing).
- Make sure it matches the disclosure statement in the report, and your university's policy.
- The best defence is being able to explain every part of this guide yourself. That's what the viva is testing.

**"What would you do differently?"**
- Points from ch. 8: narrow the scope earlier (I started with a whole ERP); do the real-data audit sooner; version website content from the start.

**"What did you learn about the company in September?"**
- Prepare 3–4 concrete points of your own: how staff use the ERP day to day, who enters items, and what your role was. Nobody else can answer this for you, and examiners ask it often.

**"How does this help the company?"**
- ৳0 or below-cost sales are direct losses. Missing weight means manual shipping calculations. Duplicates split stock history, which leads to wrong reorders.
- Accountability: every price change has a reason, and every publication has an editor and a different approver.
- It needs no licences.

### Theory questions (from ch. 2)

- **Precision** = TP ÷ (TP + FP): of what I flagged, how much was real. **Recall** = TP ÷ (TP + FN): of what was real, how much I flagged. **F1** = their harmonic mean.
- **Levenshtein distance:** the minimum number of insertions, deletions and substitutions to turn one string into another.
- **Wang & Strong data quality:** intrinsic, contextual, representational, accessibility. My rules map to completeness, accuracy/consistency, representational consistency and uniqueness.
- **ERP master data:** other modules read it but don't own it, so its errors spread.
- ⚠ **Read at least the abstract of every reference** in `report/references.bib` (15 entries). Examiners pick one and ask "what did this paper say?"

---

## 7. Fix before the viva

These are open items in the report that an examiner could catch:

- [x] **"All data is synthetic" wording vs the real seed.** (Done 4 Dec.) `CatalogInventorySeeder` has real brand names and 20 real listings. Fix the wording in `frontmatter/attestation.tex`, `frontmatter/transmittal.tex`, ch. 1 (Scope: "All data is synthetic"), ch. 4 ("Synthetic data only… invent brands"), ch. 5 Feasibility ("No company data was copied"), ch. 7 Ethics, and the risk table in ch. 3. The *evaluation* data is still fully synthetic, so say that precisely.
- [ ] **AI-use disclosure**, matching your university's policy and what you'll say in the viva.
- [ ] **Every red `\todo`** in the PDF: company description (ch. 1), variant builder paragraph (ch. 5), September/October dates (ch. 3), cost table (ch. 3), course codes (ch. 2), own-voice lessons (ch. 8), impact headings (ch. 7).
- [x] **Retake the 6 screenshots** with the new UI. (Done 4 Dec.)
- [ ] **Verify all 15 references** against the originals.
- [ ] Design note [03-item-quality-design.md §5](item-module/03-item-quality-design.md) says "17 rules", while the report says "18". Both are right (17 scored + 1 duplicate), but be ready to explain it.
- [ ] Confirm the full registered name and the submission date in `report/config.tex`.
- [ ] Practise the demo on the current build, signing in as `admin@demo.test` and `manager@demo.test`.

---

## 8. Self-test (without looking)

You're ready when you can do all of these out loud:

- [ ] Give the 60-second pitch.
- [ ] Name the five steps and what each produced.
- [ ] Explain the two flags (`available_in_ecommerce` vs `published_at`) and why splitting them mattered.
- [ ] Draw the issue lifecycle and the review workflow on a whiteboard.
- [ ] State the score formula and why empty values fail only `required`.
- [ ] State the three duplicate rules and why the digit guard exists.
- [ ] Explain both separation-of-duties checks and open the code for each.
- [ ] Explain why 1.0 precision/recall isn't the headline, and what the blind spots show.
- [ ] Explain 141 vs 0, and why the 207 warning-only items still went live.
- [ ] Explain the 1,388 vs 121 bug and your own 6-row bug.
- [ ] Define precision, recall, F1, Levenshtein and a partial unique index.
- [ ] Say what you'd do next and why (real audit first).
- [ ] Answer "did you use AI?" honestly and consistently with the report.
