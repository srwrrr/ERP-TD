<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only history of an issue's status changes. */
class QualityIssueEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['quality_issue_id', 'user_id', 'from_status', 'to_status', 'comment'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
