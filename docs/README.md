# Documentation

Read these in this order.

| Start here | |
|---|---|
| [HANDOFF.md](HANDOFF.md) | Where the work stands, what's next, how to resume |
| [VIVA-GUIDE.md](VIVA-GUIDE.md) | Viva preparation: pitch, key numbers, each part explained with code links, hard questions |

## `item-module/`: the subject of the report

| File | Report chapter | Content |
|---|---|---|
| [01-observed-sors.md](item-module/01-observed-sors.md) | ch. 5.1 | Read-only review of the live Sors Item module; weaknesses IQ, IC, IP, IA |
| [02-requirements.md](item-module/02-requirements.md) | ch. 5.2 | FR-B (baseline), FR-Q (Item Quality), NFR, weakness → requirement trace |
| [03-item-quality-design.md](item-module/03-item-quality-design.md) | ch. 5.4–5.5 | CQARS → ERP-TD mapping, rules, issues, duplicates, review gate, price control, counts |
| [04-evaluation.md](item-module/04-evaluation.md) | ch. 6 | Method, results for 3 seeds, threats to validity |
| [evaluation/](item-module/evaluation/) | ch. 6 | Raw output of `quality:evaluate` per seed: `results.json`, `per_defect.csv`, `ground_truth.csv`, `decoys.csv` |

## `improvements/`: earlier platform improvements the Item module builds on

| File | Content |
|---|---|
| [I-1-data-scopes.md](improvements/I-1-data-scopes.md) | Own / branch / all data scope per permission |
| [I-2-stock-ledger.md](improvements/I-2-stock-ledger.md) | Append-only stock ledger and `stock:verify` |
| [I-3-approvals.md](improvements/I-3-approvals.md) | Shared approval engine with no self-approval (used by item publishing and price changes) |

## `planning/`: early-November planning (historical)

Written before the scope narrowed to the Item module. Kept as a record; the report does not depend on them.

| File | Content |
|---|---|
| [existing_erp_assessment.md](planning/existing_erp_assessment.md) | First assessment of Sors ERP as a whole |
| [project_spec.md](planning/project_spec.md) | Internship project specification (whole-ERP rebuild plan) |
| [enterprise_vision_spec.md](planning/enterprise_vision_spec.md) | Long-term company-wide ERP vision (future work) |

## Elsewhere in the repo

- `report/`: the LaTeX internship report. How to build it and the submission checklist are in [report/README.md](../report/README.md).
- `app/Quality/`: the Item Quality code. `app/Evaluation/`: the synthetic catalogue generator.
- `tests/Feature/Quality/`, `tests/Unit/Quality/`, `tests/Feature/Baseline/`: tests.
