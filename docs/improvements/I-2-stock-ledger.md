# I-2 Append-only stock ledger (fixes W-ledger)

## Problem (baseline)
Stock was one mutable number per warehouse/item (`stocks.quantity`). Every sale, receipt or adjustment overwrote it,
so there was no history: nobody could answer "why is this 7?", and a wrong or tampered number could not be detected.

## Change
- New table `stock_ledger`: one immutable row per stock change with `delta`, `balance_after`, `type`
  (opening, purchase_receipt, sale, sale_cancel, sale_return, adjustment, transfer_out, transfer_in, transfer_cancel),
  the source document (`reference_type` + `reference_id`) and the user.
- `StockService::change()` is the only writer. It updates `stocks` and inserts the ledger row in the **same transaction**,
  so a rejected sale leaves neither. `stocks.quantity` stays as a fast read model.
- **Append-only is enforced by the database**, not by convention: a Postgres trigger rejects UPDATE, DELETE and TRUNCATE
  on `stock_ledger`. Corrections are made with a new reversing entry (cancelling an invoice writes `sale_cancel`).
- **Integrity check** (`StockLedger::discrepancies()`, command `php artisan stock:verify`, banner on the Stock Ledger
  screen): compares `stocks.quantity` with `SUM(delta)` per warehouse/item/variant, and checks each row's running
  balance. Empty result = consistent.
- Existing stock was backfilled as `opening` entries so the books agree from day one.
- New screen Inventory > Stock Ledger with filters; it has a single `view` permission (the registry now supports
  screens that do not need create/update/delete).

## Evidence
`tests/Feature/Improvements/StockLedgerTest.php` (11 tests): sale writes a row pointing at the invoice; cancel adds a
reversal; rejected sale writes nothing; UPDATE, DELETE and TRUNCATE are refused by the database; the check passes after
normal activity and **detects a hand-edited `stocks` row** (stock 500 vs ledger 7); screen respects branch scope and
permission. Full suite: 101 tests passing.

## Limits
- Quantity only; no cost/valuation layer yet.
- Sales still do not capture serial numbers (W7 remains).
- A user with raw database superuser rights could drop the trigger; the control defends the application and ordinary
  database users, not a malicious DBA. Say this in the report.
- On the existing dev database history before this change appears as a single opening balance.
