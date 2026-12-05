<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemVariant extends Model
{
    protected $fillable = ['item_id', 'name', 'combination', 'sku', 'barcode', 'selling_price', 'purchasing_price', 'is_active', 'is_default'];

    protected function casts(): array
    {
        // combination: list of {set: attribute set code, value}; null for variants typed in by hand.
        return ['is_active' => 'boolean', 'is_default' => 'boolean', 'combination' => 'array'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
