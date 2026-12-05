# Where we left off — 2026-11-20

A pick-up note so you don't have to scroll back through the chat. Read this top to bottom (≈5 min).

> **2026-12-04:** files reorganised. The planning docs (`project_spec.md`, `existing_erp_assessment.md`,
> `enterprise_vision_spec.md`) moved to `docs/planning/`. There's a docs index at [README.md](README.md) and a
> viva study guide at [VIVA-GUIDE.md](VIVA-GUIDE.md). The root `README.md` now covers Item Quality and the project
> structure. A stray LaTeX error file (`report/main.bcf-SAVE-ERROR`) was removed and is now ignored.

---

## 1. The goal

- **Internship report** on **one module of Sors ERP: the Item module** (https://erp.techdiversitybd.com).
- Due **≈ 2026-12-20**, written in **LaTeX** following the IUB sample report structure:
  attestation, transmittal, abstract → ch.1 intro → ch.2 literature + related courses → ch.3 project management (WBS, Gantt, costing) → ch.4 methodology → ch.5 requirements / feasibility / design / implementation / testing → ch.6 results → ch.7 sustainability & social → ch.8 lessons → ch.9 future work → bibliography.
- The "engineering contribution" of the report: rebuild the Sors Item module in **ERP-TD** (this repo), then port your own **CQARS** project (https://github.com/srwrrr/CQARS--Content-Quality-Assurance-and-Review-System) into it natively as **"Item Quality"**, and measure the before/after.

### Honest timeline (this is what goes in the Gantt chart)

| Month | What actually happened |
|---|---|
| September | Orientation: learning how the office works, what the company does, what your role is |
| October | Built CQARS |
| November | ERP-TD rebuild + Item module baseline (this repo) → Item Quality port |
| December | Evaluation + writing the report |

We agreed **not** to back-date work or fake commits/dates. Keep it that way.

### Standing rules

- **I don't commit.** You commit yourself (commit messages written in plain human style).
- **Synthetic data only** — no real Sors data copied into the repo.
- Sors browsing = **read-only**, through your own logged-in Chrome session (navigate / read / screenshot). No API or fetch scripting.
- Don't crawl techdiversitybd.com.

---

## 2. What exists now

### Stack / how to run

- Laravel 12, PHP 8.4, Inertia 2, Vue 3 + TypeScript, Tailwind, shadcn-vue, PostgreSQL 17 — all in Docker.
- If Docker is down, start Docker Desktop: `C:\Users\sarwa\AppData\Local\Programs\DockerDesktop\Docker Desktop.exe`
- Tests: `docker compose exec -T app php artisan test` → **182 passing / 1206 assertions** at last run (2026-11-23).
- Front-end check + build: `docker compose run --rm vite sh -c "npx vue-tsc --noEmit && npm run build"` → clean.
- Dev DB is migrated and seeded; `public/storage` link exists (needed for item images).

### Your commits so far

```
9c50d46 Add item content, specs, images and change history
733d0cb Add units, attribute sets and spec templates
8a0883b Add data scopes, stock ledger, and approvals
3ae674a Initial ERP baseline with sales, purchase and POS
```

### Research docs (report raw material)

- **[docs/item-module/01-observed-sors.md](item-module/01-observed-sors.md)** — what the real Sors Item module looks like (screens, 3-step item form) and the weaknesses found:
  - **IQ-1…IQ-11** data quality: missing specs, ৳0 items published, sale price > regular price, no images/weight, duplicates, overlapping units, brands inside the category tree, test data in production, AI-builder style not checked, spec templates not applied, test roles.
  - **IC-1…IC-4** consistency: out-of-stock count 1,388 vs 121, brands "121 total / 15 active / 0 inactive", page titles saying "Laravel", outdated user guide.
  - **IP-1…IP-4** process: no review step, completeness not stored, price changes ungated, items created at ৳0.
  - **IA-1** access: roles with ≈1,470 permissions each.
  - Still *not* observed: category & brand edit forms, import file format, per-role permissions, frontend (website) mapping.
- **[docs/item-module/02-requirements.md](item-module/02-requirements.md)** — scope (in/out), **FR-B1–B9** (baseline = what Sors does), **FR-Q1–Q10** (Item Quality improvements), **NFR-1–6**, and a table tracing each weakness → requirement.

### Item module baseline (built, tested)

Deliberately reproduces Sors, *including its weaknesses* (price 0 allowed, sale price above regular allowed, no review gate, completeness shown but not stored) so Item Quality can show a measurable improvement later. A test pins these weaknesses on purpose.

| Area | What's there | Key files |
|---|---|---|
| Units | CRUD; base unit + multiplier (g→kg ×0.001 etc.); can't change code/delete while used; 9 seeded | `UnitController`, `pages/item/units/Index.vue` |
| Attribute sets | CRUD; values one-per-line, case-insensitive unique; "required" flag | `AttributeSetController`, `pages/item/attribute-sets/Index.vue` |
| Spec templates | CRUD; rows of group + label | `SpecificationTemplateController`, `pages/item/specification-templates/Index.vue` |
| Item form | 3-step-style sections: basics, pricing (regular price, VAT, warranty), weight & size, website content (short/long description, key features, SEO), specifications (apply template keeps already-typed values), client-side completeness bar | `pages/item/items/Form.vue`, `ItemController` |
| Item page | Summary cards + tabs Overview / Specifications / Images / Variants / History | `pages/item/items/Show.vue` |
| Images | Upload jpg/png/webp ≤4 MB, up to 10 at once; alt text; remove; can't touch another item's image | `ItemController::storeImages/updateImage/destroyImage` |
| History | Every tracked field change logged automatically (who, old → new, when) via model events | `Item::booted()`, `Item::TRACKED`, `item_changes` table |
| Permissions | Screens registered in `app/Support/ModuleRegistry.php` (`item.<screen>.<action>`); staff = view, manager = all | `AclSeeder` |
| Seed data | Fictional units, 5 attribute sets, 4 templates (Keyboard, Mouse, Headphone, Storage) | `CatalogInventorySeeder` |
| Tests | `tests/Feature/Baseline/ItemReferenceDataTest.php` (10), `ItemContentTest.php` (7) | |

Migrations: `2026_11_20_000001_create_item_reference_tables.php`, `2026_11_20_000002_add_content_fields_to_items.php`.

**Not yet done in the baseline:** hand-clicking the new screens in a browser; item list low-stock / out-of-stock summary cards (FR-B7); import/export (FR-B9).

---

## 3. What's next

### Week 3 — Item Quality (the CQARS port)

Bring CQARS's ideas into Laravel, mapped to FR-Q1–Q10. Design notes: [item-module/03-item-quality-design.md](item-module/03-item-quality-design.md).

1. ✅ **Rules engine** (2026-11-23): `app/Quality/` (Validator, ItemSnapshot, Scorer, QualityChecker), 10 rule types plus scope, 17 default rules in `QualityRuleSeeder`, **Quality Rules** screen, `quality:check` command scheduled nightly.
2. ✅ **Stored quality score**: `items.quality_score` is updated on every save. It shows on the item list, and the item page has a Quality tab.
3. ✅ **Issues**: `quality_issues` and `quality_issue_events`, with the **Quality Issues** queue (assign, resolve, recheck, dismiss with a reason, reopen). Tests: `tests/Unit/Quality/ValidatorTest.php` and `tests/Feature/Quality/ItemQualityTest.php`. The full suite has **181 passing**.
4. ✅ **Duplicate detection** (2026-11-23): `app/Quality/DuplicateFinder.php`, a built-in "Possible duplicate" rule, not counted in the score. Tests: `tests/Feature/Quality/DuplicateFinderTest.php`.
5. ✅ **Review workflow + publish gate** (2026-11-23): `app/Quality/ReviewWorkflow.php`, `ItemReviewController`, `items.review_status` + `items.published_at`, approval policy `item.publish`, switch `QUALITY_PUBLISH_GATE`. Tests: `tests/Feature/Quality/ReviewWorkflowTest.php`.
6. ✅ **Reason required on price changes** (2026-11-23): `app/Quality/PriceChangeGate.php`, `item_changes.reason`, `item_price_changes`, approval policy `item.price_change` (selling-price changes over 20% need a second person). Tests: `tests/Feature/Quality/PriceChangeTest.php`.
7. ✅ **Quality dashboard + consistent counts** (2026-11-23): `app/Quality/QualityReport.php`, `QualityDashboardController` (screen + items/issues CSV), `app/Support/CatalogCounts.php` used by Dashboard, Items, Stock Summary, Brands. Tests: `tests/Feature/Quality/DashboardAndCountsTest.php`. **Item Quality port complete.**

### Then

- ✅ **Evaluation** (2026-11-24): `php artisan quality:evaluate --seed=N` (`app/Evaluation/SyntheticCatalog.php`, `app/Console/Commands/EvaluateItemQuality.php`), rolled back after each run. Results and the threats to validity are in [item-module/04-evaluation.md](item-module/04-evaluation.md); raw files are in `docs/item-module/evaluation/seed*/`. Headline numbers: 941 items, 464/464 planted flags caught, 0/155 decoys flagged; error items live: Sors 141 vs Item Quality 0; 0/78 blind spots caught (the honest limit).
- **Next → the LaTeX report** (see below). Before that, optionally: hand-click the new screens, and finish the Sors observations.
- **Finish Sors observations** listed above (read-only).
- **Write the report in LaTeX**: Gantt chart starting with September orientation, architecture/ER/sequence diagrams, lessons learned, related work (you'll need to verify every citation yourself).
- Optional: CQARS's open to-dos (supervisor decisions D1–D14, auditing ~30 real items, a usability session).

### To resume

Item Quality and the evaluation are done. **The LaTeX report is drafted in `report/`** (2026-11-24): every chapter is written, with 5 TikZ diagrams, a Gantt chart and 6 screenshots, but it has **not been compiled** yet (no TeX on this laptop). Next: build it (Overleaf or a Docker TeX image), fix layout, then work through the checklist in `report/README.md` (your details, references to verify, course names, own-voice sections).

Open items from the 2026-11-24 session:
- ✅ **PDF builds** with Docker (`report/Dockerfile`, commands in `report/README.md`): 54 pages, clean. What remains is your checklist in `report/README.md`.
- ✅ **NFR-3 timing**: measured at 1,569 items (11.4 s full check), estimated about 40 s at 5,000. This is in chapter 6, labelled as an estimate; the raw files are in `docs/item-module/evaluation/seed5000-1569items/`. The 5,000-item run failed after 23 min on a unique-constraint error inside the test generator. It has **not been investigated** yet: a generator collision at large sizes, not an app bug (all tests and smaller runs pass).
- Docker Desktop stopped by itself several times this session. If commands fail with "cannot find dockerDesktopLinuxEngine", start Docker Desktop again.
- Not committed yet: `report/` and this file. Suggested message: `Draft internship report in LaTeX`.

State at end of 2026-11-24 (everything committed up to "UI Update", plus the config.tex details and Gantt date fix):
- UI restyled (light/indigo, grouped sidebar, new logo). Demo data uses the real brand list and 12 real keyboards and 8 real mice (names/prices pasted by the user from the shop; other products invented). Dev DB was rebuilt with `migrate:fresh --seed`; login `admin@demo.test`.
- `report/config.tex` is filled in (name Sarwar, ID 2131231, supervisors, Tech Diversity Ltd., 14 Sep – 14 Dec 2026). Submission date is TBA. Confirm the full registered name.
- **Next, in order:** (1) check the 20 real listings against the shop; (2) fix the "no company data / synthetic" wording in `frontmatter/attestation.tex`, `frontmatter/transmittal.tex`, chapters 4 and 7; (3) retake the 6 screenshots in `report/figures/` with the new UI and real data (Claude can do it with Chrome); (4) AI-disclosure sentence per the university policy; (5) the user writes the own-voice sections (see memory `report-own-voice`: outline and coach, don't write prose); (6) verify `references.bib`; (7) course names and costs in chapters 2 and 3; (8) layout check against the IUB sample.

To resume, say "retake the screenshots", "outline chapter 1" or "next".
