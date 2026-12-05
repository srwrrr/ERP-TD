<?php

namespace App\Quality;

use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\ItemChange;
use App\Models\User;
use App\Services\ApprovalService;
use Illuminate\Support\Facades\DB;

/**
 * Review workflow and publish gate (FR-Q6, FR-Q7); the ERP-TD version of CQARS ReviewWorkflow.
 *
 *   draft ──submit──► in_review ──approve──► approved ──(website content edited)──► draft
 *                        │  ▲
 *        request changes ▼  │ submit
 *                    needs_changes
 *
 * Separation of duties uses the shared approval engine (I-3): nobody decides their own request, and on top of that
 * nobody who edited the item's website content since its last approval may approve it.
 *
 * The gate: an item is live (published_at set) only while it is approved, meant for the website, and free of
 * error-level quality issues. Breaking any of these takes it off the website automatically.
 */
class ReviewWorkflow
{
    public const ACTION = 'item.publish';

    public const STATUSES = ['draft', 'in_review', 'needs_changes', 'approved'];

    /** Fields in item history that count as editing website content. */
    private const CONTENT_HISTORY = [...Item::CONTENT, 'created', 'specifications', 'images'];

    public function __construct(private ApprovalService $approvals) {}

    public static function enabled(): bool
    {
        return (bool) config('quality.publish_gate');
    }

    public function submit(Item $item, User $user): void
    {
        $this->expect($item, ['draft', 'needs_changes'], 'submit for review');
        if ($n = $this->errorCount($item)) {
            throw new InvalidTransition("Fix the {$n} error-level quality issue(s) before submitting for review.");
        }
        DB::transaction(function () use ($item, $user) {
            $this->approvals->request($item, self::ACTION, 0, $user);
            $item->update(['review_status' => 'in_review']);
        });
    }

    public function approve(Item $item, User $user, ?string $comment = null): void
    {
        $this->expect($item, ['in_review'], 'approve');
        if ($reason = $this->approveBlockReason($item, $user)) {
            throw new InvalidTransition($reason);
        }
        DB::transaction(function () use ($item, $user, $comment) {
            $this->approvals->approve($this->pending($item), $user, $comment);
            $item->update(['review_status' => 'approved']);
            if ($item->available_in_ecommerce) {
                $item->update(['published_at' => now()]);
            }
        });
    }

    /**
     * Website moderators publish their own work in one step: no second approver. The error gate still applies,
     * and the decision is recorded as an approval by the moderator, so history shows who published it.
     */
    public function publishDirectly(Item $item, User $user): void
    {
        $this->expect($item, ['draft', 'needs_changes', 'in_review'], 'publish');
        if (! $user->canPublishDirectly()) {
            throw new InvalidTransition('Only a website moderator can publish without review.');
        }
        if ($n = $this->errorCount($item)) {
            throw new InvalidTransition("Fix the {$n} error-level quality issue(s) before publishing.");
        }
        DB::transaction(function () use ($item, $user) {
            $request = $this->pendingOrNull($item) ?? $this->approvals->request($item, self::ACTION, 0, $user);
            $request->update(['status' => 'approved', 'decided_by' => $user->id, 'decided_at' => now()]);
            $item->update(['review_status' => 'approved']);
            if ($item->available_in_ecommerce) {
                $item->update(['published_at' => now()]);
            }
        });
    }

    public function requestChanges(Item $item, User $user, string $comment): void
    {
        $this->expect($item, ['in_review'], 'send back');
        if (trim($comment) === '') {
            throw new InvalidTransition('Say what needs to change.');
        }
        $request = $this->pending($item);
        if ($reason = $this->approvals->blockReason($user, $request)) {
            throw new InvalidTransition(str_replace('approve', 'review', $reason));
        }
        DB::transaction(function () use ($item, $user, $comment, $request) {
            $this->approvals->reject($request, $user, mb_substr($comment, 0, 255));
            $item->update(['review_status' => 'needs_changes']);
        });
    }

    /** Put an approved item (back) on the website. */
    public function publish(Item $item): void
    {
        if ($reason = $this->publishBlockReason($item)) {
            throw new InvalidTransition($reason);
        }
        $item->update(['published_at' => now()]);
    }

    public function unpublish(Item $item, ?string $why = null): void
    {
        if ($item->published_at === null) {
            return;
        }
        $item->update(['published_at' => null]);
        AuditLog::record('item.unpublished', $item, "Took item {$item->sku} off the website".($why ? ": {$why}" : ''));
    }

