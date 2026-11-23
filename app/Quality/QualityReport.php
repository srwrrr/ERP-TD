<?php

namespace App\Quality;

use App\Models\Item;
use App\Models\QualityIssue;
use App\Models\QualityIssueEvent;
use App\Models\QualityRule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Figures for the Quality Dashboard and its CSV exports (FR-Q9). The screen and the export read the same methods,
 * so a number on screen is always the number in the file.
 */
class QualityReport
{
    /** Score bands, low to high. A band is [label, min inclusive, max exclusive]. */
    public const BANDS = [['0–49', 0, 50], ['50–69', 50, 70], ['70–89', 70, 90], ['90–99', 90, 100], ['100', 100, 101]];

    public function summary(): array
    {
        $items = Item::query()
            ->selectRaw('count(*) as items')
            ->selectRaw('count(quality_score) as scored')
            ->selectRaw('round(avg(quality_score), 1) as average')
            ->selectRaw('count(*) filter (where quality_score = 100) as perfect')
            ->selectRaw('count(*) filter (where published_at is not null) as live')
            ->selectRaw('count(*) filter (where available_in_ecommerce and published_at is null) as blocked')
            ->first();
        $issues = QualityIssue::live()->select('severity', DB::raw('count(*) as n'))->groupBy('severity')->pluck('n', 'severity');

        return [
            'items' => (int) $items->items, 'scored' => (int) $items->scored,
            'average' => $items->average === null ? null : (float) $items->average,
            'perfect' => (int) $items->perfect, 'live' => (int) $items->live, 'blocked' => (int) $items->blocked,
            'open_errors' => (int) ($issues['error'] ?? 0), 'open_warnings' => (int) ($issues['warning'] ?? 0),
        ];
    }

    /** Items per score band, plus the ones no rule applies to. The counts add up to summary()['items']. */
    public function distribution(): array
    {
        $select = collect(self::BANDS)->map(fn ($b, $i) => "count(*) filter (where quality_score >= {$b[1]} and quality_score < {$b[2]}) as b{$i}")->implode(', ');
        $row = (array) DB::table('items')->whereNull('deleted_at')->selectRaw("{$select}, count(*) filter (where quality_score is null) as unscored")->first();

        return [
            ...collect(self::BANDS)->map(fn ($b, $i) => ['band' => $b[0], 'items' => (int) $row["b{$i}"]])->all(),
            ['band' => 'No rule applies', 'items' => (int) $row['unscored']],
        ];
    }

    /** Live issues per rule, worst first. */
    public function byRule(): array
    {
        return QualityRule::query()
            ->withCount(['issues as open' => fn ($q) => $q->live()])
            ->withCount(['issues as dismissed' => fn ($q) => $q->where('status', 'dismissed')])
            ->orderByDesc('open')->orderBy('name')->get()
            ->map(fn (QualityRule $r) => [
                'id' => $r->id, 'rule' => $r->name, 'category' => $r->category, 'severity' => $r->severity,
                'active' => $r->is_active, 'open' => (int) $r->open, 'dismissed' => (int) $r->dismissed,
            ])->all();
    }

    /** Items marked for the website but not live, with the reason. */
    public function blocked(int $limit = 50): array
    {
        return Item::query()->where('available_in_ecommerce', true)->whereNull('published_at')
            ->withCount(['qualityIssues as errors' => fn ($q) => $q->live()->where('severity', 'error')])
            ->orderByDesc('errors')->orderBy('name')->limit($limit)->get()
            ->map(fn (Item $i) => [
                'id' => $i->id, 'name' => $i->name, 'sku' => $i->sku, 'score' => $i->quality_score, 'errors' => (int) $i->errors,
                'review_status' => $i->review_status,
                'reason' => match (true) {
                    $i->errors > 0 => "{$i->errors} error-level issue(s)",
                    $i->review_status === 'in_review' => 'Waiting for review',
                    $i->review_status === 'needs_changes' => 'Sent back for changes',
                    $i->review_status === 'approved' => 'Approved, not yet published',
                    default => 'Not submitted for review',
                },
            ])->all();
    }

    /** Issues opened and closed per ISO week, oldest first, for the last $weeks weeks (including this one). */
    public function weekly(int $weeks = 8): array
    {
        $start = Carbon::now()->startOfWeek()->subWeeks($weeks - 1);
        $rows = QualityIssueEvent::query()->where('created_at', '>=', $start)
            ->where(fn ($q) => $q->where(fn ($w) => $w->whereNull('from_status')->where('to_status', 'open'))->orWhere('to_status', 'closed'))
            ->selectRaw("date_trunc('week', created_at) as week")
            ->selectRaw("count(*) filter (where from_status is null and to_status = 'open') as opened")
            ->selectRaw("count(*) filter (where to_status = 'closed') as closed")
            ->groupBy('week')->get()->keyBy(fn ($r) => Carbon::parse($r->week)->toDateString());

        return collect(range(0, $weeks - 1))->map(function ($i) use ($start, $rows) {
            $week = $start->copy()->addWeeks($i)->toDateString();

            return ['week' => $week, 'opened' => (int) ($rows[$week]->opened ?? 0), 'closed' => (int) ($rows[$week]->closed ?? 0)];
        })->all();
    }

    /** Export: one row per item. */
    public function itemRows(): \Generator
    {
        yield ['SKU', 'Name', 'Score', 'Open errors', 'Open warnings', 'Review status', 'Marked online', 'Live', 'Checked at'];
        $q = Item::query()->orderBy('sku')
            ->withCount(['qualityIssues as errors' => fn ($q) => $q->live()->where('severity', 'error')])
            ->withCount(['qualityIssues as warnings' => fn ($q) => $q->live()->where('severity', 'warning')]);
        foreach ($q->lazy(500) as $i) {
            yield [$i->sku, $i->name, $i->quality_score, $i->errors, $i->warnings, $i->review_status,
                $i->available_in_ecommerce ? 'yes' : 'no', $i->published_at ? 'yes' : 'no', $i->quality_checked_at?->toDateTimeString()];
        }
    }

    /** Export: one row per issue that needs attention. */
    public function issueRows(): \Generator
    {
        yield ['SKU', 'Item', 'Rule', 'Category', 'Severity', 'Status', 'Problem', 'Assignee', 'Opened', 'Updated'];
        $q = QualityIssue::live()->with(['item:id,sku,name', 'rule:id,name,category', 'assignee:id,name'])->orderBy('id');
        foreach ($q->lazy(500) as $i) {
            yield [$i->item?->sku, $i->item?->name, $i->rule?->name, $i->rule?->category, $i->severity, $i->status, $i->message,
                $i->assignee?->name, $i->created_at->toDateTimeString(), $i->updated_at->toDateTimeString()];
        }
    }
}
