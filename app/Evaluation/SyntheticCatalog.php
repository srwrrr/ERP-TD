<?php

namespace App\Evaluation;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Item;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Builds a synthetic, messy catalogue with KNOWN defects (ground truth) for the Item Quality evaluation.
 * The CQARS equivalent is bin/generate_sample.php.
 *
 *  - Clean items are built to pass every default rule (QualityRuleSeeder).
 *  - Defects are planted on a share of items. Each defect type lists the rule(s) a correct checker must raise. Some
 *    defects really do break two rules (a ৳0 price is also below the purchase price), and those are listed too.
 *  - Decoys are valid items that look suspicious. A correct checker must NOT flag them; they measure false alarms.
 *
 * Everything is driven by one seed, so the same arguments always give the same catalogue. All names are made up.
 */
class SyntheticCatalog
{
    /** Defect type => [rule(s) that must fire, Sors weakness it reproduces]. */
    public const DEFECTS = [
        'zero_price' => [['Selling price above zero', 'Not sold below purchase price'], 'IQ-2'],
        'sale_above_regular' => [['Selling price not above regular price'], 'IQ-3'],
        'below_cost' => [['Not sold below purchase price'], '-'],
        'no_category' => [['Has a category'], '-'],
        'no_brand' => [['Has a brand'], 'IQ-7'],
        'no_short_description' => [['Short description'], 'IQ-1'],
        'no_description' => [['Full description'], 'IQ-1'],
        'thin_description' => [['Full description length (house style)'], 'IQ-9'],
        'short_name' => [['Name length (house style)'], 'IQ-9'],
        'long_name' => [['Name length (house style)'], 'IQ-9'],
        'few_key_features' => [['Key features (house style)'], 'IQ-9'],
        'no_image' => [['At least one image'], 'IQ-4'],
        'missing_alt_text' => [['Images have alt text'], 'IQ-4'],
        'no_weight' => [['Shipping weight'], 'IQ-4'],
        'empty_spec_row' => [['Specifications filled in'], 'IQ-10'],
        'long_meta_title' => [['Meta title length'], '-'],
        'duplicate' => [['Possible duplicate'], 'IQ-5'],
    ];

    /**
     * Blind spots: real catalogue problems that NO default rule is designed to catch. Each is planted alone on an
     * otherwise clean item, and "detected" means any issue at all was raised on it. They show where the rule set stops.
     */
    public const BLIND_SPOTS = [
        'placeholder_text' => 'Description is filler ("To be updated…") but long enough to pass the length rules',
        'wrong_category' => 'Item filed under another product\'s category',
        'meaningless_alt_text' => 'Image alt text is a file name ("IMG_0412"), not a description',
        'cross_brand_duplicate' => 'Same product listed again under a different brand, with a typo in the name',
    ];

    /** Defects that change the same field; at most one per item. */
    private const FIELD_GROUP = [
        'zero_price' => 'price', 'sale_above_regular' => 'price', 'below_cost' => 'price',
        'no_description' => 'description', 'thin_description' => 'description',
        'short_name' => 'name', 'long_name' => 'name', 'duplicate' => 'name',
        'no_image' => 'images', 'missing_alt_text' => 'images',
    ];

    /** Decoy type => why it looks suspicious but is valid. */
    public const DECOYS = [
        'model_sibling' => 'Same name as another item except the model number (a different product)',
        'price_equals_regular' => 'Selling price exactly equal to the regular price',
        'offline_minimal' => 'Not for the website, so it has no descriptions, images, weight or specs',
        'html_description' => 'Description written with HTML tags',
        'name_exactly_50' => 'Name exactly at the 50-character house-style minimum',
    ];

    private const PRODUCTS = [
        ['Wireless Gaming Mouse', 'Mice', [['Sensor', 'Max DPI', '26000'], ['Connectivity', 'Wireless', '2.4 GHz'], ['Body', 'Weight', '63 g'], ['Power', 'Battery', '90 h']]],
        ['Mechanical Keyboard', 'Keyboards', [['Switches', 'Switch type', 'Linear'], ['Layout', 'Size', '75%'], ['Body', 'Case', 'Aluminium'], ['Connectivity', 'Modes', 'Tri-mode']]],
        ['Noise Cancelling Headset', 'Headsets', [['Audio', 'Driver', '50 mm'], ['Audio', 'ANC', 'Hybrid'], ['Power', 'Battery', '40 h'], ['Body', 'Weight', '250 g']]],
        ['Portable NVMe SSD', 'Storage', [['Storage', 'Capacity', '1 TB'], ['Speed', 'Read', '1050 MB/s'], ['Interface', 'Port', 'USB-C'], ['Body', 'Weight', '58 g']]],
        ['Dual Band WiFi Router', 'Networking', [['Wireless', 'Standard', 'Wi-Fi 6'], ['Wireless', 'Bands', '2.4/5 GHz'], ['Ports', 'LAN', '4 x 1 Gbps'], ['Power', 'Adapter', '12 V']]],
    ];

