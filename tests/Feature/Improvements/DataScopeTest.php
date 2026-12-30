<?php

namespace Tests\Feature\Improvements;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SaleReturn;
use App\Models\User;
use Tests\Feature\Baseline\BaselineTestCase;

/** Improvement I-1: a role's grant of a permission carries a real data scope (own | branch | all). Fixes W1. */
class DataScopeTest extends BaselineTestCase
{
    private function sellAs(User $user, $warehouse, $item): Invoice
    {
        $customer = Customer::create(['customer_code' => 'C-'.uniqid(), 'name' => 'Buyer', 'status' => 'active']);
        $this->actingAs($user)->post('/modules/sale/direct-invoices', [
            'customer_id' => $customer->id, 'warehouse_id' => $warehouse->id, 'sale_date' => today()->toDateString(),
            'items' => [['item_id' => $item->id, 'quantity' => 1, 'unit_price' => 1000]],
            'payments' => [['method' => 'cash', 'amount' => 1000]],
        ])->assertSessionHasNoErrors();

        return Invoice::latest('id')->firstOrFail();
    }

    private function setScope(string $roleSlug, string $permission, string $scope): void
    {
        Role::where('slug', $roleSlug)->firstOrFail()->permissions()
            ->updateExistingPivot(Permission::where('slug', $permission)->value('id'), ['data_scope' => $scope]);
    }

    private function twoSellersInOneBranch(): array
    {
        $w = $this->warehouseIn('FS', 'W1');
        $item = $this->item();
        $this->stock($w, $item, 20);
        $alice = $this->userWithRole('manager', ['FS']);
        $bob = $this->userWithRole('manager', ['FS']);

        return [$w, $item, $alice, $bob];
    }

    public function test_grants_carry_different_scopes_not_a_single_global_value(): void
    {
        $scopes = \DB::table('role_permissions')->distinct()->pluck('data_scope')->sort()->values()->all();

        $this->assertSame(['all', 'branch', 'own'], $scopes);
        $this->assertFalse(\Schema::hasColumn('permissions', 'data_scope'), 'the always-"all" column on permissions is gone');
    }

    public function test_branch_scope_shows_every_invoice_in_my_branch_but_not_other_branches(): void
    {
        [$w, $item, $alice, $bob] = $this->twoSellersInOneBranch();
        $this->sellAs($alice, $w, $item);
        $utW = $this->warehouseIn('UT', 'W2');
        $this->stock($utW, $item, 5);
        $this->sellAs($this->userWithRole('manager', ['UT']), $utW, $item);

        $this->actingAs($bob)->get('/modules/sale/direct-invoices')->assertInertia(fn ($p) => $p->has('invoices.data', 1));
    }

    public function test_own_scope_shows_only_the_invoices_i_created(): void
    {
        [$w, $item, $alice, $bob] = $this->twoSellersInOneBranch();
        $this->sellAs($alice, $w, $item);
        $mine = $this->sellAs($bob, $w, $item);
        $this->setScope('manager', 'sale.direct-invoices.view', 'own');

        $this->actingAs($bob)->get('/modules/sale/direct-invoices')
            ->assertInertia(fn ($p) => $p->has('invoices.data', 1)->where('invoices.data.0.id', $mine->id)->where('summary.count', 1));
    }

    public function test_own_scope_blocks_opening_and_cancelling_someone_elses_invoice(): void
    {
        [$w, $item, $alice, $bob] = $this->twoSellersInOneBranch();
        $theirs = $this->sellAs($alice, $w, $item);
        $this->setScope('manager', 'sale.direct-invoices.view', 'own');
        $this->setScope('manager', 'sale.direct-invoices.cancel', 'own');

        $this->actingAs($bob)->get("/modules/sale/direct-invoices/{$theirs->id}")->assertNotFound();
        $this->actingAs($bob)->post("/modules/sale/direct-invoices/{$theirs->id}/cancel")->assertNotFound();
        $this->assertSame('approved', $theirs->fresh()->status);
    }

