<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Item extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'sku', 'slug', 'barcode', 'type', 'status', 'brand_id', 'unit', 'has_variants',
        'selling_price', 'purchasing_price', 'available_in_pos', 'available_in_ecommerce',
        'is_saleable', 'is_purchaseable', 'is_returnable', 'is_serialized', 'is_track_inventory',
        'featured', 'reorder_level', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'has_variants' => 'boolean', 'available_in_pos' => 'boolean', 'available_in_ecommerce' => 'boolean',
            'is_saleable' => 'boolean', 'is_purchaseable' => 'boolean', 'is_returnable' => 'boolean',
            'is_serialized' => 'boolean', 'is_track_inventory' => 'boolean', 'featured' => 'boolean',
            'selling_price' => 'decimal:2', 'purchasing_price' => 'decimal:2',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ItemVariant::class);
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(Stock::class);
    }
}
