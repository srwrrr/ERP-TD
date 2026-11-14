<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PosSession extends Model
{
    protected $fillable = ['session_number', 'counter_id', 'user_id', 'opening_cash', 'expected_cash', 'closing_cash', 'variance', 'status', 'close_notes', 'opened_at', 'closed_at'];

    protected function casts(): array
    {
        return ['opening_cash' => 'decimal:2', 'expected_cash' => 'decimal:2', 'closing_cash' => 'decimal:2', 'variance' => 'decimal:2', 'opened_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function counter(): BelongsTo
    {
        return $this->belongsTo(Counter::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'pos_session_id');
    }
}
