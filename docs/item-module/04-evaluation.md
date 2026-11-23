# Item Quality: evaluation (2026-11-24)

Raw material for report ch.6 (results) and the testing part of ch.5. Every number below can be reproduced with:

```
docker compose exec -T app php artisan quality:evaluate --seed=2026   # also --seed=7 and --seed=42
```

The raw outputs for each seed are in [evaluation/](evaluation/). Each seed folder has `results.json`, `per_defect.csv`,
`ground_truth.csv` and `decoys.csv`. The command runs inside a database transaction that is rolled back, so it never
changes real data (`tests/Feature/Quality/EvaluationTest.php` checks this).

## 1. Method

This follows the approach of CQARS `bin/generate_sample.php` + `bin/evaluate.php`, extended.

1. **Synthetic catalogue** (`App\Evaluation\SyntheticCatalog`, seeded random generator, made-up brands and names).
   About 300 items per run, 5 product types, 6 brands.
   - **Clean items** are built to pass all 18 default rules.
   - **Planted defects** (40% of items; 30% of those get two defects on different fields). There are 17 defect types,
     each reproducing a Sors weakness, and each lists the rule(s) that must fire. This is the **ground truth**.
   - **Decoys** (15%) are valid items that *look* wrong, used to measure false alarms:
     - model-number siblings ("…E148" vs "…E149")
     - price exactly equal to the regular price
     - offline items with no web content
     - HTML descriptions
     - a name of exactly 50 characters
   - **Blind spots** (8%) are real problems **no rule was designed for**:
     - filler text
     - wrong category
     - file-name alt text
     - the same product under another brand with a typo
2. **Detection.** The real `QualityChecker` and `DuplicateFinder` run on every item. The issues raised are compared with
   the ground truth at the level of (item, rule), which gives precision, recall and F1.
3. **Publishing.** The same items are published two ways:
   - **Sors baseline:** gate off; ticking "Available online" publishes.
   - **Item Quality:** gate on. Every online item is submitted by one user and approved by a second user, so
     separation of duties is exercised too.
   We count what reaches the website in each mode.
4. **Timing.** Wall-clock time of the checks, on the development Docker stack (laptop).

## 2. Results: three seeds, 941 items in total

### Detection

| | Seed 2026 | Seed 7 | Seed 42 | **Total** |
|---|---|---|---|---|
| Items | 311 | 316 | 314 | **941** |
| Planted defects | 129 | 164 | 144 | **437** |
| Expected flags (item, rule) | 138 | 175 | 151 | **464** |
| True positives | 138 | 175 | 151 | **464** |
| False positives | 0 | 0 | 0 | **0** |
| False negatives | 0 | 0 | 0 | **0** |
| Precision / recall / F1 | 1.0 / 1.0 / 1.0 | 1.0 / 1.0 / 1.0 | 1.0 / 1.0 / 1.0 | **1.0 / 1.0 / 1.0** |

Per defect type (all seeds):

| Defect | Sors weakness | Expected | Detected |
|---|---|---|---|
| ৳0 selling price | IQ-2 | 54 | 54 |
| Selling price above regular | IQ-3 | 26 | 26 |
| Sold below purchase price | – | 24 | 24 |
| No category | – | 23 | 23 |
| No brand | IQ-7 | 27 | 27 |
| No short description | IQ-1 | 21 | 21 |
| No description | IQ-1 | 24 | 24 |
| Thin description (house style) | IQ-9 | 25 | 25 |
| Name too short (house style) | IQ-9 | 25 | 25 |
| Name too long (house style) | IQ-9 | 29 | 29 |
| Too few key features (house style) | IQ-9 | 21 | 21 |
| No image | IQ-4 | 29 | 29 |
| Image without alt text | IQ-4 | 23 | 23 |
| No weight | IQ-4 | 18 | 18 |
| Empty specification row | IQ-10 | 25 | 25 |
| Meta title too long | – | 16 | 16 |
| Duplicate listing (reordered words or typo) | IQ-5 | 54 | 54 |

