<?php

namespace Database\Seeders;

use App\Models\QualityRule;
use Illuminate\Database\Seeder;

/**
 * Default Item Quality rules. Each maps to a Sors weakness (docs/item-module/01-observed-sors.md).
 *
 * House style (IQ-9): only "name 50–60 characters" was read from the Sors AI Item Builder. The word counts and
 * key-feature count below are ERP-TD defaults, editable on the Quality Rules screen.
 */
class QualityRuleSeeder extends Seeder
{
    public function run(): void
    {
        $web = ['scope' => ['field' => 'available_in_ecommerce', 'in' => ['yes']]];

        $rules = [
            // name, field, type, params, severity, category
            ['Selling price above zero', 'selling_price', 'numeric_range', ['min' => 0.01], 'error', 'Pricing'],              // IQ-2, IP-4
            ['Selling price not above regular price', 'selling_price', 'not_above_field', ['other' => 'regular_price'], 'error', 'Pricing'], // IQ-3
            ['Not sold below purchase price', 'purchasing_price', 'not_above_field', ['other' => 'selling_price'], 'warning', 'Pricing'],
            ['Has a category', 'categories', 'min_count', ['min' => 1], 'error', 'Content'],
            ['Has a brand', 'brand', 'required', null, 'warning', 'Content'],
            ['Short description', 'short_description', 'required', $web, 'error', 'Content'],
            ['Full description', 'description', 'required', $web, 'error', 'Content'],
            ['Name length (house style)', 'name', 'length', ['min' => 50, 'max' => 60, ...$web], 'warning', 'Content'],   // IQ-9
            ['Short description length (house style)', 'short_description', 'word_count', ['min' => 15, 'max' => 50, ...$web], 'warning', 'Content'],
            ['Full description length (house style)', 'description', 'word_count', ['min' => 60, ...$web], 'warning', 'Content'],
            ['Key features (house style)', 'key_features', 'min_count', ['min' => 3, ...$web], 'warning', 'Content'],
            ['At least one image', 'images', 'min_count', ['min' => 1, ...$web], 'error', 'Media'],                           // IQ-4
            ['Images have alt text', 'images', 'img_alt', null, 'warning', 'Media'],
            ['Shipping weight', 'weight_kg', 'required', $web, 'warning', 'Logistics'],                                       // IQ-4
            ['Specifications filled in', 'specifications', 'specs_filled', $web, 'warning', 'Specifications'],                // IQ-1, IQ-10
            ['Meta title length', 'meta_title', 'length', ['max' => 60], 'warning', 'SEO'],
            ['Meta description length', 'meta_description', 'length', ['min' => 50, 'max' => 160], 'warning', 'SEO'],
            // Built in: run across the catalogue by App\Quality\DuplicateFinder, not counted in the score.  IQ-5
            ['Possible duplicate', 'name', 'duplicate', null, 'warning', 'Content'],
        ];

        foreach ($rules as [$name, $field, $type, $params, $severity, $category]) {
            QualityRule::updateOrCreate(['name' => $name], compact('field', 'type', 'params', 'severity', 'category') + ['is_active' => true]);
        }
    }
}
