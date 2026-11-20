<?php

namespace Database\Seeders;

use App\Models\AttributeSet;
use App\Models\Brand;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Item;
use App\Models\SerialNumber;
use App\Models\SpecificationTemplate;
use App\Models\Stock;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Synthetic tech-retail catalog and stock. All names are fictional. */
class CatalogInventorySeeder extends Seeder
{
    public function run(): void
    {
        mt_srand(20261115); // deterministic demo data

        $brands = collect(['Voltedge', 'KeyForge', 'Pulsar Labs', 'Nimbus', 'Gridline', 'Orbitek', 'Zenware', 'Hexa Gear',
            'Lumio', 'Stratos', 'Quanta', 'Driftwave'])
            ->map(fn ($n) => Brand::updateOrCreate(['slug' => Str::slug($n)], ['name' => $n]));

        $cats = [];
        foreach ([
            'Keyboard' => ['Mechanical Keyboard', 'Membrane Keyboard'],
            'Mouse' => ['Gaming Mouse', 'Office Mouse'],
            'Headphone' => ['Wireless Headset', 'Wired Headset'],
            'Storage' => ['Internal SSD', 'Portable SSD'],
            'Networking' => ['Router', 'Access Point'],
            'Accessories' => ['Mousepad', 'Cable', 'Keycaps'],
        ] as $parent => $children) {
            $p = Category::updateOrCreate(['slug' => Str::slug($parent)], ['name' => $parent]);
            foreach ($children as $c) {
                $cats[$c] = Category::updateOrCreate(['slug' => Str::slug($c)], ['name' => $c, 'parent_id' => $p->id]);
            }
        }

        $this->seedAttributesAndSpecTemplates();

        $templates = [
            // category => [name pattern, price range, serialized, variant options]
            'Mechanical Keyboard' => ['TKL Mechanical Keyboard', [4500, 14000], true, ['Black / Red switch', 'White / Brown switch', 'Black / Blue switch']],
            'Membrane Keyboard' => ['Slim Membrane Keyboard', [900, 2800], false, ['Black', 'White']],
            'Gaming Mouse' => ['Wireless Gaming Mouse', [2200, 9500], true, ['Black', 'White', 'Pink']],
            'Office Mouse' => ['Ergonomic Office Mouse', [700, 2400], false, ['Graphite', 'Silver']],
            'Wireless Headset' => ['Tri-mode Wireless Headset', [3800, 13000], true, ['Black', 'Navy']],
            'Wired Headset' => ['Stereo Wired Headset', [1200, 4800], false, ['Black', 'Red']],
            'Internal SSD' => ['NVMe Internal SSD', [3200, 16000], true, ['500GB', '1TB', '2TB']],
            'Portable SSD' => ['Pocket Portable SSD', [4800, 15000], true, ['500GB', '1TB']],
            'Router' => ['Dual-band WiFi Router', [2500, 11000], true, ['AX1800', 'AX3000']],
            'Access Point' => ['Ceiling Access Point', [3500, 9000], false, ['Standard']],
            'Mousepad' => ['Control Mousepad', [450, 2200], false, ['Medium', 'Large', 'XL']],
            'Cable' => ['Braided USB-C Cable', [250, 1100], false, ['1m', '2m']],
            'Keycaps' => ['PBT Keycap Set', [1500, 4800], false, ['Dark theme', 'Light theme']],
        ];

        $warehouses = collect();
        foreach ([['HO-MAIN', 'Main Warehouse', 'HO'], ['FS-STORE', 'Flagship Showroom', 'FS'], ['UT-STORE', 'Uttara Store', 'UT']] as $i => [$code, $name, $branchCode]) {
            $warehouses->push(Warehouse::updateOrCreate(['code' => $code], [
                'name' => $name, 'branch_id' => Branch::where('code', $branchCode)->value('id'),
                'city' => 'Dhaka', 'is_default' => $i === 0,
            ]));
        }

        $n = 0;
        foreach ($templates as $catName => [$pattern, [$min, $max], $serialized, $options]) {
            foreach ($brands->random(4) as $brand) {
                $n++;
                $name = "{$brand->name} ".str_replace(['TKL ', 'Pocket ', 'Ceiling '], '', $pattern).' '.chr(64 + (($n % 9) + 1)).(100 + $n);
                $price = round(mt_rand($min, $max) / 50) * 50;
                $hasVariants = count($options) > 1;

                $item = Item::updateOrCreate(['sku' => 'SKU-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT)], [
                    'name' => $name, 'slug' => Str::slug($name).'-'.$n,
                    'barcode' => '88'.str_pad((string) (1000000000 + $n), 11, '0', STR_PAD_LEFT),
                    'brand_id' => $brand->id, 'selling_price' => $price,
                    'purchasing_price' => round($price * 0.72 / 10) * 10,
                    'has_variants' => $hasVariants, 'is_serialized' => $serialized,
                    'available_in_ecommerce' => $n % 3 !== 0, 'reorder_level' => mt_rand(2, 8),
                ]);
                $item->categories()->sync([$cats[$catName]->id]);

                $variants = $hasVariants
                    ? collect($options)->map(fn ($opt, $vi) => $item->variants()->updateOrCreate(
                        ['sku' => $item->sku.'-V'.($vi + 1)],
                        ['name' => $opt, 'barcode' => '89'.str_pad((string) ($n * 10 + $vi), 11, '0', STR_PAD_LEFT)],
                    ))
                    : collect([null]);

                foreach ($variants as $variant) {
                    foreach ($warehouses as $w) {
                        $qty = mt_rand(0, 100) < 15 ? 0 : mt_rand(1, $w->is_default ? 40 : 12);
                        $exists = Stock::where(['warehouse_id' => $w->id, 'item_id' => $item->id, 'item_variant_id' => $variant?->id])->exists();
                        if (! $exists && $qty > 0) {
                            app(\App\Services\StockService::class)->change($w->id, $item->id, $variant?->id, $qty, 'opening');
                        }

                        if ($serialized) {
                            for ($s = 1; $s <= min($qty, 5); $s++) {
                                SerialNumber::updateOrCreate(
                                    ['item_id' => $item->id, 'serial_number' => sprintf('%s%s%02d%03d', Str::upper(Str::substr($brand->name, 0, 2)), $w->id, ($variant?->id ?? 0) % 100, $s + $n)],
                                    [
                                        'item_variant_id' => $variant?->id, 'warehouse_id' => $w->id, 'cost' => $item->purchasing_price,
                                        'purchase_date' => now()->subDays(mt_rand(10, 200)),
                                        'warranty_expiry' => now()->addDays(mt_rand(100, 700)),
                                    ],
                                );
                            }
                        }
                    }
                }
            }
        }
    }

