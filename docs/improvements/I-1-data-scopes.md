# I-1 Data scopes (fixes W1)

## Problem (baseline)
The existing ERP stores a `data_scope` on every permission, but all 2,000+ values are `all`. The only thing that limits
what a user sees is a per-user branch list, so a cashier with "view invoices" can read every invoice in their branch,
and the role editor has no way to say otherwise. Test `test_baseline_every_permission_has_scope_all` pinned this.

## Change
- Scope moved from `permissions` (a global value, always `all`) to the **role's grant** (`role_permissions.data_scope`),
  because "how far may this role reach" is a property of the grant. Migration `2026_11_17_000001`.
- Three levels: `own` (records the user created or requested), `branch` (records in the user's branches), `all`.
  "Department" was dropped: the business has no department structure, only branches.
- Enforced **in the query** (`User::scopeQuery`) for lists and totals, and per record (`User::canAccessRecord`) for
  show / cancel / approve. A record outside scope returns 404, not 403, so its existence is not revealed.
- Applied so far to: invoices (view, cancel), sale returns (view, approve), stock adjustments (view).
- Role editor has a scope picker per screen; scope changes are written to the audit log (`scope_changed`).
- Seed: Administrator = all, Cashier sees own invoices only, everyone else branch.

## Evidence
`tests/Feature/Improvements/DataScopeTest.php` (10 tests): own vs branch vs all on lists and totals, 404 on opening or
cancelling another user's invoice, scope set independently per permission, returns follow the scope, editor saves and
audits changes, unknown scope rejected. Full suite: 91 tests passing.

## Limits (be honest in the report)
- Not yet applied to purchase orders, transfers, POS sessions and customers.
- Scope controls what is *visible*; the branch list still controls which warehouses a user may *transact* in.
