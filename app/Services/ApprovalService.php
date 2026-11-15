<?php

namespace App\Services;

use App\Models\ApprovalPolicy;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * IMPROVEMENT I-3: the single place that decides who may approve what.
 * Rules: (1) nobody approves their own request, not even a full-access user; (2) the amount picks a tier and the
 * user needs that tier's permission; (3) a decision is made once and recorded with who, when and why.
 */
class ApprovalService
{
    public function request(Model $subject, string $action, float $amount, User|int|null $by): ApprovalRequest
    {
        $policy = ApprovalPolicy::where('action', $action)->firstOrFail();

        return ApprovalRequest::create([
            'action' => $action, 'subject_type' => class_basename($subject), 'subject_id' => $subject->getKey(),
            'amount' => $amount, 'tier' => $this->tierFor($policy, $amount), 'requested_by' => $by instanceof User ? $by->id : $by,
        ]);
    }

    /** The latest request for a subject; created on the fly for records that predate the engine. */
    public function for(Model $subject, string $action, float $amount, ?int $requestedBy): ApprovalRequest
    {
        return ApprovalRequest::where(['action' => $action, 'subject_type' => class_basename($subject), 'subject_id' => $subject->getKey()])
            ->latest('id')->first() ?? $this->request($subject, $action, $amount, $requestedBy);
    }

    public function tierFor(ApprovalPolicy $policy, float $amount): string
    {
        return $policy->threshold !== null && $policy->high_permission && $amount > (float) $policy->threshold ? 'high' : 'standard';
    }

    /** The permission needed to decide this request. */
    public function requiredPermission(ApprovalRequest $request): string
    {
        $policy = ApprovalPolicy::where('action', $request->action)->firstOrFail();

        return $request->tier === 'high' ? $policy->high_permission : $policy->standard_permission;
    }

    /** Null when $user may approve, otherwise the reason they may not. */
    public function blockReason(User $user, ApprovalRequest $request): ?string
    {
        return match (true) {
            $request->status !== 'pending' => 'This request has already been decided.',
            $request->requested_by === $user->id => 'You cannot approve your own request. Ask someone else.',
            ! $user->hasPermission($this->requiredPermission($request)) => 'This amount needs approval from a more senior role.',
            default => null,
        };
    }

    public function approve(ApprovalRequest $request, User $user, ?string $comment = null): void
    {
        $this->decide($request, $user, 'approved', $comment);
    }

    public function reject(ApprovalRequest $request, User $user, ?string $comment = null): void
    {
        $this->decide($request, $user, 'rejected', $comment);
    }

    private function decide(ApprovalRequest $request, User $user, string $status, ?string $comment): void
    {
        $request->update(['status' => $status, 'decided_by' => $user->id, 'decided_at' => now(), 'comment' => $comment]);

        AuditLog::record("approval.{$status}", $request, "{$request->action} #{$request->subject_id} {$status}", [
            'amount' => $request->amount, 'tier' => $request->tier, 'requested_by' => $request->requested_by,
        ]);
    }
}
