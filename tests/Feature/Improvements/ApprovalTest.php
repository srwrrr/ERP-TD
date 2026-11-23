<?php

namespace Tests\Feature\Improvements;

use App\Models\ApprovalPolicy;
use App\Models\ApprovalRequest;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\SaleReturn;
use App\Models\User;
use Tests\Feature\Baseline\BaselineTestCase;

/** Improvement I-3: one approval engine: no self-approval, amount tiers, recorded decisions. Fixes W6b for returns. */
class ApprovalTest extends BaselineTestCase
{
    /** Sells $qty units at 1000 each and requests a return of $returnQty as the cashier; returns [return, stock warehouse, requester]. */
    private function returnRequestedBy(string $role, int $returnQty): array
    {
        $requester = $this->userWithRole($role, ['FS']);
        $seller = $this->userWithRole('manager', ['FS']);
        $w = $this->warehouseIn('FS', 'W1');
        $item = $this->item();
        $this->stock($w, $item, 100);
        $customer = Customer::create(['customer_code' => 'C-1', 'name' => 'Buyer', 'status' => 'active']);
        $this->actingAs($seller)->post('/modules/sale/direct-invoices', [
            'customer_id' => $customer->id, 'warehouse_id' => $w->id, 'sale_date' => today()->toDateString(),
            'items' => [['item_id' => $item->id, 'quantity' => 50, 'unit_price' => 1000]], 'payments' => [['method' => 'cash', 'amount' => 50000]],
        ])->assertSessionHasNoErrors();
        $line = Invoice::firstOrFail()->items->first();

        $this->actingAs($requester)->post('/modules/sale/returns', [
            'invoice_id' => $line->invoice_id, 'reason' => 'defective', 'items' => [['invoice_item_id' => $line->id, 'quantity' => $returnQty]],
        ])->assertSessionHasNoErrors();

        return [SaleReturn::firstOrFail(), $w, $requester];
    }

    public function test_requesting_a_return_opens_an_approval_request_with_the_right_tier(): void
    {
        $this->returnRequestedBy('manager', 5);   // 5,000: below the 20,000 limit

        $request = ApprovalRequest::firstOrFail();
        $this->assertSame('sale.return', $request->action);
        $this->assertSame('pending', $request->status);
        $this->assertSame('standard', $request->tier);
        $this->assertEquals(5000, $request->amount);
    }

    public function test_a_big_return_is_marked_as_needing_senior_approval(): void
    {
        $this->returnRequestedBy('manager', 25);  // 25,000: above the limit

        $this->assertSame('high', ApprovalRequest::firstOrFail()->tier);
    }

    public function test_nobody_can_approve_their_own_return_not_even_an_administrator(): void
    {
        [$return, , $requester] = $this->returnRequestedBy('admin', 5);
        $requester->update(['has_full_access' => true]);

        $this->actingAs($requester)->post("/modules/sale/returns/{$return->id}/approve")->assertSessionHas('error', 'You cannot approve your own request. Ask someone else.');

        $this->assertSame('pending', $return->fresh()->status);
        $this->assertSame('pending', ApprovalRequest::firstOrFail()->status);
    }

