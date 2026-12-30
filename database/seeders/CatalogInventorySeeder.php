<?php

namespace Database\Seeders;

use App\Models\AttributeSet;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Item;
use App\Models\SerialNumber;
use App\Models\SpecificationTemplate;
use App\Models\Stock;
use App\Models\Warehouse;
use App\Services\StockService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Demo tech-retail catalog and stock. Brand names are real (taken from the shop's site); products, models and prices are invented. */
class CatalogInventorySeeder extends Seeder
{
    public function run(): void
    {
        mt_srand(20261115); // deterministic demo data

        // Brand names as listed on the shop's website (names only; the products, models and prices below are invented).
        // "T WOLF" and "T-Wolf" appear separately on the site; they are the same brand, so one is kept.
        $brands = collect([
            '8BitDo', 'A4TECH', 'Ajazz', 'Akko', 'Asus', 'ATK', 'Attack Shark', 'Aula', 'Capturer', 'Dareu', 'Durgod', 'DUSTSILVER',
            'E-YOOSO', 'EWEADN', 'Fantech', 'GANSS', 'GravaStar', 'Hexgears', 'Inphic', 'Jedel', 'Keychron', 'Lemokey', 'Leobog',
            'LingBao', 'Logitech', 'Madlions', 'MageGee', 'MCHOSE', 'MonsGeek', 'Onikuma', 'PC Power', 'Razer', 'Royal AXE',
            'Royal Kludge', 'Steelseries', 'T-Wolf', 'Thunderobot', 'VGN', 'Weikav', 'Xinmeng', 'YUNZII', 'Zifriend',
        ])->mapWithKeys(fn ($n) => [$n => Brand::updateOrCreate(['slug' => Str::slug($n)], ['name' => $n, 'is_active' => true])]);

        // Which brands plausibly make what, so a keyboard brand never sells a router. Four are picked per category.
        $pools = [
            'Gaming Mouse' => ['Attack Shark', 'ATK', 'Razer', 'Logitech', 'Fantech', 'Dareu', 'MCHOSE', 'Ajazz', 'VGN', 'Steelseries', 'GravaStar', 'Thunderobot'],
            'Office Mouse' => ['A4TECH', 'Logitech', 'Inphic', 'Jedel', 'Xinmeng', 'Asus', 'PC Power', 'Zifriend'],
            'Wireless Headset' => ['Onikuma', 'Razer', 'Steelseries', 'Fantech', 'GravaStar', 'Logitech', 'Asus', 'Aula', 'Dareu'],
            'Wired Headset' => ['Onikuma', 'A4TECH', 'Fantech', 'Steelseries', 'Razer', 'Asus', 'Aula', 'EWEADN'],
            'Wireless Gamepad' => ['8BitDo', 'GravaStar', 'Razer', 'Steelseries', 'Logitech', 'Thunderobot', 'Asus'],
            'Wired Gamepad' => ['8BitDo', 'Razer', 'Fantech', 'Dareu', 'GANSS', 'Steelseries', 'LingBao'],
            'Switches' => ['Akko', 'Keychron', 'Ajazz', 'Royal Kludge', 'MonsGeek', 'Leobog', 'Weikav', 'YUNZII'],
            'Mousepad' => ['Attack Shark', 'Fantech', 'Razer', 'Steelseries', 'Akko', 'Dareu', 'Onikuma', 'MCHOSE', 'Royal AXE'],
            'Cable' => ['Akko', 'Keychron', 'Ajazz', 'Royal Kludge', 'Inphic', 'Logitech', 'PC Power', 'Jedel'],
            'Keycaps' => ['Akko', 'Keychron', 'Ajazz', 'Royal Kludge', 'MonsGeek', 'Weikav', 'Leobog', 'YUNZII', 'DUSTSILVER'],
        ];

        // Real keyboards and mice from the shop's category pages: [brand, listed name, price in Tk, regular price when it was shown struck through].
        // Copied by hand from the public storefront; names cut off on the page were completed minimally with "Keyboard".
        $real = [
            'Mechanical Keyboard' => [
                ['8BitDo', '8BitDo Retro 108 Tri-Mode Mechanical Keyboard', 11000],
                ['8BitDo', '8BitDo Retro Mechanical Keyboard - C64 Edition', 9800],
                ['Akko', 'Akko 5087 V3 Tri-Mode Mechanical Keyboard', 4200],
                ['Akko', 'Akko 5087 V3 HE Wired Magnetic Keyboard', 4500],
                ['Asus', 'ASUS ROG Strix Flare II NX Red Switch Gaming Keyboard', 19500],
                ['Asus', 'ASUS ROG Azoth Extreme NX M702 Gaming Keyboard', 63500],
            ],
            'Compact Keyboard' => [
                ['Akko', 'Akko 5075 V3 HE Wired Magnetic Keyboard', 6500],
                ['Asus', 'ASUS ROG Azoth X M704 RGB Tri Mode Gaming Keyboard', 38000],
                ['Asus', 'ASUS ROG Falchion Ace 75 HE 8K HFX V2 Wired Keyboard', 20400, 29800],
                ['ATK', 'ATK 68 RX Esports Hall Effect Keyboard', 7999],
            ],
            'Gaming Mouse' => [
                ['A4TECH', 'A4TECH Bloody R73 Pro Dual Mode Wireless Gaming Mouse', 5000],
                ['Ajazz', 'AJAZZ AJ179 Pro 8KHz Tri-Mode Gaming Mouse', 4500],
                ['Asus', 'ASUS ROG Keris II Origin P722-B Wireless Gaming Mouse', 18500],
                ['ATK', 'ATK Blazing Sky F1 V2 Ultra Max 2.0 Gaming Mouse', 5599],
            ],
            'Office Mouse' => [
                ['A4TECH', 'A4TECH N-530 Illuminate USB Wired Mouse', 650],
                ['A4TECH', 'A4TECH OP-620D 2X Click Wired Optical Mouse', 500],
                ['Ajazz', 'AJAZZ NJ01 Wired Optical Office Mouse', 350],
                ['Ajazz', 'AJAZZ I300 Dual Mode Ergonomic Mouse', 1200],
            ],
            'Membrane Keyboard' => [
                ['A4TECH', 'A4TECH Fstyler FBK25 Multimode Wireless Keyboard', 1899],
                ['A4TECH', 'A4TECH Fstyler FBK27C Rechargeable Full-Size Keyboard', 2200],
            ],
        ];

        $cats = [];
        foreach ([
            'Keyboard' => ['Mechanical Keyboard', 'Compact Keyboard', 'Membrane Keyboard'],
            'Mouse' => ['Gaming Mouse', 'Office Mouse'],
            'Headphone' => ['Wireless Headset', 'Wired Headset'],
            'Gamepad' => ['Wireless Gamepad', 'Wired Gamepad'],
            'Accessories' => ['Mousepad', 'Cable', 'Keycaps', 'Switches'],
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
            'Compact Keyboard' => ['65% Compact Keyboard', [3500, 9500], true, ['Black', 'White']],
            'Wireless Gamepad' => ['Wireless Gamepad', [2200, 9000], true, ['Black', 'White']],
            'Wired Gamepad' => ['Wired Gamepad', [1200, 4000], false, ['Black']],
            'Switches' => ['Mechanical Switch Set', [900, 3200], false, ['Linear', 'Tactile']],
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
            $picks = isset($real[$catName])
                ? collect($real[$catName])->map(fn ($r) => ['brand' => $brands[$r[0]], 'name' => $r[1], 'price' => $r[2], 'regular' => $r[3] ?? null])
                : $brands->only($pools[$catName])->shuffle(crc32($catName))->take(4)
                    ->map(fn ($b) => ['brand' => $b, 'name' => null, 'price' => null, 'regular' => null]);

            foreach ($picks as $pick) {
                $brand = $pick['brand'];
                $n++;
                $name = $pick['name'] ?? "{$brand->name} ".str_replace(['TKL ', 'Pocket ', 'Ceiling '], '', $pattern).' '.chr(64 + (($n % 9) + 1)).(100 + $n);
                $price = $pick['price'] ?? round(mt_rand($min, $max) / 50) * 50;
                $hasVariants = count($options) > 1;

                $item = Item::updateOrCreate(['sku' => 'SKU-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT)], [
                    'name' => $name, 'slug' => Str::slug($name).'-'.$n,
                    'barcode' => '88'.str_pad((string) (1000000000 + $n), 11, '0', STR_PAD_LEFT),
                    'brand_id' => $brand->id, 'selling_price' => $price, 'regular_price' => $pick['regular'],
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
                            app(StockService::class)->change($w->id, $item->id, $variant?->id, $qty, 'opening');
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
