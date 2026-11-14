<?php

namespace Tests\Feature\Baseline;

use App\Models\SerialNumber;
use App\Models\StockMovement;

class InventoryTest extends BaselineTestCase
{
    public function test_adjustment_changes_stock_and_is_audited(): void
    {
        $user = $this->userWithRole('manager', ['FS']);
        $w = $this->warehouseIn('FS', 'W1');
        $item = $this->item();
        $this->stock($w, $item, 10);

        $this->actingAs($user)->post('/modules/inventory/stock-adjustments', [
            'warehouse_id' => $w->id, 'reason' => 'damage',
            'items' => [['item_id' => $item->id, 'quantity_change' => -3]],
        ])->assertRedirect();

        $this->assertSame(7, $this->onHand($w, $item));
        $this->assertDatabaseHas('audit_logs', ['event' => 'stock.adjusted']);
    }

    public function test_stock_cannot_go_negative_and_nothing_is_saved_on_failure(): void
    {
        $user = $this->userWithRole('manager', ['FS']);
        $w = $this->warehouseIn('FS', 'W1');
        $item = $this->item();
        $this->stock($w, $item, 2);

        $this->actingAs($user)->post('/modules/inventory/stock-adjustments', [
            'warehouse_id' => $w->id, 'reason' => 'loss',
            'items' => [['item_id' => $item->id, 'quantity_change' => -5]],
        ])->assertSessionHasErrors('items');

        $this->assertSame(2, $this->onHand($w, $item));
        $this->assertDatabaseCount('stock_adjustments', 0);
    }

    public function test_transfer_moves_stock_only_when_shipped_and_received(): void
    {
        $manager = $this->userWithRole('manager', ['FS']);
        $src = $this->warehouseIn('FS', 'SRC');
        $dst = $this->warehouseIn('UT', 'DST');
        $item = $this->item();
        $this->stock($src, $item, 10);

        $this->actingAs($manager)->post('/modules/inventory/stock-operations', [
            'source_warehouse_id' => $src->id, 'destination_warehouse_id' => $dst->id,
            'items' => [['item_id' => $item->id, 'quantity' => 4]],
        ]);
        $m = StockMovement::firstOrFail();
        $this->assertSame('pending', $m->status);
        $this->assertSame(10, $this->onHand($src, $item));

        $this->actingAs($manager)->post("/modules/inventory/stock-operations/{$m->id}/approve");
        $this->actingAs($manager)->post("/modules/inventory/stock-operations/{$m->id}/ship");
        $this->assertSame(6, $this->onHand($src, $item), 'stock leaves the source on shipping');
        $this->assertSame(0, $this->onHand($dst, $item));

        $this->actingAs($manager)->post("/modules/inventory/stock-operations/{$m->id}/receive");
        $this->assertSame(4, $this->onHand($dst, $item));
        $this->assertSame('completed', $m->fresh()->status);
    }

    public function test_transfer_steps_must_follow_the_flow(): void
    {
        $manager = $this->userWithRole('manager', ['FS']);
        $src = $this->warehouseIn('FS', 'SRC');
        $dst = $this->warehouseIn('UT', 'DST');
        $item = $this->item();
        $this->stock($src, $item, 10);

        $this->actingAs($manager)->post('/modules/inventory/stock-operations', [
            'source_warehouse_id' => $src->id, 'destination_warehouse_id' => $dst->id,
            'items' => [['item_id' => $item->id, 'quantity' => 4]],
        ]);
        $m = StockMovement::firstOrFail();

        $this->actingAs($manager)->post("/modules/inventory/stock-operations/{$m->id}/ship"); // not approved yet
        $this->assertSame('pending', $m->fresh()->status);
        $this->assertSame(10, $this->onHand($src, $item));
    }

