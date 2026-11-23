# Item Quality: design notes (CQARS port)

Raw material for report ch.5 (design / implementation). Covers FR-Q1 to FR-Q4; review workflow, publish gate,
duplicates, price reasons and dashboard come next.

## 1. Mapping from CQARS

| CQARS (plain PHP, MySQL) | ERP-TD (Laravel, PostgreSQL) | Notes |
|---|---|---|
| `validation_rules` + `RuleDefinition` | `quality_rules` + `QualityRuleController::validated()` | Same idea: name, field, type, params (JSON), severity, scope |
| `Validator` (pure) | `App\Quality\Validator` (pure) | Unit-tested without a database |
| imported `data` row | `App\Quality\ItemSnapshot` | Flattens item + brand, categories, images, specs |
| `Scorer` | `App\Quality\Scorer` | Same formula: passed / applicable × 100, null if nothing applies |
| `Runner` | `App\Quality\QualityChecker` | Runs on every item save + nightly `quality:check` |
| `content_issues` + `IssueService` | `quality_issues` + `App\Quality\IssueService` | Same transitions |
| `review_history` | `quality_issue_events` | Append-only, who / from / to / comment |

## 2. Deliberate differences from CQARS

1. **Empty values only fail `required`.** In CQARS an empty description failed both "required" and
   "min length", so one defect raised two issues. Here length, word-count, range, list and URL rules
   skip empty values. One defect gives one issue, which keeps the precision numbers honest.
2. **No "manual" result.** CQARS imported data from outside, so a field could be missing ("manual").
   Here every field exists on the item, so a check either passes or fails.
3. **Severity is error / warning** (CQARS: low / medium / high). The publish gate in the next step
   blocks only on errors.
4. **Checks run on save**, not only in batch. The item page always shows the current state.
5. **Rules with history can't be deleted**, only switched off. This keeps the issue history intact.
6. **Score is stored on `items`** (`quality_score`, `quality_checked_at`), not computed in the browser.
   This fixes Sors weakness IP-2.

## 3. Rule types

`required`, `length` (min/max characters, HTML stripped), `word_count`, `numeric_range`,
`not_above_field` (e.g. selling ≤ regular), `min_count` (images, key features, categories),
`allowed_values`, `valid_url`, `img_alt`, `specs_filled`.
Optional **scope**: `{field, in | not_in, values}`. A list field matches on any value, case-insensitive.

## 4. Issue lifecycle

```
            assign              resolve           recheck passes
  open ───────────► in_progress ───────► resolved ─────────────► closed
   │  ▲                  ▲                  │
   │  │ reopen           └──────────────────┘ recheck fails
   ▼  │
 dismissed (reason required; not raised again until reopened)
```

The checker also moves issues on its own:
- A passing check closes any live issue.
- A failing check opens a new issue, or sends a resolved one back to in progress.
- A rule that is switched off or out of scope closes its issues.

A partial unique index allows only one live issue per item and rule. Closed issues stay as history.

## 5. Default rules (`QualityRuleSeeder`)

17 rules, each traced to a Sors weakness:
- Price above 0 (IQ-2), selling ≤ regular (IQ-3), and not below cost.
- Category and brand.
- Short and full description.
- House style (IQ-9): name 50–60 characters, short description 15–50 words, full description 60+ words, 3+ key features.
- At least one image and alt text (IQ-4).
- Weight (IQ-4).
- Specifications filled in (IQ-1, IQ-10).
- Meta title and description length.

Content, media and logistics rules are scoped to items shown on the website.

Only "name 50–60 characters" was read from the Sors AI Item Builder. The other house-style numbers are ERP-TD
defaults, which can be edited on the Quality Rules screen. Say so in the report.

## 6. Duplicate detection (FR-Q5, IQ-5)

`App\Quality\DuplicateFinder` is a port of CQARS `DuplicateFinder`. It runs across the whole catalogue after every item
save or delete, and in the nightly run.

Two items match when any of these is true:
1. **Same name** after normalising (lower case, punctuation and spacing removed), whatever the brand.
2. **Same brand, same words in a different order.**
3. **Same brand, nearly the same name:** at most 2 typing edits (Levenshtein), names of at least 12 characters,
   and **identical model numbers** (every digit in the name).

Rule 3's model-number guard is a new addition (CQARS only matched exact titles and SKUs). It stops "Set E149" and
"Set E148" being called duplicates. Matching on SKU was dropped because SKUs are unique in the ERP-TD schema.

Behaviour:
- A duplicate is a possible match for a person to confirm. It is never merged automatically.
- It is a built-in rule ("Possible duplicate"). It can be renamed, have its severity changed or be switched
  off, but not deleted or turned into another rule type.
- It is **not counted in the score**, because it says nothing about the item's own content.
- A dismissal ("these are different products") sticks.
- When the names stop matching, both items' issues close with "No longer a duplicate".

Limits, for the report:
- Comparing pairs within one brand is O(n²) per brand. That is fine for a few thousand items per brand; larger
  catalogues would need a trigram index (pg_trgm).
- Levenshtein counts bytes, so Bangla names would need a multibyte-aware distance.
- Different-brand typos are not caught.

On the 52 seeded items the duplicate check finds **0** matches, which is correct: no seeded item is a duplicate.

## 7. Review workflow and publish gate (FR-Q6, FR-Q7; fixes IP-1, IP-4)

`App\Quality\ReviewWorkflow` is the ERP-TD version of CQARS `ReviewWorkflow`, simplified to four states:

```
draft ──submit──► in_review ──approve──► approved ──(website content edited)──► draft
                     │  ▲
     request changes ▼  │ submit
                 needs_changes
```