    private const BRANDS = ['Corvex', 'Altira', 'Nexora', 'Brivo', 'Kestrel', 'Solvane'];

    private const DESCRIPTORS = ['Pro', 'Ultra Light', 'with RGB Lighting', 'Low Latency', 'Compact', 'Hot Swappable', 'Fast Charging', 'Dual Mode', 'Ergonomic', 'Silent'];

    private const WORDS = ['reliable', 'everyday', 'performance', 'design', 'comfort', 'build', 'quality', 'setup', 'warranty', 'support',
        'durable', 'materials', 'tested', 'office', 'gaming', 'travel', 'simple', 'controls', 'clear', 'value'];

    private Randomizer $rand;

    /** @var list<array{sku: string, rule: string, defect: string}> */
    public array $groundTruth = [];

    /** @var array<string, list<string>> sku => planted defect types */
    public array $plantedBySku = [];

    /** @var array<string, string> sku => decoy type */
    public array $decoys = [];

    /** @var array<string, string> sku => blind-spot type */
    public array $blindSpots = [];

    /** @var list<string> */
    public array $skus = [];

    public function __construct(private int $seed) {}

    /** Create the catalogue. $items clean-or-defective items; extra duplicate/decoy items come on top. */
    public function build(int $items, float $defectRate, float $decoyRate, float $blindRate = 0.0): void
    {
        $this->rand = new Randomizer(new Mt19937($this->seed));
        $brands = collect(self::BRANDS)->mapWithKeys(fn ($b) => [$b => Brand::create(['name' => "{$b} (eval)", 'slug' => 'eval-'.strtolower($b), 'is_active' => true])->id]);
        $categories = collect(self::PRODUCTS)->mapWithKeys(fn ($p) => [$p[1] => Category::create(['name' => "{$p[1]} (eval)", 'slug' => 'eval-'.strtolower($p[1]), 'is_active' => true])->id]);
        $defectTypes = array_keys(self::DEFECTS);
        $created = [];

        for ($n = 1; $n <= $items; $n++) {
            $brand = self::BRANDS[$this->rand->getInt(0, count(self::BRANDS) - 1)];
            $product = self::PRODUCTS[$this->rand->getInt(0, count(self::PRODUCTS) - 1)];
            $spec = $this->cleanSpec($n, $brand, $product, $brands[$brand], $categories[$product[1]]);

            $planted = [];
            $roll = $this->rand->nextFloat();
            if ($roll < $defectRate) {
                // One defect, sometimes two of different kinds (real catalogues rarely have exactly one problem).
                $count = $this->rand->nextFloat() < 0.3 ? 2 : 1;
                $planted = [];
                foreach ($this->rand->shuffleArray($defectTypes) as $candidate) {
                    // Two defects on the same field would overwrite each other and corrupt the ground truth.
                    if (count($planted) < $count && ! array_intersect(array_map(fn ($p) => self::FIELD_GROUP[$p] ?? $p, $planted), [self::FIELD_GROUP[$candidate] ?? $candidate])) {
                        $planted[] = $candidate;
                    }
                }
                // A duplicate is matched within its brand, so it is never combined with a missing brand.
                if (in_array('duplicate', $planted, true) && in_array('no_brand', $planted, true)) {
                    $planted = ['duplicate'];
                }
            } elseif ($roll < $defectRate + $decoyRate) {
                $decoy = $this->rand->shuffleArray(array_keys(self::DECOYS))[0];
                $spec = $this->applyDecoy($decoy, $spec, $created);
                $this->decoys[$spec['attrs']['sku']] = $decoy;
            } elseif ($roll < $defectRate + $decoyRate + $blindRate) {
                $blind = $this->rand->shuffleArray(array_keys(self::BLIND_SPOTS))[0];
                $this->blindSpots[$spec['attrs']['sku']] = $blind;
                if ($blind === 'cross_brand_duplicate') {
                    $copy = $this->duplicateOf($spec, true);
                    $others = array_values(array_diff(self::BRANDS, [$spec['brand']]));
                    $copy['attrs']['brand_id'] = $brands[$others[$this->rand->getInt(0, count($others) - 1)]];
                    $this->create($copy);
                    $this->blindSpots[$copy['attrs']['sku']] = $blind;
                } else {
                    $spec = $this->applyBlindSpot($blind, $spec, $categories->all());
                }
            }

            foreach ($planted as $defect) {
                if ($defect !== 'duplicate') {
                    $spec = $this->applyDefect($defect, $spec);
                }
            }
            $item = $this->create($spec);
            $created[] = $spec + ['id' => $item->id];
            $this->plant($spec['attrs']['sku'], array_values(array_diff($planted, ['duplicate'])));

            if (in_array('duplicate', $planted, true)) {
                $copy = $this->duplicateOf($spec);
                $this->create($copy);
                $this->plant($spec['attrs']['sku'], ['duplicate']);
                // The copy is a full second listing, so it also carries the original's other defects.
                $this->plant($copy['attrs']['sku'], $planted);
            }
        }
    }

