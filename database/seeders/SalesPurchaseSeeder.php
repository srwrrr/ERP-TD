<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Counter;
use App\Models\Customer;
use App\Models\CustomerType;
use App\Models\Item;
use App\Models\Outlet;
use App\Models\PosSession;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InvoiceService;
use App\Services\ReceivingService;
use App\Services\StockService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Synthetic customers, suppliers, outlets and a few weeks of sales and purchases, created through the real services. */
class SalesPurchaseSeeder extends Seeder
{
    public function run(): void
    {
        mt_srand(20261116);

        $types = collect(['Retail', 'Wholesale', 'Corporate', 'Reviewer', 'Website'])
            ->map(fn ($n) => CustomerType::updateOrCreate(['slug' => Str::slug($n)], ['name' => $n]));

        Customer::updateOrCreate(['is_walk_in' => true], ['customer_code' => 'CUS-WALKIN', 'name' => 'Walk-in customer', 'status' => 'active']);

        $first = ['Arif', 'Nadia', 'Tanvir', 'Sadia', 'Rafi', 'Mim', 'Sakib', 'Farhana', 'Imran', 'Lamia', 'Nabil', 'Tasnim', 'Rakib', 'Shila', 'Zubayer'];
        $last = ['Rahman', 'Hossain', 'Akter', 'Chowdhury', 'Islam', 'Khan', 'Ahmed', 'Sultana', 'Karim', 'Mia'];
        $customers = collect();
        for ($i = 1; $i <= 40; $i++) {
            $type = $types[$i % 5];
            $phone = '01'.mt_rand(3, 9).str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT);
            $customers->push(Customer::updateOrCreate(['customer_code' => sprintf('CUS-%05d', $i)], [
                'customer_type_id' => $type->id, 'name' => $first[$i % 15].' '.$last[$i % 10], 'phone' => $phone,
                'phone_normalized' => Customer::normalizePhone($phone), 'email' => Str::lower($first[$i % 15]).$i.'@example.test',
                'address' => 'Dhaka', 'credit_limit' => in_array($type->slug, ['wholesale', 'corporate'], true) ? 200000 : 0,
            ]));
        }

        $suppliers = collect(['Orbit Imports Ltd', 'Pixel Trade Co', 'Global Peripherals', 'Nova Components', 'Keystone Distribution', 'Apex Tech Supply'])
            ->map(fn ($n, $i) => Supplier::updateOrCreate(['supplier_code' => sprintf('SUP-%04d', $i + 1)], [
                'name' => $n, 'country' => $i < 3 ? 'China' : 'Bangladesh', 'phone' => '0171'.mt_rand(1000000, 9999999), 'email' => 'sales'.($i + 1).'@supplier.test',
            ]));

        // Outlets and counters for the two stores.
        $outlets = [];
        foreach ([['FS-OUT', 'Flagship Showroom', 'FS', 'FS-STORE'], ['UT-OUT', 'Uttara Store', 'UT', 'UT-STORE']] as [$code, $name, $branch, $wh]) {
            $outlet = Outlet::updateOrCreate(['code' => $code], [
                'name' => $name, 'branch_id' => Branch::where('code', $branch)->value('id'), 'warehouse_id' => Warehouse::where('code', $wh)->value('id'),
            ]);
            foreach ([['C1', 'Counter 1'], ['C2', 'Counter 2']] as [$cc, $cn]) {
                Counter::updateOrCreate(['outlet_id' => $outlet->id, 'code' => $cc], ['name' => $cn]);
            }
            $outlets[$code] = $outlet;
        }

        $admin = User::where('email', 'admin@demo.test')->firstOrFail();
        $buyer = User::where('email', 'purchasing@demo.test')->firstOrFail();
        $items = Item::with('variants')->where('status', 'active')->get();
        $stock = app(StockService::class);
        $invoices = app(InvoiceService::class);
        $receiving = app(ReceivingService::class);
        $main = Warehouse::where('code', 'HO-MAIN')->firstOrFail();