- **Two flags, not one.**
  - `available_in_ecommerce` keeps its Sors meaning: the item is *meant* for the website, and website-scoped rules use it.
  - New `published_at` means the item is *actually* live.
  - In Sors the two were the same thing, which is how ৳0 items went live (IP-4).
- **Submit** is refused while the item has error-level issues. Reviewers never see items that would fail anyway.
- **Approve** reuses the shared approval engine (I-3, action `item.publish`, permission `item.items.approve`). On top
  of the engine's "nobody decides their own request", **nobody who edited website content since the last approval**
  may approve. This is read from item history, including spec and image changes, which are now logged there too.
- **Request changes** needs a note. The editor sees it on the item page.
- **Gate:**
  - An item is live only while all of these hold: approved, marked "Available online", and no error-level issues.
  - After every quality check, a live item that breaks any of these is taken offline automatically, with an audit entry.
  - Warnings never block.
- **Edits:**
  - Changing website content (name, descriptions, key features, SEO, brand, specs, template, images, alt text) sends
    an approved or in-review item back to draft and takes it offline.
  - Price and stock settings do not; price changes get their own control in FR-Q8.
- **Baseline switch:** `QUALITY_PUBLISH_GATE=false` (config `quality.publish_gate`) restores Sors behaviour, where ticking
  "Available online" publishes immediately. The evaluation can then run both modes on the same data.

Trade-offs to discuss in the report:
1. **Strict re-review.** Fixing a typo on a live item takes it offline until someone re-approves it. Content is not versioned,
   so this is the only way to guarantee the website shows reviewed text. Future work: keep the approved version live
   while a draft is reviewed.
2. **Rollout.** On first run, every item that Sors-style data had live but nobody had reviewed comes off the website.
   On the seed data that was 35 items, all of which also had error-level issues. A real rollout would grandfather or
   batch-review them first.

## 8. Sensitive changes: reasons and price approval (FR-Q7, FR-Q8; fixes IP-3)

`App\Quality\PriceChangeGate` handles this. It applies in Item Quality mode only; the Sors baseline lets any change through silently.

- **Reason required.**
  - Changing the selling, regular or purchase price, or the status, needs a short reason.
  - The reason is stored in the new `item_changes.reason` column, beside the old → new values, and shows in the item's History tab.
  - The form shows the reason box only when one of those fields has actually changed.
- **Large selling-price changes need a second person.**
  - A change of more than `quality.price_approval_percent` (default **20%**, env `QUALITY_PRICE_APPROVAL_PERCENT`, null = off) is not applied on save.
  - It waits as an `item_price_changes` row with an `item.price_change` approval request. The other edits in the same save still apply.
  - Someone other than the requester must approve it. This uses the shared approval engine (I-3) and needs the `item.items.approve` permission.
  - On approval the price is applied, and history records the reason together with who requested and who approved it.
  - Rejecting needs a comment, and the old price stays.
  - A newer request replaces an older pending one, which is marked cancelled.
- **Checks run after an approved price is applied**, so an approved price that breaks a rule (for example selling above
  regular) is still flagged. If it is an error, the publish gate takes the item offline.
- **Setting a first price** (from ৳0) never needs approval: there is no previous price to compare against.

Notes for the report:
- The 20% limit is an ERP-TD default, not a Sors setting.
- Only the selling price is gated, because that is the price customers see. Regular and purchase prices need a reason only.
- A percentage limit can be dodged by several small steps. Every step still needs a reason and is visible in history;
  a cumulative limit (for example over 7 days) is future work.

## 9. Quality dashboard and consistent counts (FR-Q9, FR-Q10; fixes IC-1, IC-2)

**Dashboard** (`/modules/item/quality-dashboard`, `App\Quality\QualityReport`):
- Headline numbers: average score, open errors and warnings, live and blocked items.
- Items per score band. This is a single series, so it has one hue and no legend.
- Issues opened vs closed per week for 8 weeks. Two series (validated palette slots 1–2), with a legend and a table view.
- Open and dismissed issues per rule.
- Items marked online but not live, each with the reason.

**CSV exports** (items, issues) read the same `QualityReport` methods as the screen, so a number on screen is the number in the file.
- They are UTF-8 with a BOM so Excel shows ৳ and Bangla correctly.
- They need `item.quality-dashboard.export`; staff can view but not export.

**Consistent counts** (`App\Support\CatalogCounts`). Every count card that shows stock or brand numbers now uses one source with one written definition:

| Count | Definition |
|---|---|
| Out of stock | stock-tracked **item** with total on hand ≤ 0 (summed over the warehouses the viewer can see) |
| Low stock | stock-tracked item with 0 < on hand ≤ its reorder level |
| In stock | the rest; out + low + in = stock-tracked items |
| Brands | active + inactive = total, from one grouped query |

The screens that use it: Dashboard, Items, Stock Summary, Brands.
- Stock Summary still shows empty warehouse slots (item × warehouse with 0 on hand). It is labelled as such with a tooltip,
  because it counts something different: an item can be empty in one warehouse and stocked in another. Mixing these
  two meanings is the most likely cause of Sors IC-1 (1,388 vs 121).
- **Found and fixed in our own baseline:** the Dashboard's "low stock" card counted the 6-row preview list, so it could
  never show more than 6. It was the same kind of bug as IC-1, so it is worth a line in the report.
- Deleting an item now closes its open issues ("Item deleted"), so issue counts never include items nobody can see.
  The dashboard and the issue queue show the same totals, and a test checks this.

## 10. First run on seed data (2026-11-23)

52 synthetic items, 731 checks: 486 passed, 245 failed, 245 issues opened.
This is not an evaluation result. The seed data was not built with known defects. The real evaluation uses the
defect generator, so there is ground truth to compare against.
