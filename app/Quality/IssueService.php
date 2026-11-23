<?php

namespace App\Quality;

use App\Models\QualityIssue;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Issue lifecycle (CQARS IssueService). Every change writes a quality_issue_events row. */
class IssueService
{
    /** Moves a person can make. Closing happens only when a check passes (QualityChecker). */
    public const TRANSITIONS = [
        'open' => ['in_progress', 'dismissed'],
        'in_progress' => ['resolved'],
        'resolved' => ['in_progress'],
        'closed' => [],
        'dismissed' => ['open'],
    ];

    public function __construct(private QualityChecker $checker, private DuplicateFinder $duplicates) {}

    /** Open -> In progress with an assignee; In progress -> reassigned. */
    public function assign(QualityIssue $issue, int $assigneeId, int $userId): void
    {
        if (! User::whereKey($assigneeId)->where('status', 'active')->exists()) {
            throw new InvalidTransition('Assignee must be an active user.');
        }
        DB::transaction(function () use ($issue, $assigneeId, $userId) {
            $issue = $this->lock($issue);
            if ($issue->status === 'open') {
                $this->transition($issue, 'in_progress', $userId, 'Assigned', ['assigned_to' => $assigneeId]);
            } elseif ($issue->status === 'in_progress') {
                $issue->update(['assigned_to' => $assigneeId]);
                self::log($issue, 'in_progress', 'in_progress', $userId, 'Reassigned');
            } else {
                throw new InvalidTransition("Cannot assign an issue that is {$this->label($issue->status)}.");
            }
        });
    }

    public function resolve(QualityIssue $issue, int $userId, ?string $comment = null): void
    {
        $this->change($issue, 'resolved', $userId, $comment ?: 'Fix reported');
    }

    public function dismiss(QualityIssue $issue, int $userId, string $reason): void
    {
        if (trim($reason) === '') {
            throw new InvalidTransition('A reason is required to dismiss an issue.');
        }
        $this->change($issue, 'dismissed', $userId, $reason);
    }

    public function reopen(QualityIssue $issue, int $userId, ?string $comment = null): void
    {
        $this->change($issue, 'open', $userId, $comment ?: 'Reopened');
    }

    /** Re-run the item's checks: a Resolved issue closes if the rule now passes, otherwise goes back to In progress. */
    public function recheck(QualityIssue $issue, int $userId): string
    {
        if ($issue->status !== 'resolved') {
            throw new InvalidTransition('Only resolved issues can be rechecked.');
        }
        $issue->rule?->type === DuplicateFinder::TYPE
            ? $this->duplicates->sync($userId)
            : $this->checker->check($issue->item, $userId);
        $after = $issue->fresh();

        // Duplicates are matched across the catalogue; a resolved one that still matches goes back to in progress.
        if ($after->status === 'resolved') {
            self::move($after, 'in_progress', $userId, 'Recheck failed: still matches another item');
        }

        return $after->status;
    }

    /** Status change used by both people (through change()) and the checker. Writes the event row. */
    public static function move(QualityIssue $issue, string $to, ?int $userId, ?string $comment, array $extra = []): void
    {
        $from = $issue->status;
        $issue->update([...$extra, 'status' => $to, 'resolved_at' => $to === 'resolved' ? now() : null]);
        self::log($issue, $from, $to, $userId, $comment);
    }

    public static function log(QualityIssue $issue, ?string $from, string $to, ?int $userId, ?string $comment): void
    {
        $issue->events()->create([
            'user_id' => $userId, 'from_status' => $from, 'to_status' => $to,
            'comment' => $comment === null ? null : mb_substr($comment, 0, 500),
        ]);
    }

    private function change(QualityIssue $issue, string $to, int $userId, string $comment): void
    {
        DB::transaction(fn () => $this->transition($this->lock($issue), $to, $userId, $comment));
    }

    private function transition(QualityIssue $issue, string $to, int $userId, string $comment, array $extra = []): void
    {
        if (! in_array($to, self::TRANSITIONS[$issue->status] ?? [], true)) {
            throw new InvalidTransition("Cannot move an issue from {$this->label($issue->status)} to {$this->label($to)}.");
        }
        self::move($issue, $to, $userId, $comment, $extra);
    }

    private function lock(QualityIssue $issue): QualityIssue
    {
        return QualityIssue::whereKey($issue->id)->lockForUpdate()->firstOrFail();
    }

    private function label(string $status): string
    {
        return str_replace('_', ' ', $status);
    }
}
