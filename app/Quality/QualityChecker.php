<?php

namespace App\Quality;

use App\Models\Item;
use App\Models\QualityIssue;
use App\Models\QualityRule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Runs every active rule against an item, stores the score and keeps issues in step (CQARS Runner):
 *  - failing rule, no live issue      -> new Open issue
 *  - failing rule, issue Resolved     -> back to In progress ("recheck failed")
 *  - failing rule, Open / In progress -> message refreshed
 *  - failing rule, issue Dismissed    -> left alone (a person decided it is acceptable)
 *  - passing rule, live issue         -> Closed
 *  - rule switched off or out of scope -> its live issue is Closed
 */
class QualityChecker
{
    public function __construct(private Validator $validator, private DuplicateFinder $duplicates, private ReviewWorkflow $review) {}

    /** @return array{score: ?float, passed: int, failed: int, opened: int, closed: int, reopened: int} */
    public function check(Item $item, ?int $userId = null, ?Collection $rules = null): array
    {
        $rules = ($rules ?? $this->activeRules())->reject(fn ($r) => $r->type === DuplicateFinder::TYPE);
        $item->unsetRelation('images')->unsetRelation('specifications')->unsetRelation('categories')->unsetRelation('brand');
        $data = ItemSnapshot::of($item);
        $sum = ['score' => null, 'passed' => 0, 'failed' => 0, 'opened' => 0, 'closed' => 0, 'reopened' => 0];

        DB::transaction(function () use ($item, $rules, $data, $userId, &$sum) {
            // Duplicate issues belong to DuplicateFinder, which looks at the whole catalogue.
            $issues = $item->qualityIssues()->where('status', '<>', 'closed')
                ->whereHas('rule', fn ($q) => $q->where('type', '<>', DuplicateFinder::TYPE))
                ->lockForUpdate()->get()->keyBy('quality_rule_id');
            $seen = [];

            foreach ($rules as $rule) {
                $def = ['field' => $rule->field, 'type' => $rule->type, 'params' => $rule->params ?? []];
                if (! $this->validator->applies($def, $data)) {
                    continue;
                }
                $seen[$rule->id] = true;
                $result = $this->validator->check($def, $data);
                $issue = $issues->get($rule->id);

                if ($result->passed) {
                    $sum['passed']++;
                    if ($issue && in_array($issue->status, QualityIssue::LIVE, true)) {
                        IssueService::move($issue, 'closed', $userId, 'Check passed');
                        $sum['closed']++;
                    }

                    continue;
                }

                $sum['failed']++;
                if (! $issue) {
                    $new = $item->qualityIssues()->create([
                        'quality_rule_id' => $rule->id, 'severity' => $rule->severity, 'message' => mb_substr($result->message, 0, 500),
                    ]);
                    IssueService::log($new, null, 'open', $userId, $rule->name);
                    $sum['opened']++;
                } elseif ($issue->status === 'resolved') {
                    IssueService::move($issue, 'in_progress', $userId, 'Recheck failed: '.$result->message);
                    $sum['reopened']++;
                } elseif ($issue->status !== 'dismissed') {
                    $issue->update(['message' => mb_substr($result->message, 0, 500), 'severity' => $rule->severity]);
                }
            }

            // Rules turned off, deleted from the active set, or no longer in scope for this item.
            foreach ($issues as $ruleId => $issue) {
                if (! isset($seen[$ruleId]) && in_array($issue->status, QualityIssue::LIVE, true)) {
                    IssueService::move($issue, 'closed', $userId, 'Rule no longer applies');
                    $sum['closed']++;
                }
            }

            $sum['score'] = Scorer::score($sum['passed'], $sum['failed']);
            // Query-builder update: does not touch updated_at and does not write item history.
            Item::withTrashed()->whereKey($item->id)->toBase()->update(['quality_score' => $sum['score'], 'quality_checked_at' => now()]);
        });

        $item->forceFill(['quality_score' => $sum['score'], 'quality_checked_at' => now()])->syncOriginal();
        $this->review->enforce($item); // publish gate: a live item that now has errors comes off the website

        return $sum;
    }

    /** Full run over the catalogue (FR-Q3 scheduled run). */
    public function checkAll(?int $userId = null): array
    {
        $rules = $this->activeRules();
        $total = ['items' => 0, 'passed' => 0, 'failed' => 0, 'opened' => 0, 'closed' => 0, 'reopened' => 0];
        Item::query()->orderBy('id')->chunkById(200, function ($items) use ($rules, $userId, &$total) {
            foreach ($items as $item) {
                $r = $this->check($item, $userId, $rules);
                $total['items']++;
                foreach (['passed', 'failed', 'opened', 'closed', 'reopened'] as $k) {
                    $total[$k] += $r[$k];
                }
            }
        });

        $dup = $this->duplicates->sync($userId);
        $total['opened'] += $dup['found'];
        $total['closed'] += $dup['closed'];

        return $total;
    }

    /** Item-level rules only; the duplicate rule is run by DuplicateFinder across the catalogue. */
    private function activeRules(): Collection
    {
        return QualityRule::where('is_active', true)->where('type', '<>', DuplicateFinder::TYPE)->orderBy('id')->get();
    }
}
