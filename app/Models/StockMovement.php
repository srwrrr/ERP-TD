<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockMovement extends Model
{
    protected $fillable = [
        'reference_number', 'movement_type', 'status', 'notes', 'source_warehouse_id', 'destination_warehouse_id',
        'requested_by', 'approved_by', 'approved_at', 'shipped_at', 'received_at', 'received_by',
    ];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'shipped_at' => 'datetime', 'received_at' => 'datetime'];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'source_warehouse_id');
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'destination_warehouse_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockMovementItem::class);
    }
}
