<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One admin-editable check run against every item it applies to (FR-Q1, FR-Q2). */
class QualityRule extends Model
{
    public const SEVERITIES = ['error', 'warning'];

    public const CATEGORIES = ['Content', 'Pricing', 'Media', 'Specifications', 'SEO', 'Logistics'];

    /** Rule type => parameters it takes. */
    public const TYPES = [
        'required' => [],
        'length' => ['min', 'max'],
        'word_count' => ['min', 'max'],
        'numeric_range' => ['min', 'max'],
        'not_above_field' => ['other'],
        'min_count' => ['min'],
        'allowed_values' => ['values'],
        'valid_url' => [],
        'img_alt' => [],
        'specs_filled' => [],
    ];

    /** Rule types run by code that looks across items; they can be tuned (severity, on/off) but not created or deleted. */
    public const BUILT_IN = ['duplicate'];

    /** Fields of the item snapshot a rule can look at (see App\Quality\ItemSnapshot). */
    public const FIELDS = [
        'name' => 'Name', 'sku' => 'SKU', 'barcode' => 'Barcode', 'brand' => 'Brand', 'categories' => 'Categories',
        'type' => 'Type', 'status' => 'Status', 'unit' => 'Unit', 'selling_price' => 'Selling price',
        'regular_price' => 'Regular price', 'purchasing_price' => 'Purchase price', 'vat_rate' => 'VAT %',
        'warranty_days' => 'Warranty days', 'weight_kg' => 'Weight (kg)', 'length_cm' => 'Length (cm)',
        'width_cm' => 'Width (cm)', 'height_cm' => 'Height (cm)', 'short_description' => 'Short description',
        'description' => 'Description', 'key_features' => 'Key features', 'meta_title' => 'Meta title',
        'meta_description' => 'Meta description', 'images' => 'Images', 'specifications' => 'Specifications',
        'available_in_ecommerce' => 'On website',
    ];

    protected $fillable = ['name', 'field', 'type', 'params', 'severity', 'category', 'is_active'];

    protected function casts(): array
    {
        return ['params' => 'array', 'is_active' => 'boolean'];
    }

    public function issues(): HasMany
    {
        return $this->hasMany(QualityIssue::class);
    }
}