The ৳0 price counts double because it breaks two rules: it is at zero, and it is below the purchase price.

Decoys (false-alarm test): **0 of 155** flagged.

| Decoy | Items | Falsely flagged |
|---|---|---|
| Model-number sibling | 34 | 0 |
| Price equals regular | 26 | 0 |
| Offline, no web content | 29 | 0 |
| HTML description | 35 | 0 |
| Name exactly 50 characters | 31 | 0 |

Blind spots (no rule exists): **0 of 78** flagged, as expected.

| Blind spot | Items | Flagged by any rule |
|---|---|---|
| Filler description ("To be updated…") | 16 | 0 |
| Wrong category | 17 | 0 |
| File-name alt text ("IMG_0412") | 17 | 0 |
| Same product under another brand, with a typo | 28 | 0 |

### Publishing: Sors baseline vs Item Quality (912 online items)

| What reached the website | Sors baseline | Item Quality |
|---|---|---|
| Items with an error-level defect (141) | **141 (100%)** | **0 (0%)** |
| Items with warning-level defects only (207) | 207 | 207 (by design: warnings lower the score, they don't block) |
| Items with a blind-spot problem (78) | 78 | 78 (not detected, so not blocked) |
| Clean items (486) | 486 | 486 (no clean item wrongly blocked) |
| Total live | 912 | 771 |

In Item Quality mode all 141 error items were refused at "Submit for review". None needed a reviewer to catch them.

### Performance

- **Checks:** 5.7–6.5 ms per item (18 rules, including loading the item's images, specs and categories and syncing its issues).
- **Duplicate scan:** 22–40 ms over about 310 items.

This is on a laptop Docker stack. Both are far inside the NFR target (a check must not noticeably slow down saving an item).

## 3. How to read these results (threats to validity)

**The 1.0 / 1.0 is a correctness result, not a real-world accuracy result.** Write this plainly in the report.

1. **Same author for rules and test data.** I wrote the rules and the generator from the same definitions, so the
   synthetic defects are exactly the kinds the rules look for. The run shows that the rules are *implemented*
   correctly and do not fire on look-alike valid data. It does not show how many real Sors problems they would catch.
2. **The blind spots show the limit.**
   - All 78 blind-spot items went live in both modes.
   - Real catalogues have such problems: placeholder copy, wrong categories, meaningless alt text, cross-brand duplicates.
   - A rule-based checker only finds what someone wrote a rule for; this is the main argument for future work.
3. **Synthetic data only.** No real Sors data was copied, by design (privacy, and the internship agreement).
   - Next step: a manual audit of a small real sample (CQARS to-do: audit ~30 real items) with a supervisor, to estimate
     real-world recall.
   - Only one house-style value (name 50–60 characters) came from the live Sors AI Item Builder; the other thresholds
     are ERP-TD defaults.
4. **One defect generator bug was found and fixed by the evaluation itself.**
   - The first run showed 1 miss (EVAL-214). Two defects had been planted on the same field, and the second
     overwrote the first, so the ground truth was wrong, not the checker.
   - The generator now never combines defects on the same field (`FIELD_GROUP`).
   - This is worth a sentence in the report: the evaluation tested itself too.
5. **Warnings do not block publishing.** This is a design choice, not a measurement. Making house-style rules errors
   would keep the 207 warning-only items off the website, but would also slow the team down. The reviewer decides on
   warnings.

## 4. Summary sentence for the abstract / conclusion

> On a synthetic catalogue of 941 items with 437 planted defects across 17 types, Item Quality flagged every planted
> defect with no false alarms on 155 look-alike valid items. It kept all 141 items with error-level defects off the
> website, where the Sors-style baseline published all of them, without blocking any of the 486 clean items. It did
> not catch the four kinds of problem no rule was written for (78 items), which marks the limit of a rule-based
> approach.