    private function plant(string $sku, array $defects): void
    {
        foreach ($defects as $defect) {
            $this->plantedBySku[$sku][] = $defect;
            foreach (self::DEFECTS[$defect][0] as $rule) {
                $this->groundTruth[] = ['sku' => $sku, 'rule' => $rule, 'defect' => $defect];
            }
        }
    }

    private function cleanSpec(int $n, string $brand, array $product, int $brandId, int $categoryId): array
    {
        $model = 'EV'.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
        $price = $this->rand->getInt(8, 120) * 100;

        return [
            'attrs' => [
                'name' => $this->name($brand, $product[0], $model),
                'sku' => "EVAL-{$n}", 'slug' => "eval-{$n}", 'type' => 'standard', 'status' => 'active', 'unit' => 'pcs',
                'brand_id' => $brandId, 'selling_price' => $price, 'regular_price' => $price + $this->rand->getInt(0, 10) * 100,
                'purchasing_price' => (int) round($price * 0.7), 'reorder_level' => 2, 'available_in_ecommerce' => true,
                'weight_kg' => $this->rand->getInt(5, 200) / 100,
                'short_description' => $this->sentence(20),
                'description' => $this->sentence(70),
                'key_features' => [$this->sentence(5), $this->sentence(5), $this->sentence(5), $this->sentence(5)],
                'meta_title' => mb_substr("{$brand} {$product[0]} {$model}", 0, 60),
                'meta_description' => mb_substr($this->sentence(14), 0, 150),
            ],
            'brand' => $brand, 'product' => $product[0], 'model' => $model,
            'category_id' => $categoryId,
            'images' => [['alt' => "{$brand} {$product[0]} front"], ['alt' => "{$brand} {$product[0]} side"]],
            'specs' => array_map(fn ($s) => ['group' => $s[0], 'label' => $s[1], 'value' => $s[2]], $product[2]),
        ];
    }

    /** A name of 50–60 characters (house style), unique through the model code. */
    private function name(string $brand, string $product, string $model): string
    {
        $name = "{$brand} {$product}";
        foreach ($this->rand->shuffleArray(self::DESCRIPTORS) as $d) {
            if (mb_strlen("{$name} {$d} {$model}") <= 60) {
                $name .= " {$d}";
            }
            if (mb_strlen("{$name} {$model}") >= 50) {
                break;
            }
        }
        $name .= " {$model}";
        while (mb_strlen($name) < 50) {
            $name = str_replace(" {$model}", " Edition {$model}", $name);
        }

        return mb_substr($name, 0, 60);
    }

    private function sentence(int $words): string
    {
        $out = [];
        for ($i = 0; $i < $words; $i++) {
            $out[] = self::WORDS[$this->rand->getInt(0, count(self::WORDS) - 1)];
        }

        return ucfirst(implode(' ', $out)).'.';
    }