    public function test_a_different_user_can_approve_and_the_decision_is_recorded(): void
    {
        [$return, $w, $requester] = $this->returnRequestedBy('manager', 5);
        $approver = $this->userWithRole('manager', ['FS']);

        $this->actingAs($approver)->post("/modules/sale/returns/{$return->id}/approve")->assertSessionHas('success');

        $this->assertSame('approved', $return->fresh()->status);
        $request = ApprovalRequest::firstOrFail();
        $this->assertSame('approved', $request->status);
        $this->assertSame($requester->id, $request->requested_by);
        $this->assertSame($approver->id, $request->decided_by);
        $this->assertNotNull($request->decided_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'approval.approved', 'user_id' => $approver->id]);
    }

    public function test_a_supervisor_can_approve_small_returns_but_not_large_ones(): void
    {
        $supervisor = $this->userWithRole('sales-supervisor', ['FS']);

        [$small] = $this->returnRequestedBy('manager', 5);
        $this->actingAs($supervisor)->post("/modules/sale/returns/{$small->id}/approve")->assertSessionHas('success');
        $this->assertSame('approved', $small->fresh()->status);

        $big = $this->bigReturn();
        $this->actingAs($supervisor)->post("/modules/sale/returns/{$big->id}/approve")->assertSessionHas('error', 'This amount needs approval from a more senior role.');
        $this->assertSame('pending', $big->fresh()->status);

        $this->actingAs($this->userWithRole('manager', ['FS']))->post("/modules/sale/returns/{$big->id}/approve")->assertSessionHas('success');
        $this->assertSame('approved', $big->fresh()->status);
    }

    private function bigReturn(): SaleReturn
    {
        $line = Invoice::firstOrFail()->items->first();
        $this->actingAs($this->userWithRole('manager', ['FS']))->post('/modules/sale/returns', [
            'invoice_id' => $line->invoice_id, 'reason' => 'other', 'items' => [['invoice_item_id' => $line->id, 'quantity' => 25]],
        ])->assertSessionHasNoErrors();

        return SaleReturn::latest('id')->firstOrFail();
    }

    public function test_a_decided_request_cannot_be_decided_again(): void
    {
        [$return] = $this->returnRequestedBy('manager', 5);
        $this->actingAs($this->userWithRole('manager', ['FS']))->post("/modules/sale/returns/{$return->id}/approve");

        $this->actingAs($this->userWithRole('manager', ['FS']))->post("/modules/sale/returns/{$return->id}/approve")->assertSessionHas('error');
        $this->assertSame(1, ApprovalRequest::where('status', 'approved')->count());
    }

    public function test_rejecting_is_recorded_too(): void
    {
        [$return] = $this->returnRequestedBy('manager', 5);
        $rejecter = $this->userWithRole('manager', ['FS']);

        $this->actingAs($rejecter)->post("/modules/sale/returns/{$return->id}/reject");

        $request = ApprovalRequest::firstOrFail();
        $this->assertSame('rejected', $request->status);
        $this->assertSame($rejecter->id, $request->decided_by);
    }

    public function test_changing_the_limit_changes_which_tier_new_requests_get(): void
    {
        $admin = $this->userWithRole('admin');
        $policy = ApprovalPolicy::where('action', 'sale.return')->firstOrFail();

        $this->actingAs($admin)->put("/modules/acl/approval-policies/{$policy->id}", ['threshold' => 1000])->assertRedirect();
        $this->assertEquals(1000, $policy->fresh()->threshold);
        $this->assertDatabaseHas('audit_logs', ['event' => 'approval.policy_updated']);

        $this->returnRequestedBy('manager', 5);
        $this->assertSame('high', ApprovalRequest::firstOrFail()->tier);
    }

    public function test_only_people_with_the_policy_permission_can_change_limits(): void
    {
        $policy = ApprovalPolicy::firstOrFail();

        $this->actingAs($this->userWithRole('manager', ['FS']))->put("/modules/acl/approval-policies/{$policy->id}", ['threshold' => 1])->assertForbidden();
    }

    public function test_the_approval_policy_screen_loads_with_history(): void
    {
        $this->returnRequestedBy('manager', 5);

        $this->actingAs($this->userWithRole('admin'))->get('/modules/acl/approval-policies')
            ->assertInertia(fn ($p) => $p->has('policies', 3)->has('history', 1)); // sale returns, item publication, item price change
    }

    public function test_the_returns_list_tells_the_requester_why_they_cannot_approve(): void
    {
        [, , $requester] = $this->returnRequestedBy('manager', 5);

        $this->actingAs($requester)->get('/modules/sale/returns')
            ->assertInertia(fn ($p) => $p->where('returns.data.0.blocked', 'You cannot approve your own request. Ask someone else.'));
        $this->assertInstanceOf(User::class, $requester);
    }
}
