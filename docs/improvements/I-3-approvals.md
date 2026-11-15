# I-3 Approval engine (fixes W6 / W6b, for sale returns)

## Problem (baseline)
Each module flipped its own `status` column on an "approve" button. The same person could request and approve
(a clerk could refund their own return), there was no amount-based escalation, and decisions had no common record.
Tests `test_baseline_requester_can_approve_their_own_return` / `..._order` pinned this.

## Change
- `approval_policies`: per action, an amount **threshold** and the permission needed at each tier
  (`sale.returns.approve` up to the limit, `sale.returns.approve-high` above it). Limit editable in
  ACL > Approval Policies (default ৳20,000), every change audited.
- `approval_requests`: one row per request with amount, tier (fixed when requested), status, requester, decider,
  time and comment. This is the decision history.
- `ApprovalService` is the only place that decides who may approve (`blockReason()`):
  1. **No self-approval**, for everyone including full-access administrators.
  2. **Tier**: amount above the limit needs the senior permission; a Sales Supervisor can approve small returns only.
  3. **Decide once**: a decided request cannot be decided again.
- The returns screen shows "Needs senior approval" and tells the user why Approve is disabled.
- Decisions are written to the audit log (`approval.approved` / `approval.rejected`).
- Built generically: another action needs a policy row and two calls (`request()` when raised, `blockReason()` +
  `approve()` when decided).

## Evidence
`tests/Feature/Improvements/ApprovalTest.php` (11 tests): tier assigned from amount; admin cannot approve own return;
other user can, with the decision recorded; supervisor allowed small / blocked large, manager allowed large; no second
decision; rejection recorded; limit change affects new requests; only authorised users edit limits; policy screen.
Existing return tests now use a second user to approve. Full suite: 111 tests passing.

## Limits
- Applied to sale returns only (by choice). Transfers (W6), purchase orders (W6b) and stock adjustments still use
  their old single-step flow.
- Two tiers only; no multi-step chains (e.g. manager then finance).
- Approvers are found by permission, not assigned per request; no notification yet.
- Rejecting is allowed for anyone with the reject permission, including the requester (acts as withdrawing).