    private function applyDefect(string $defect, array $s): array
    {
        $a = &$s['attrs'];
        match ($defect) {
            'zero_price' => $a['selling_price'] = 0,
            'sale_above_regular' => $a['selling_price'] = (int) round($a['regular_price'] * 1.1),
            'below_cost' => $a['purchasing_price'] = (int) round($a['selling_price'] * 1.15),
            'no_category' => $s['category_id'] = null,
            'no_brand' => $a['brand_id'] = null,
            'no_short_description' => $a['short_description'] = null,
            'no_description' => $a['description'] = null,
            'thin_description' => $a['description'] = $this->sentence(25),
            'short_name' => $a['name'] = "{$s['brand']} {$s['model']}",
            'long_name' => $a['name'] = "{$s['brand']} {$s['product']} Limited Anniversary Collector Bundle {$s['model']}",
            'few_key_features' => $a['key_features'] = [$this->sentence(5)],
            'no_image' => $s['images'] = [],
            'missing_alt_text' => $s['images'][1]['alt'] = null,
            'no_weight' => $a['weight_kg'] = null,
            'empty_spec_row' => $s['specs'][2]['value'] = null,
            'long_meta_title' => $a['meta_title'] = mb_substr(str_repeat("{$s['brand']} {$s['product']} official store ", 3), 0, 80),
        };

        return $s;
    }

    private function applyDecoy(string $decoy, array $s, array $created): array
    {
        $a = &$s['attrs'];
        switch ($decoy) {
            case 'model_sibling': // same brand and words as an earlier item, different model number
                $twin = collect($created)->first(fn ($c) => $c['brand'] === $s['brand']
                    && ! isset($this->plantedBySku[$c['attrs']['sku']]) && ! isset($this->decoys[$c['attrs']['sku']])
                    && ! isset($this->blindSpots[$c['attrs']['sku']]));
                if ($twin) {
                    $digits = preg_replace('/\D/', '', $s['model']);
                    $a['name'] = preg_replace('/EV\d+$/', 'EV'.$digits, $twin['attrs']['name']);
                    $a['brand_id'] = $twin['attrs']['brand_id'];
                }
                break;
            case 'price_equals_regular':
                $a['regular_price'] = $a['selling_price'];
                break;
            case 'offline_minimal':
                $a = [...$a, 'available_in_ecommerce' => false, 'short_description' => null, 'description' => null, 'key_features' => null,
                    'weight_kg' => null, 'meta_title' => null, 'meta_description' => null];
                $s['images'] = [];
                $s['specs'] = [];
                break;
            case 'html_description':
                $a['description'] = '<p>'.$this->sentence(35).'</p><ul><li>'.$this->sentence(20).'</li><li>'.$this->sentence(20).'</li></ul>';
                break;
            case 'name_exactly_50':
                $base = "{$s['brand']} {$s['product']} {$s['model']}";
                $a['name'] = str_replace(" {$s['model']}", ' '.str_repeat('X', max(1, 50 - mb_strlen($base) - 1))." {$s['model']}", $base);
                $a['name'] = mb_substr($a['name'], 0, 50);
                break;
        }

        return $s;
    }

    private function applyBlindSpot(string $blind, array $s, array $categories): array
    {
        match ($blind) {
            'placeholder_text' => $s['attrs']['description'] = trim(str_repeat('To be updated by the product team soon. ', 9)),
            'wrong_category' => $s['category_id'] = collect($categories)->reject(fn ($id) => $id === $s['category_id'])->first(),
            'meaningless_alt_text' => $s['images'] = [['alt' => 'IMG_0412'], ['alt' => 'IMG_0413']],
        };

        return $s;
    }

    /** A second listing of the same product: words reordered or one typo, its own SKU. */
    private function duplicateOf(array $s, bool $typoOnly = false): array
    {
        $copy = $s;
        $sku = $s['attrs']['sku'].'-DUP';
        $name = $s['attrs']['name'];
        if (! $typoOnly && $this->rand->nextFloat() < 0.5) {
            $words = explode(' ', $name);
            [$words[0], $words[1]] = [$words[1], $words[0]];       // word order changed
            $name = implode(' ', $words);
        } else {
            $name = preg_replace('/([aeiou])([a-z])/', '$2$1', $name, 1); // one transposition typo
        }
        $copy['attrs'] = [...$s['attrs'], 'name' => $name, 'sku' => $sku, 'slug' => strtolower($sku)];

        return $copy;
    }

    private function create(array $s): Item
    {
        $item = Item::create($s['attrs']);
        if ($s['category_id']) {
            $item->categories()->sync([$s['category_id']]);
        }
        foreach ($s['images'] as $i => $img) {
            $item->images()->create(['path' => "eval/{$item->sku}-{$i}.jpg", 'alt_text' => $img['alt'], 'position' => $i]);
        }
        foreach ($s['specs'] as $i => $row) {
            $item->specifications()->create([...$row, 'position' => $i]);
        }
        $this->skus[] = $item->sku;

        return $item;
    }
}
