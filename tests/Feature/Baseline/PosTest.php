<?php

namespace Tests\Feature\Baseline;

use App\Models\Counter;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Item;
use App\Models\Outlet;
use App\Models\PosSession;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Testing\TestResponse;

class PosTest extends BaselineTestCase
{
    /** @return array{0:User,1:Counter,2:Warehouse,3:Item} */
    private function setupStore(): array
    {
        $cashier = $this->userWithRole('cashier', ['FS']);
        $w = $this->warehouseIn('FS', 'FSW');
        $outlet = Outlet::create(['code' => 'O1', 'name' => 'Outlet 1', 'warehouse_id' => $w->id, 'branch_id' => $w->branch_id]);
        $counter = Counter::create(['outlet_id' => $outlet->id, 'code' => 'C1', 'name' => 'Counter 1']);
        $item = $this->item();
        $this->stock($w, $item, 20);

        return [$cashier, $counter, $w, $item];
    }

    private function sale($cashier, $item, array $payments, array $extra = []): TestResponse
    {
        return $this->actingAs($cashier)->post('/modules/pos/terminal', [...[
            'items' => [['item_id' => $item->id, 'quantity' => 2, 'unit_price' => 1000]], 'payments' => $payments,
        ], ...$extra]);
    }

    public function test_a_cashier_can_open_one_session_and_then_reach_the_terminal(): void
    {
        [$cashier, $counter] = $this->setupStore();

        $this->actingAs($cashier)->get('/modules/pos/terminal')->assertRedirect('/modules/pos/sessions');

        $this->actingAs($cashier)->post('/modules/pos/sessions', ['counter_id' => $counter->id, 'opening_cash' => 5000])->assertRedirect('/modules/pos/terminal');
        $this->assertSame(1, PosSession::where('status', 'open')->count());

        $this->actingAs($cashier)->get('/modules/pos/terminal')->assertOk();
    }

    public function test_only_one_open_session_per_counter_and_per_cashier(): void
    {
        [$cashier, $counter] = $this->setupStore();
        $this->actingAs($cashier)->post('/modules/pos/sessions', ['counter_id' => $counter->id, 'opening_cash' => 0]);

        $second = $this->userWithRole('cashier', ['FS']);
        $this->actingAs($second)->post('/modules/pos/sessions', ['counter_id' => $counter->id, 'opening_cash' => 0])->assertSessionHasErrors('counter_id');

        $other = Counter::create(['outlet_id' => $counter->outlet_id, 'code' => 'C2', 'name' => 'Counter 2']);
        $this->actingAs($cashier)->post('/modules/pos/sessions', ['counter_id' => $other->id, 'opening_cash' => 0])->assertSessionHasErrors('counter_id');
    }

    public function test_a_pos_sale_creates_an_invoice_linked_to_the_session_and_takes_stock_out(): void
    {
        [$cashier, $counter, $w, $item] = $this->setupStore();
        $this->actingAs($cashier)->post('/modules/pos/sessions', ['counter_id' => $counter->id, 'opening_cash' => 5000]);

        $this->sale($cashier, $item, [['method' => 'cash', 'amount' => 2000]])->assertSessionHasNoErrors();

        $invoice = Invoice::firstOrFail();
        $this->assertSame('pos', $invoice->source);
        $this->assertSame(PosSession::firstOrFail()->id, $invoice->pos_session_id);
        $this->assertTrue(Customer::find($invoice->customer_id)->is_walk_in, 'defaults to the walk-in customer');
        $this->assertSame(18, $this->onHand($w, $item));
    }

    public function test_pos_walk_in_sale_must_be_paid_in_full(): void
    {
        [$cashier, $counter, $w, $item] = $this->setupStore();
        $this->actingAs($cashier)->post('/modules/pos/sessions', ['counter_id' => $counter->id, 'opening_cash' => 0]);

        $this->sale($cashier, $item, [['method' => 'cash', 'amount' => 500]])->assertSessionHasErrors('payments');
        $this->assertSame(20, $this->onHand($w, $item));
        $this->assertSame(0, Invoice::count());
    }

    public function test_selling_without_an_open_session_is_refused(): void
    {
        [$cashier, , $w, $item] = $this->setupStore();

        $this->sale($cashier, $item, [['method' => 'cash', 'amount' => 2000]])->assertRedirect('/modules/pos/sessions');
        $this->assertSame(20, $this->onHand($w, $item));
    }

    public function test_closing_a_session_computes_expected_cash_and_variance(): void
    {
        [$cashier, $counter, , $item] = $this->setupStore();
        $this->actingAs($cashier)->post('/modules/pos/sessions', ['counter_id' => $counter->id, 'opening_cash' => 5000]);
        $this->sale($cashier, $item, [['method' => 'cash', 'amount' => 1500], ['method' => 'card', 'amount' => 500]]);
        $session = PosSession::firstOrFail();

        // expected cash = 5000 opening + 1500 cash sales (the 500 on card is not in the drawer)
        $this->actingAs($cashier)->post("/modules/pos/sessions/{$session->id}/close", ['closing_cash' => 6450])->assertRedirect();

        $session->refresh();
        $this->assertSame('closed', $session->status);
        $this->assertEquals(6500, $session->expected_cash);
        $this->assertEquals(-50, $session->variance);
    }

    public function test_end_of_day_totals_takings_by_payment_method(): void
    {
        [$cashier, $counter, , $item] = $this->setupStore();
        $this->actingAs($cashier)->post('/modules/pos/sessions', ['counter_id' => $counter->id, 'opening_cash' => 0]);
        $this->sale($cashier, $item, [['method' => 'cash', 'amount' => 1500], ['method' => 'mobile', 'amount' => 500]]);
        $this->actingAs($cashier)->post('/modules/pos/sessions/'.PosSession::firstOrFail()->id.'/close', ['closing_cash' => 1500]);

        $manager = $this->userWithRole('manager', ['FS']);
        $this->actingAs($manager)->get('/modules/pos/end-of-day')->assertInertia(fn ($p) => $p
            ->where('totals.sales', 2000)->where('totals.cash', 1500)->where('totals.mobile', 500)->where('totals.variance', 0));
    }

    public function test_a_cashier_cannot_use_a_counter_of_another_branch(): void
    {
        $this->setupStore();
        $utWarehouse = $this->warehouseIn('UT', 'UTW');
        $utOutlet = Outlet::create(['code' => 'O2', 'name' => 'Uttara', 'warehouse_id' => $utWarehouse->id, 'branch_id' => $utWarehouse->branch_id]);
        $utCounter = Counter::create(['outlet_id' => $utOutlet->id, 'code' => 'C1', 'name' => 'UT Counter']);

        $this->actingAs($this->userWithRole('cashier', ['FS']))->post('/modules/pos/sessions', ['counter_id' => $utCounter->id, 'opening_cash' => 0])
            ->assertSessionHasErrors('counter_id');
    }

    public function test_cashiers_cannot_manage_outlets(): void
    {
        $cashier = $this->userWithRole('cashier', ['FS']);

        $this->actingAs($cashier)->get('/modules/pos/outlets')->assertForbidden();
        $this->actingAs($cashier)->post('/modules/pos/outlets', ['code' => 'X', 'name' => 'X', 'warehouse_id' => 1])->assertForbidden();
    }
}
