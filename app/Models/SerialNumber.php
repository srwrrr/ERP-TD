<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SerialNumber extends Model
{
    protected $fillable = [
        'serial_number', 'item_id', 'item_variant_id', 'warehouse_id', 'status', 'cost',
        'purchase_date', 'warranty_expiry', 'notes',
    ];

    protected function casts(): array
    {
        return ['purchase_date' => 'date', 'warranty_expiry' => 'date'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
