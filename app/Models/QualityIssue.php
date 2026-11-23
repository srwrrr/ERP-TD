<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A failed rule on one item. Lifecycle in App\Quality\IssueService (FR-Q4). */
class QualityIssue extends Model
{
    public const STATUSES = ['open', 'in_progress', 'resolved', 'closed', 'dismissed'];

    /** Statuses that still need someone's attention. */
    public const LIVE = ['open', 'in_progress', 'resolved'];

    protected $fillable = ['item_id', 'quality_rule_id', 'severity', 'message', 'status', 'assigned_to', 'resolved_at'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }

    public function scopeLive(Builder $query): void
    {
        $query->whereIn('status', self::LIVE);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(QualityRule::class, 'quality_rule_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function events(): HasMany
    {
        return $this->hasMany(QualityIssueEvent::class)->latest('id');
    }
}