    public function test_cancelling_an_in_transit_transfer_returns_stock_to_the_source(): void
    {
        $manager = $this->userWithRole('manager', ['FS']);
        $src = $this->warehouseIn('FS', 'SRC');
        $dst = $this->warehouseIn('UT', 'DST');
        $item = $this->item();
        $this->stock($src, $item, 10);

        $this->actingAs($manager)->post('/modules/inventory/stock-operations', [
            'source_warehouse_id' => $src->id, 'destination_warehouse_id' => $dst->id,
            'items' => [['item_id' => $item->id, 'quantity' => 4]],
        ]);
        $m = StockMovement::firstOrFail();
        $this->actingAs($manager)->post("/modules/inventory/stock-operations/{$m->id}/approve");
        $this->actingAs($manager)->post("/modules/inventory/stock-operations/{$m->id}/ship");
        $this->actingAs($manager)->post("/modules/inventory/stock-operations/{$m->id}/cancel");

        $this->assertSame(10, $this->onHand($src, $item));
        $this->assertSame('cancelled', $m->fresh()->status);
    }

    /** BASELINE branch limit: a branch user cannot adjust another branch's warehouse. */
    public function test_branch_user_cannot_use_a_warehouse_of_another_branch(): void
    {
        $fsManager = $this->userWithRole('manager', ['FS']);
        $utWarehouse = $this->warehouseIn('UT', 'UTW');
        $item = $this->item();
        $this->stock($utWarehouse, $item, 5);

        $this->actingAs($fsManager)->post('/modules/inventory/stock-adjustments', [
            'warehouse_id' => $utWarehouse->id, 'reason' => 'loss',
            'items' => [['item_id' => $item->id, 'quantity_change' => -1]],
        ])->assertSessionHasErrors('warehouse_id');

        $this->assertSame(5, $this->onHand($utWarehouse, $item));
    }

    public function test_stock_summary_only_lists_warehouses_of_the_users_branches(): void
    {
        $fs = $this->warehouseIn('FS', 'FSW');
        $ut = $this->warehouseIn('UT', 'UTW');
        $item = $this->item();
        $this->stock($fs, $item, 3);
        $this->stock($ut, $item, 9);

        $this->actingAs($this->userWithRole('manager', ['FS']))
            ->get('/modules/inventory/stock-summary')
            ->assertInertia(fn ($page) => $page->has('warehouses', 1)->where('rows.data.0.total', 3));
    }

    public function test_serial_numbers_can_only_be_registered_for_serialized_items(): void
    {
        $admin = $this->userWithRole('admin', ['HO']);
        $w = $this->warehouseIn('HO', 'HOW');
        $plain = $this->item('P-1');
        $serialized = $this->item('S-1', ['is_serialized' => true]);

        $this->actingAs($admin)->post('/modules/inventory/serial-numbers', ['item_id' => $plain->id, 'serial_number' => 'A1', 'warehouse_id' => $w->id])
            ->assertSessionHasErrors('item_id');
        $this->actingAs($admin)->post('/modules/inventory/serial-numbers', ['item_id' => $serialized->id, 'serial_number' => 'A1', 'warehouse_id' => $w->id])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, SerialNumber::count());

        $this->actingAs($admin)->post('/modules/inventory/serial-numbers', ['item_id' => $serialized->id, 'serial_number' => 'A1', 'warehouse_id' => $w->id])
            ->assertSessionHasErrors('serial_number');
    }

    /** BASELINE WEAKNESS W6: the requester can approve their own transfer (no separation of duties). */
    public function test_baseline_requester_can_approve_their_own_transfer(): void
    {
        $manager = $this->userWithRole('manager', ['FS']);
        $src = $this->warehouseIn('FS', 'SRC');
        $dst = $this->warehouseIn('UT', 'DST');
        $item = $this->item();
        $this->stock($src, $item, 10);

        $this->actingAs($manager)->post('/modules/inventory/stock-operations', [
            'source_warehouse_id' => $src->id, 'destination_warehouse_id' => $dst->id,
            'items' => [['item_id' => $item->id, 'quantity' => 1]],
        ]);
        $m = StockMovement::firstOrFail();
        $this->actingAs($manager)->post("/modules/inventory/stock-operations/{$m->id}/approve");

        $this->assertSame('approved', $m->fresh()->status);
        $this->assertSame($manager->id, $m->fresh()->approved_by);
    }

    /** BASELINE WEAKNESS W-ledger: quantities are overwritten in place, no movement history exists. */
    public function test_baseline_stock_is_a_mutable_row_without_a_ledger(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('stock_ledger'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('stock_ledger_entries'));
    }
}
