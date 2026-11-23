<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One row per changed field. Only ever inserted. */
class ItemChange extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['item_id', 'user_id', 'field', 'old_value', 'new_value', 'reason'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
