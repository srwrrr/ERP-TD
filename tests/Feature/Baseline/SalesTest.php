<?php

namespace Tests\Feature\Baseline;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\SaleReturn;

class SalesTest extends BaselineTestCase
{
    private function customer(array $attrs = []): Customer
    {
        return Customer::create([...[
            'customer_code' => 'C-'.uniqid(), 'name' => 'Test customer', 'credit_limit' => 0, 'status' => 'active',
        ], ...$attrs]);
    }

    private function payload($warehouse, $customer, $item, int $qty, float $paid, array $extra = []): array
    {
        return [...[
            'customer_id' => $customer->id, 'warehouse_id' => $warehouse->id, 'sale_date' => today()->toDateString(),
            'items' => [['item_id' => $item->id, 'quantity' => $qty, 'unit_price' => 1000]],
            'payments' => $paid > 0 ? [['method' => 'cash', 'amount' => $paid]] : [],
        ], ...$extra];
    }

    public function test_phone_numbers_are_normalized_to_one_format(): void
    {
        foreach (['01712-345678', '8801712345678', '+880 1712 345678', '01712345678'] as $raw) {
            $this->assertSame('+8801712345678', Customer::normalizePhone($raw), $raw);
        }
        $this->assertNull(Customer::normalizePhone(''));
    }

    public function test_customer_can_be_found_by_any_phone_format(): void
    {
        $admin = $this->userWithRole('admin');
        $this->actingAs($admin)->post('/modules/customer/customers', ['name' => 'Rafi', 'phone' => '01712-345678', 'credit_limit' => 0, 'status' => 'active'])->assertRedirect();

        $this->actingAs($admin)->get('/modules/customer/customers?search=8801712345678')
            ->assertInertia(fn ($p) => $p->has('customers.data', 1)->where('customers.data.0.name', 'Rafi'));
    }

    public function test_invoice_takes_stock_out_and_records_payment(): void
    {
        $user = $this->userWithRole('manager', ['FS']);
        $w = $this->warehouseIn('FS', 'W1');
        $item = $this->item();
        $this->stock($w, $item, 10);

        $this->actingAs($user)->post('/modules/sale/direct-invoices', $this->payload($w, $this->customer(), $item, 3, 3000))->assertRedirect();

        $invoice = Invoice::firstOrFail();
        $this->assertSame(7, $this->onHand($w, $item));
        $this->assertEquals(3000, $invoice->grand_total);
        $this->assertSame('paid', $invoice->payment_status);
        $this->assertEquals(0, $invoice->due_amount);
        $this->assertEquals(700, $invoice->items->first()->unit_cost, 'cost is snapshotted for margin reports');
    }

    public function test_selling_more_than_in_stock_is_rejected_and_nothing_is_saved(): void
    {
        $user = $this->userWithRole('manager', ['FS']);
        $w = $this->warehouseIn('FS', 'W1');
        $item = $this->item();
        $this->stock($w, $item, 2);

        $this->actingAs($user)->post('/modules/sale/direct-invoices', $this->payload($w, $this->customer(), $item, 5, 5000))->assertSessionHasErrors('items');

        $this->assertSame(2, $this->onHand($w, $item));
        $this->assertSame(0, Invoice::count());
    }

    public function test_credit_sale_updates_the_balance_and_respects_the_limit(): void
    {
        $user = $this->userWithRole('manager', ['FS']);
        $w = $this->warehouseIn('FS', 'W1');
        $item = $this->item();
        $this->stock($w, $item, 50);
        $buyer = $this->customer(['credit_limit' => 5000]);

        $this->actingAs($user)->post('/modules/sale/direct-invoices', $this->payload($w, $buyer, $item, 3, 1000))->assertRedirect();
        $this->assertEquals(2000, $buyer->fresh()->current_balance);
        $this->assertSame('partial', Invoice::first()->payment_status);

        // another 4000 unpaid would take the balance to 6000 > 5000
        $this->actingAs($user)->post('/modules/sale/direct-invoices', $this->payload($w, $buyer, $item, 4, 0))->assertSessionHasErrors('customer_id');
        $this->assertSame(1, Invoice::count());
    }

    public function test_walk_in_customers_must_pay_in_full(): void
    {
        $user = $this->userWithRole('manager', ['FS']);
        $w = $this->warehouseIn('FS', 'W1');
        $item = $this->item();
        $this->stock($w, $item, 5);
        $walkIn = $this->customer(['is_walk_in' => true]);

        $this->actingAs($user)->post('/modules/sale/direct-invoices', $this->payload($w, $walkIn, $item, 1, 500))->assertSessionHasErrors('payments');
        $this->assertSame(5, $this->onHand($w, $item));
    }

    public function test_cancelling_an_invoice_restores_stock_and_balance(): void
    {
        $user = $this->userWithRole('manager', ['FS']);
        $w = $this->warehouseIn('FS', 'W1');
        $item = $this->item();
        $this->stock($w, $item, 10);
        $buyer = $this->customer(['credit_limit' => 9000]);

        $this->actingAs($user)->post('/modules/sale/direct-invoices', $this->payload($w, $buyer, $item, 4, 1000));
        $invoice = Invoice::firstOrFail();
        $this->assertSame(6, $this->onHand($w, $item));

        $this->actingAs($user)->post("/modules/sale/direct-invoices/{$invoice->id}/cancel")->assertRedirect();

        $this->assertSame(10, $this->onHand($w, $item));
        $this->assertEquals(0, $buyer->fresh()->current_balance);
        $this->assertSame('cancelled', $invoice->fresh()->status);
    }

