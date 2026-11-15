<?php

namespace App\Http\Controllers\Modules\Acl;

use App\Http\Controllers\Controller;
use App\Models\ApprovalPolicy;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ApprovalPolicyController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('acl/policies/Index', [
            'policies' => ApprovalPolicy::orderBy('label')->get()->map(fn ($p) => [
                'id' => $p->id, 'action' => $p->action, 'label' => $p->label, 'threshold' => $p->threshold,
                'standard_permission' => $p->standard_permission, 'high_permission' => $p->high_permission,
            ]),
            'history' => ApprovalRequest::with(['requester:id,name', 'decider:id,name'])->latest('id')->limit(15)->get()->map(fn ($r) => [
                'id' => $r->id, 'action' => $r->action, 'subject' => "{$r->subject_type} #{$r->subject_id}", 'amount' => $r->amount,
                'tier' => $r->tier, 'status' => $r->status, 'requested_by' => $r->requester?->name, 'decided_by' => $r->decider?->name,
                'at' => ($r->decided_at ?? $r->created_at)->toIso8601String(),
            ]),
        ]);
    }

    public function update(Request $request, ApprovalPolicy $policy): RedirectResponse
    {
        $data = $request->validate(['threshold' => ['nullable', 'numeric', 'min:0', 'max:999999999']]);
        $before = $policy->threshold;

        $policy->update(['threshold' => $data['threshold'] ?? null]);
        AuditLog::record('approval.policy_updated', $policy, "Policy {$policy->label} threshold changed", ['from' => $before, 'to' => $policy->threshold]);

        return back()->with('success', 'Policy updated.');
    }
}