        // A few received purchase orders and two still waiting.
        foreach (range(1, 6) as $n) {
            $lines = $items->random(3)->map(function (Item $i) {
                $v = $i->variants->first();

                return ['item_id' => $i->id, 'item_variant_id' => $v?->id, 'quantity' => mt_rand(5, 20), 'unit_cost' => (float) $i->purchasing_price];
            })->all();

            $po = PurchaseOrder::create([
                'order_number' => StockService::reference('PO', 'purchase_orders'), 'supplier_id' => $suppliers->random()->id,
                'warehouse_id' => $main->id, 'order_date' => now()->subDays(30 - $n * 4), 'expected_date' => now()->subDays(25 - $n * 4),
                'total' => collect($lines)->sum(fn ($l) => $l['quantity'] * $l['unit_cost']), 'created_by' => $buyer->id,
            ]);
            $po->items()->createMany($lines);

            if ($n <= 5) {
                $po->update(['status' => 'approved', 'approved_by' => $admin->id, 'approved_at' => now()->subDays(29 - $n * 4)]);
            }
            if ($n <= 3) {
                $receiving->receive($po->fresh(), $buyer, $po->items->map(fn ($l) => ['purchase_order_item_id' => $l->id, 'quantity' => $l->quantity])->all(), 'CH-'.mt_rand(1000, 9999));
            }
        }

        // Direct invoices from the stores over the last two weeks, some on credit.
        $stores = Warehouse::whereIn('code', ['FS-STORE', 'UT-STORE'])->get();
        foreach (range(1, 30) as $n) {
            $wh = $stores->random();
            $cust = $customers->random();
            $pick = $items->random(mt_rand(1, 3))->map(function (Item $i) use ($wh, $stock) {
                $v = $i->variants->first();
                $have = $stock->available($wh->id, $i->id, $v?->id);

                return $have > 0 ? ['item_id' => $i->id, 'item_variant_id' => $v?->id, 'quantity' => min($have, mt_rand(1, 2)), 'unit_price' => (float) ($v?->selling_price ?? $i->selling_price)] : null;
            })->filter()->values()->all();
            if (! $pick) {
                continue;
            }
            $total = collect($pick)->sum(fn ($l) => $l['quantity'] * $l['unit_price']);
            $onCredit = $cust->credit_limit > 0 && $n % 4 === 0;

            $invoices->create($admin, [
                'customer_id' => $cust->id, 'warehouse_id' => $wh->id, 'branch_id' => $wh->branch_id, 'sale_date' => now()->subDays(mt_rand(0, 14))->toDateString(),
                'items' => $pick, 'payments' => [['method' => ['cash', 'card', 'mobile'][$n % 3], 'amount' => $onCredit ? round($total * 0.4, 2) : $total]],
            ]);
        }

        // One closed POS session with a handful of walk-in sales.
        $counter = Counter::where('outlet_id', $outlets['FS-OUT']->id)->where('code', 'C1')->firstOrFail();
        $cashier = User::where('email', 'cashier.fs@demo.test')->firstOrFail();
        $session = PosSession::create([
            'session_number' => StockService::reference('SES', 'pos_sessions'), 'counter_id' => $counter->id, 'user_id' => $cashier->id,
            'opening_cash' => 5000, 'opened_at' => now()->subDay()->setTime(10, 0),
        ]);
        $walkIn = Customer::where('is_walk_in', true)->firstOrFail();
        $fsWh = $outlets['FS-OUT']->warehouse_id;
        $cash = 0;
        foreach ($items->shuffle()->take(6) as $i) {
            $v = $i->variants->first();
            if ($stock->available($fsWh, $i->id, $v?->id) < 1) {
                continue;
            }
            $price = (float) ($v?->selling_price ?? $i->selling_price);
            $inv = $invoices->create($cashier, [
                'customer_id' => $walkIn->id, 'warehouse_id' => $fsWh, 'branch_id' => $outlets['FS-OUT']->branch_id, 'source' => 'pos', 'pos_session_id' => $session->id,
                'items' => [['item_id' => $i->id, 'item_variant_id' => $v?->id, 'quantity' => 1, 'unit_price' => $price]], 'payments' => [['method' => 'cash', 'amount' => $price]],
            ]);
            $cash += (float) $inv->grand_total;
        }
        $session->update([
            'status' => 'closed', 'closed_at' => now()->subDay()->setTime(19, 0), 'expected_cash' => 5000 + $cash,
            'closing_cash' => 5000 + $cash - 50, 'variance' => -50, 'close_notes' => 'Short by 50 (demo variance)',
        ]);
    }
}
