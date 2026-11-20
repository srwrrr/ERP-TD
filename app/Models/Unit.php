<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Unit extends Model
{
    protected $fillable = ['name', 'code', 'plural_name', 'base_unit_id', 'multiplier', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'multiplier' => 'decimal:4'];
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }
}
