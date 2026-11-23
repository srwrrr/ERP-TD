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

## 6. First run on seed data (2026-11-23)

52 synthetic items, 731 checks: 486 passed, 245 failed, 245 issues opened.
This is not an evaluation result. The seed data was not built with known defects. The real evaluation uses the
defect generator, so there is ground truth to compare against.
