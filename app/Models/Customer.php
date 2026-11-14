<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use SoftDeletes;

    protected $fillable = ['customer_type_id', 'customer_code', 'name', 'email', 'phone', 'phone_normalized', 'address', 'bin', 'credit_limit', 'current_balance', 'status', 'is_walk_in'];

    protected function casts(): array
    {
        return ['credit_limit' => 'decimal:2', 'current_balance' => 'decimal:2', 'is_walk_in' => 'boolean'];
    }

    /** 01712-345678, 8801712345678 and +8801712345678 all become +8801712345678 (the customer match key). */
    public static function normalizePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '' || $digits === null) {
            return null;
        }
        if (str_starts_with($digits, '880')) {
            return '+'.$digits;
        }
        if (str_starts_with($digits, '0') && strlen($digits) === 11) {
            return '+88'.$digits;
        }

        return '+'.$digits;
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(CustomerType::class, 'customer_type_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