    public function test_return_restocks_when_approved_and_cannot_exceed_what_was_sold(): void
    {
        $user = $this->userWithRole('manager', ['FS']);
        $w = $this->warehouseIn('FS', 'W1');
        $item = $this->item();
        $this->stock($w, $item, 10);
        $this->actingAs($user)->post('/modules/sale/direct-invoices', $this->payload($w, $this->customer(), $item, 3, 3000));
        $line = Invoice::firstOrFail()->items->first();

        $this->actingAs($user)->post('/modules/sale/returns', [
            'invoice_id' => $line->invoice_id, 'reason' => 'defective', 'items' => [['invoice_item_id' => $line->id, 'quantity' => 5]],
        ])->assertSessionHasErrors('items.0.quantity');

        $this->actingAs($user)->post('/modules/sale/returns', [
            'invoice_id' => $line->invoice_id, 'reason' => 'defective', 'items' => [['invoice_item_id' => $line->id, 'quantity' => 2]],
        ])->assertRedirect();
        $return = SaleReturn::firstOrFail();
        $this->assertSame(7, $this->onHand($w, $item), 'stock does not move until the return is approved');

        $this->actingAs($user)->post("/modules/sale/returns/{$return->id}/approve")->assertRedirect();
        $this->assertSame(9, $this->onHand($w, $item));
        $this->assertSame(2, $line->fresh()->returned_quantity);
        $this->assertEquals(2000, $return->fresh()->refund_amount);
    }

    public function test_returning_goods_cancels_out_what_the_customer_still_owes(): void
    {
        $user = $this->userWithRole('manager', ['FS']);
        $w = $this->warehouseIn('FS', 'W1');
        $item = $this->item();
        $this->stock($w, $item, 10);
        $buyer = $this->customer(['credit_limit' => 9000]);
        $this->actingAs($user)->post('/modules/sale/direct-invoices', $this->payload($w, $buyer, $item, 3, 0)); // owes 3000
        $line = Invoice::firstOrFail()->items->first();

        $this->actingAs($user)->post('/modules/sale/returns', ['invoice_id' => $line->invoice_id, 'reason' => 'wrong_item', 'items' => [['invoice_item_id' => $line->id, 'quantity' => 1]]]);
        $this->actingAs($user)->post('/modules/sale/returns/'.SaleReturn::firstOrFail()->id.'/approve');

        $this->assertEquals(2000, $buyer->fresh()->current_balance);
        $this->assertEquals(2000, Invoice::first()->due_amount);
    }

    public function test_a_branch_user_cannot_sell_from_another_branchs_warehouse(): void
    {
        $fs = $this->userWithRole('manager', ['FS']);
        $utWarehouse = $this->warehouseIn('UT', 'UTW');
        $item = $this->item();
        $this->stock($utWarehouse, $item, 5);

        $this->actingAs($fs)->post('/modules/sale/direct-invoices', $this->payload($utWarehouse, $this->customer(), $item, 1, 1000))->assertSessionHasErrors('warehouse_id');
        $this->assertSame(5, $this->onHand($utWarehouse, $item));
    }

    public function test_an_invoice_from_another_branch_cannot_be_opened(): void
    {
        $utWarehouse = $this->warehouseIn('UT', 'UTW');
        $item = $this->item();
        $this->stock($utWarehouse, $item, 5);
        $this->actingAs($this->userWithRole('manager', ['UT']))->post('/modules/sale/direct-invoices', $this->payload($utWarehouse, $this->customer(), $item, 1, 1000));
        $invoice = Invoice::firstOrFail();

        $this->actingAs($this->userWithRole('manager', ['FS']))->get("/modules/sale/direct-invoices/{$invoice->id}")->assertNotFound();
    }

    public function test_a_customer_with_invoices_cannot_be_deleted(): void
    {
        $user = $this->userWithRole('manager', ['FS']);
        $w = $this->warehouseIn('FS', 'W1');
        $item = $this->item();
        $this->stock($w, $item, 5);
        $buyer = $this->customer();
        $this->actingAs($user)->post('/modules/sale/direct-invoices', $this->payload($w, $buyer, $item, 1, 1000));

        $this->actingAs($user)->delete("/modules/customer/customers/{$buyer->id}")->assertSessionHas('error');
        $this->assertNotSoftDeleted($buyer);
    }

    /** BASELINE WEAKNESS W6: the person who requested a return can also approve it. */
    public function test_baseline_requester_can_approve_their_own_return(): void
    {
        $user = $this->userWithRole('manager', ['FS']);
        $w = $this->warehouseIn('FS', 'W1');
        $item = $this->item();
        $this->stock($w, $item, 5);
        $this->actingAs($user)->post('/modules/sale/direct-invoices', $this->payload($w, $this->customer(), $item, 1, 1000));
        $line = Invoice::firstOrFail()->items->first();
        $this->actingAs($user)->post('/modules/sale/returns', ['invoice_id' => $line->invoice_id, 'reason' => 'other', 'items' => [['invoice_item_id' => $line->id, 'quantity' => 1]]]);
        $return = SaleReturn::firstOrFail();

        $this->actingAs($user)->post("/modules/sale/returns/{$return->id}/approve");

        $this->assertSame('approved', $return->fresh()->status);
        $this->assertSame($return->requested_by, $return->fresh()->approved_by);
    }
}