    /** Website content was edited: approved or in-review items go back to draft and come off the website. */
    public function contentChanged(Item $item): void
    {
        if (! self::enabled() || ! in_array($item->review_status, ['approved', 'in_review'], true)) {
            return;
        }
        if ($request = $this->pendingOrNull($item)) {
            $request->update(['status' => 'cancelled', 'comment' => 'Content changed during review']);
        }
        $item->update(['review_status' => 'draft']);
        $this->unpublish($item, 'content changed since approval');
    }

    /**
     * After every quality check. With the gate on, a live item that now has errors comes off the website.
     * With the gate off (Sors baseline), "Available online" is the same as published, as in Sors.
     */
    public function enforce(Item $item): void
    {
        if (! self::enabled()) {
            $live = $item->available_in_ecommerce;
            if ($live !== ($item->published_at !== null)) {
                $item->update(['published_at' => $live ? now() : null]);
            }

            return;
        }
        if ($item->published_at !== null && ($reason = $this->publishBlockReason($item))) {
            $this->unpublish($item, $reason);
        }
    }

    public function publishBlockReason(Item $item): ?string
    {
        return match (true) {
            ! $item->available_in_ecommerce => 'The item is not marked "Available online".',
            $item->review_status !== 'approved' => 'The item has not been approved.',
            ($n = $this->errorCount($item)) > 0 => "The item has {$n} error-level quality issue(s).",
            default => null,
        };
    }

    /** Null when $user may approve the item now, otherwise why not. */
    public function approveBlockReason(Item $item, User $user): ?string
    {
        if (! $user->hasPermission('item.items.approve')) {
            return 'You do not have permission to approve items.';
        }
        $request = $this->pendingOrNull($item);
        if (! $request) {
            return 'There is no review request for this item.';
        }
        if ($reason = $this->approvals->blockReason($user, $request)) {
            return $reason;
        }
        if (in_array($user->id, $this->editorsSinceLastApproval($item), true)) {
            return 'You edited this item since its last approval, so someone else must approve it.';
        }
        if ($n = $this->errorCount($item)) {
            return "The item has {$n} error-level quality issue(s).";
        }

        return null;
    }

    /** @return list<int> users who changed website content since the last approval (or ever, if never approved) */
    public function editorsSinceLastApproval(Item $item): array
    {
        $lastApproval = ApprovalRequest::where(['action' => self::ACTION, 'subject_type' => 'Item', 'subject_id' => $item->id, 'status' => 'approved'])
            ->max('decided_at');

        return ItemChange::where('item_id', $item->id)->whereIn('field', self::CONTENT_HISTORY)->whereNotNull('user_id')
            ->when($lastApproval, fn ($q) => $q->where('created_at', '>', $lastApproval))
            ->distinct()->pluck('user_id')->map(fn ($id) => (int) $id)->all();
    }

    /** Review decisions for the item page, newest first. */
    public function history(Item $item): array
    {
        return ApprovalRequest::where(['action' => self::ACTION, 'subject_type' => 'Item', 'subject_id' => $item->id])
            ->with(['requester:id,name', 'decider:id,name'])->latest('id')->limit(20)->get()
            ->map(fn (ApprovalRequest $r) => [
                'id' => $r->id, 'status' => $r->status, 'requested_by' => $r->requester?->name,
                'requested_at' => $r->created_at->toIso8601String(), 'decided_by' => $r->decider?->name,
                'decided_at' => $r->decided_at?->toIso8601String(), 'comment' => $r->comment,
            ])->all();
    }

    private function errorCount(Item $item): int
    {
        return $item->qualityIssues()->live()->where('severity', 'error')->count();
    }

    private function pending(Item $item): ApprovalRequest
    {
        return $this->pendingOrNull($item) ?? throw new InvalidTransition('There is no review request for this item.');
    }

    private function pendingOrNull(Item $item): ?ApprovalRequest
    {
        return ApprovalRequest::where([
            'action' => self::ACTION, 'subject_type' => 'Item', 'subject_id' => $item->id, 'status' => 'pending',
        ])->latest('id')->first();
    }

    private function expect(Item $item, array $from, string $verb): void
    {
        if (! self::enabled()) {
            throw new InvalidTransition('The review workflow is switched off (publish gate disabled).');
        }
        if (! in_array($item->review_status, $from, true)) {
            throw new InvalidTransition("Cannot {$verb} an item that is ".str_replace('_', ' ', $item->review_status).'.');
        }
    }
}
