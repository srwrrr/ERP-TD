<?php

namespace Tests\Feature\Improvements;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Permission;
use App\Models\StockLedger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Baseline\BaselineTestCase;

/** Improvement I-2: every stock change is an immutable ledger row, and stock can be proven against it. Fixes W-ledger. */
class StockLedgerTest extends BaselineTestCase
{
    private function sell(int $qty = 3): array
    {
        $user = $this->userWithRole('manager', ['FS']);
        $w = $this->warehouseIn('FS', 'W1');
        $item = $this->item();
        $this->stock($w, $item, 10);
        $customer = Customer::create(['customer_code' => 'C-1', 'name' => 'Buyer', 'status' => 'active']);
        $this->actingAs($user)->post('/modules/sale/direct-invoices', [
            'customer_id' => $customer->id, 'warehouse_id' => $w->id, 'sale_date' => today()->toDateString(),
            'items' => [['item_id' => $item->id, 'quantity' => $qty, 'unit_price' => 1000]],
            'payments' => [['method' => 'cash', 'amount' => $qty * 1000]],
        ])->assertSessionHasNoErrors();

        return [$user, $w, $item, Invoice::firstOrFail()];
    }

    public function test_a_sale_writes_a_ledger_row_pointing_at_the_invoice(): void
    {
        [$user, $w, $item, $invoice] = $this->sell(3);

        $row = StockLedger::where('type', 'sale')->firstOrFail();
        $this->assertSame(-3, $row->delta);
        $this->assertSame(7, $row->balance_after);
        $this->assertSame('Invoice', $row->reference_type);
        $this->assertSame($invoice->id, $row->reference_id);
        $this->assertSame($user->id, $row->user_id);
    }

    public function test_cancelling_the_invoice_adds_a_reversing_entry_instead_of_erasing_history(): void
    {
        [$user, $w, $item, $invoice] = $this->sell(3);

        $this->actingAs($user)->post("/modules/sale/direct-invoices/{$invoice->id}/cancel");

        $this->assertSame(['opening', 'sale', 'sale_cancel'], StockLedger::orderBy('id')->pluck('type')->all());
        $this->assertSame(10, $this->onHand($w, $item));
        $this->assertSame(10, (int) StockLedger::sum('delta'));
    }

    public function test_a_rejected_sale_leaves_no_ledger_row(): void
    {
        [$user, $w, $item] = $this->sell(3);
        $before = StockLedger::count();
        $customer = Customer::firstOrFail();

        $this->actingAs($user)->post('/modules/sale/direct-invoices', [
            'customer_id' => $customer->id, 'warehouse_id' => $w->id, 'sale_date' => today()->toDateString(),
            'items' => [['item_id' => $item->id, 'quantity' => 99, 'unit_price' => 1000]], 'payments' => [['method' => 'cash', 'amount' => 99000]],
        ])->assertSessionHasErrors('items');

        $this->assertSame($before, StockLedger::count());
    }

    /** @return array<string, array{0:string}> */
    public static function forbiddenStatements(): array
    {
        return ['update' => ['update'], 'delete' => ['delete'], 'truncate' => ['truncate']];
    }

    /** @dataProvider forbiddenStatements */
    #[DataProvider('forbiddenStatements')]
    public function test_the_database_refuses_to_change_history(string $how): void
    {
        $this->sell();
        $id = StockLedger::value('id');

        try {
            match ($how) {
                'update' => DB::table('stock_ledger')->where('id', $id)->update(['delta' => 999]),
                'delete' => DB::table('stock_ledger')->where('id', $id)->delete(),
                'truncate' => DB::statement('TRUNCATE stock_ledger'),
            };
            $this->fail("the ledger accepted a {$how}");
        } catch (QueryException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }
    }

    public function test_the_integrity_check_passes_after_normal_activity(): void
    {
        $this->sell();

        $this->assertSame([], StockLedger::discrepancies());
        $this->artisan('stock:verify')->assertSuccessful();
    }

    public function test_tampering_with_the_stock_table_is_detected(): void
    {
        [, $w, $item] = $this->sell();

        DB::table('stocks')->where(['warehouse_id' => $w->id, 'item_id' => $item->id])->update(['quantity' => 500]);

        $problems = StockLedger::discrepancies();
        $this->assertCount(1, $problems);
        $this->assertSame('quantity_mismatch', $problems[0]['problem']);
        $this->assertSame(500, (int) $problems[0]['on_hand']);
        $this->assertSame(7, (int) $problems[0]['ledger_total']);
        $this->artisan('stock:verify')->assertFailed();
    }

    public function test_the_ledger_screen_shows_movements_and_the_integrity_banner(): void
    {
        [$user] = $this->sell();

        $this->actingAs($user)->get('/modules/inventory/stock-ledger')
            ->assertInertia(fn ($p) => $p->has('entries.data', 2)->where('integrity.ok', true));
    }

    public function test_the_ledger_screen_only_shows_my_branches_and_needs_permission(): void
    {
        $this->sell();
        $utW = $this->warehouseIn('UT', 'W2');
        $this->stock($utW, $this->item('T-2'), 4);

        $this->actingAs($this->userWithRole('manager', ['UT']))->get('/modules/inventory/stock-ledger')
            ->assertInertia(fn ($p) => $p->has('entries.data', 1));
        $this->actingAs($this->userWithRole('cashier', ['FS']))->get('/modules/inventory/stock-ledger')->assertForbidden();
    }

    public function test_the_ledger_has_only_a_view_permission(): void
    {
        $this->assertSame(['inventory.stock-ledger.view'], Permission::where('slug', 'like', 'inventory.stock-ledger.%')->pluck('slug')->all());
    }
}