    /** A few attribute sets and specification templates, so those screens have something to show. */
    private function seedAttributesAndSpecTemplates(): void
    {
        foreach ([
            ['Color', 'color', true, ['Black', 'White', 'Gray', 'Pink', 'Navy']],
            ['Switch Type', 'switch_type', false, ['Red (linear)', 'Brown (tactile)', 'Blue (clicky)']],
            ['Connection', 'connection', false, ['Wired', '2.4 GHz wireless', 'Bluetooth', 'Tri-mode']],
            ['Capacity', 'capacity', false, ['256GB', '500GB', '1TB', '2TB']],
            ['DPI', 'dpi', false, ['8,000', '16,000', '26,000']],
        ] as [$name, $code, $required, $values]) {
            $set = AttributeSet::updateOrCreate(['code' => $code], ['name' => $name, 'is_required' => $required]);
            $set->values()->delete();
            foreach ($values as $i => $v) {
                $set->values()->create(['value' => $v, 'position' => $i]);
            }
        }

        foreach ([
            'Keyboard' => ['Every keyboard lists the same specs', [
                ['General', 'Layout'], ['General', 'Form factor'], ['Switches', 'Switch type'], ['Switches', 'Hot-swappable'],
                ['Connectivity', 'Connection'], ['Connectivity', 'Battery'], ['Physical', 'Weight'], ['Physical', 'Dimensions'],
            ]],
            'Mouse' => ['Gaming and office mice', [
                ['Sensor', 'Sensor'], ['Sensor', 'Max DPI'], ['Sensor', 'Polling rate'], ['Connectivity', 'Connection'],
                ['Physical', 'Buttons'], ['Physical', 'Weight'],
            ]],
            'Headphone' => [null, [
                ['Audio', 'Driver size'], ['Audio', 'Frequency response'], ['Connectivity', 'Connection'], ['Connectivity', 'Battery life'],
                ['Microphone', 'Microphone type'], ['Physical', 'Weight'],
            ]],
            'Storage' => ['Internal and portable SSDs', [
                ['General', 'Capacity'], ['General', 'Interface'], ['Performance', 'Read speed'], ['Performance', 'Write speed'],
                ['Reliability', 'TBW'], ['Reliability', 'Warranty'],
            ]],
        ] as $name => [$description, $rows]) {
            $template = SpecificationTemplate::updateOrCreate(['name' => $name], ['description' => $description]);
            $template->rows()->delete();
            foreach ($rows as $i => [$group, $label]) {
                $template->rows()->create(['group' => $group, 'label' => $label, 'position' => $i]);
            }
        }
    }
}
