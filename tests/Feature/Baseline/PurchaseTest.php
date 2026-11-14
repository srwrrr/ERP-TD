<?php

namespace Tests\Feature\Baseline;

use App\Models\PurchaseOrder;
use App\Models\Requisition;
use App\Models\Supplier;

class PurchaseTest extends BaselineTestCase
{
    private function supplier(): Supplier
    {
        return Supplier::create(['supplier_code' => 'S-'.uniqid(), 'name' => 'Test supplier']);
    }

    /** Creates an approved order of 10 units at 700 each and returns [order, user, warehouse, item]. */
    private function approvedOrder(int $qty = 10): array
    {
        $buyer = $this->userWithRole('purchasing', ['HO']);
        $w = $this->warehouseIn('HO', 'HOW');
        $item = $this->item();

        $this->actingAs($buyer)->post('/modules/purchase/orders', [
            'supplier_id' => $this->supplier()->id, 'warehouse_id' => $w->id, 'order_date' => today()->toDateString(),
            'items' => [['item_id' => $item->id, 'quantity' => $qty, 'unit_cost' => 700]],
        ])->assertRedirect();
        $order = PurchaseOrder::firstOrFail();
        $this->actingAs($buyer)->post("/modules/purchase/orders/{$order->id}/approve");

        return [$order->fresh(), $buyer, $w, $item];
    }

    public function test_order_total_is_calculated_and_it_starts_as_a_draft(): void
    {
        $buyer = $this->userWithRole('purchasing', ['HO']);
        $w = $this->warehouseIn('HO', 'HOW');
        $item = $this->item();

        $this->actingAs($buyer)->post('/modules/purchase/orders', [
            'supplier_id' => $this->supplier()->id, 'warehouse_id' => $w->id, 'order_date' => today()->toDateString(),
            'items' => [['item_id' => $item->id, 'quantity' => 4, 'unit_cost' => 700], ['item_id' => $item->id, 'quantity' => 1, 'unit_cost' => 250]],
        ])->assertRedirect();

        $order = PurchaseOrder::firstOrFail();
        $this->assertSame('draft', $order->status);
        $this->assertEquals(3050, $order->total);
    }

    public function test_receiving_goods_adds_stock_and_completes_the_order(): void
    {
        [$order, $buyer, $w, $item] = $this->approvedOrder(10);
        $lineId = $order->items->first()->id;

        $this->actingAs($buyer)->post("/modules/purchase/orders/{$order->id}/receive", [
            'supplier_challan' => 'CH-1', 'lines' => [['purchase_order_item_id' => $lineId, 'quantity' => 10]],
        ])->assertRedirect();

        $this->assertSame(10, $this->onHand($w, $item));
        $this->assertSame('received', $order->fresh()->status);
        $this->assertDatabaseCount('goods_receipts', 1);
    }

    public function test_partial_receipts_keep_the_order_open_until_everything_arrives(): void
    {
        [$order, $buyer, $w, $item] = $this->approvedOrder(10);
        $lineId = $order->items->first()->id;

        $this->actingAs($buyer)->post("/modules/purchase/orders/{$order->id}/receive", ['lines' => [['purchase_order_item_id' => $lineId, 'quantity' => 4]]]);
        $this->assertSame('partial', $order->fresh()->status);
        $this->assertSame(4, $this->onHand($w, $item));

        $this->actingAs($buyer)->post("/modules/purchase/orders/{$order->id}/receive", ['lines' => [['purchase_order_item_id' => $lineId, 'quantity' => 6]]]);
        $this->assertSame('received', $order->fresh()->status);
        $this->assertSame(10, $this->onHand($w, $item));
    }

    public function test_more_than_ordered_cannot_be_received(): void
    {
        [$order, $buyer, $w, $item] = $this->approvedOrder(10);

        $this->actingAs($buyer)->post("/modules/purchase/orders/{$order->id}/receive", [
            'lines' => [['purchase_order_item_id' => $order->items->first()->id, 'quantity' => 11]],
        ])->assertSessionHasErrors('lines.0.quantity');

        $this->assertSame(0, $this->onHand($w, $item));
        $this->assertDatabaseCount('goods_receipts', 0);
    }

    public function test_a_draft_order_cannot_be_received(): void
    {
        $buyer = $this->userWithRole('purchasing', ['HO']);
        $w = $this->warehouseIn('HO', 'HOW');
        $item = $this->item();
        $this->actingAs($buyer)->post('/modules/purchase/orders', [
            'supplier_id' => $this->supplier()->id, 'warehouse_id' => $w->id, 'order_date' => today()->toDateString(),
            'items' => [['item_id' => $item->id, 'quantity' => 5, 'unit_cost' => 700]],
        ]);
        $order = PurchaseOrder::firstOrFail();

        $this->actingAs($buyer)->post("/modules/purchase/orders/{$order->id}/receive", ['lines' => [['purchase_order_item_id' => $order->items->first()->id, 'quantity' => 5]]])
            ->assertSessionHasErrors('order');
        $this->assertSame(0, $this->onHand($w, $item));
    }

    public function test_an_order_that_received_goods_cannot_be_cancelled(): void
    {
        [$order, $buyer] = $this->approvedOrder(10);
        $this->actingAs($buyer)->post("/modules/purchase/orders/{$order->id}/receive", ['lines' => [['purchase_order_item_id' => $order->items->first()->id, 'quantity' => 3]]]);

        $this->actingAs($buyer)->post("/modules/purchase/orders/{$order->id}/cancel")->assertSessionHas('error');
        $this->assertSame('partial', $order->fresh()->status);
    }

    public function test_an_approved_requisition_can_become_an_order_which_marks_it_ordered(): void
    {
        $buyer = $this->userWithRole('purchasing', ['HO']);
        $w = $this->warehouseIn('HO', 'HOW');
        $item = $this->item();

        $this->actingAs($buyer)->post('/modules/purchase/requisitions', ['warehouse_id' => $w->id, 'items' => [['item_id' => $item->id, 'quantity' => 8]]])->assertRedirect();
        $req = Requisition::firstOrFail();
        $this->actingAs($buyer)->post("/modules/purchase/requisitions/{$req->id}/approve");
        $this->assertSame('approved', $req->fresh()->status);

        $this->actingAs($buyer)->post('/modules/purchase/orders', [
            'supplier_id' => $this->supplier()->id, 'warehouse_id' => $w->id, 'requisition_id' => $req->id, 'order_date' => today()->toDateString(),
            'items' => [['item_id' => $item->id, 'quantity' => 8, 'unit_cost' => 700]],
        ]);
        $this->assertSame('ordered', $req->fresh()->status);
    }

    public function test_cashiers_and_staff_cannot_reach_purchasing(): void
    {
        foreach (['cashier', 'staff'] as $role) {
            $user = $this->userWithRole($role, ['FS']);
            $this->actingAs($user)->get('/modules/purchase/orders/create')->assertForbidden();
            $this->actingAs($user)->post('/modules/purchase/suppliers', ['name' => 'X', 'status' => 'active'])->assertForbidden();
        }
    }

    /** BASELINE WEAKNESS W6: the creator of a purchase order can approve it themselves. */
    public function test_baseline_creator_can_approve_their_own_order(): void
    {
        [$order, $buyer] = $this->approvedOrder();

        $this->assertSame('approved', $order->status);
        $this->assertSame($buyer->id, $order->created_by);
        $this->assertSame($buyer->id, $order->approved_by);
    }
}