    public function test_scope_is_per_permission_so_view_can_be_own_while_cancel_stays_branch(): void
    {
        [$w, $item, $alice, $bob] = $this->twoSellersInOneBranch();
        $theirs = $this->sellAs($alice, $w, $item);
        $this->setScope('manager', 'sale.direct-invoices.view', 'own');

        $this->actingAs($bob)->get("/modules/sale/direct-invoices/{$theirs->id}")->assertNotFound();
        $this->actingAs($bob)->post("/modules/sale/direct-invoices/{$theirs->id}/cancel")->assertRedirect();
        $this->assertSame('cancelled', $theirs->fresh()->status);
    }

    public function test_all_scope_sees_other_branches_without_being_a_member_of_them(): void
    {
        [$w, $item, $alice] = $this->twoSellersInOneBranch();
        $this->sellAs($alice, $w, $item);
        $utW = $this->warehouseIn('UT', 'W2');
        $this->stock($utW, $item, 5);
        $this->sellAs($this->userWithRole('manager', ['UT']), $utW, $item);
        $this->setScope('manager', 'sale.direct-invoices.view', 'all');

        $this->actingAs($alice)->get('/modules/sale/direct-invoices')->assertInertia(fn ($p) => $p->has('invoices.data', 2));
    }

    public function test_return_requests_follow_the_same_scope(): void
    {
        [$w, $item, $alice, $bob] = $this->twoSellersInOneBranch();
        $invoice = $this->sellAs($alice, $w, $item);
        $this->actingAs($alice)->post('/modules/sale/returns', [
            'invoice_id' => $invoice->id, 'reason' => 'other', 'items' => [['invoice_item_id' => $invoice->items->first()->id, 'quantity' => 1]],
        ])->assertRedirect();
        $return = SaleReturn::firstOrFail();
        $this->setScope('manager', 'sale.returns.view', 'own');
        $this->setScope('manager', 'sale.returns.approve', 'own');

        $this->actingAs($bob)->get('/modules/sale/returns')->assertInertia(fn ($p) => $p->has('returns.data', 0));
        $this->actingAs($bob)->post("/modules/sale/returns/{$return->id}/approve")->assertNotFound();
        $this->assertSame('pending', $return->fresh()->status);
    }

    public function test_the_seeded_cashier_sees_only_their_own_invoices(): void
    {
        $w = $this->warehouseIn('FS', 'W1');
        $item = $this->item();
        $this->stock($w, $item, 20);
        $mgr = $this->userWithRole('manager', ['FS']);
        $cashier = $this->userWithRole('cashier', ['FS']);
        $this->sellAs($mgr, $w, $item);

        $this->actingAs($cashier)->get('/modules/sale/direct-invoices')->assertInertia(fn ($p) => $p->has('invoices.data', 0));
    }

    public function test_role_editor_saves_scopes_and_audits_a_change(): void
    {
        $admin = $this->userWithRole('admin');
        $role = Role::create(['name' => 'Temp', 'slug' => 'temp']);
        $view = Permission::where('slug', 'sale.direct-invoices.view')->value('id');

        $this->actingAs($admin)->put("/modules/acl/role-management/{$role->id}", ['name' => 'Temp', 'permission_ids' => [$view], 'scopes' => [$view => 'own']])->assertRedirect();
        $this->assertSame('own', $role->permissions()->first()->pivot->data_scope);

        $this->actingAs($admin)->put("/modules/acl/role-management/{$role->id}", ['name' => 'Temp', 'permission_ids' => [$view], 'scopes' => [$view => 'all']]);
        $log = AuditLog::where('event', 'role.updated')->latest('id')->first();
        $this->assertSame('own → all', $log->properties['scope_changed']['sale.direct-invoices.view']);
    }

    public function test_an_unknown_scope_is_rejected(): void
    {
        $admin = $this->userWithRole('admin');
        $role = Role::create(['name' => 'Temp', 'slug' => 'temp']);
        $view = Permission::where('slug', 'sale.direct-invoices.view')->value('id');

        $this->actingAs($admin)->put("/modules/acl/role-management/{$role->id}", ['name' => 'Temp', 'permission_ids' => [$view], 'scopes' => [$view => 'everything']])
            ->assertSessionHasErrors('scopes.'.$view);
    }
}
