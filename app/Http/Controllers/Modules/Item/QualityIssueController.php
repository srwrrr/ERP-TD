<?php

namespace App\Http\Controllers\Modules\Item;

use App\Http\Controllers\Controller;
use App\Models\QualityIssue;
use App\Models\QualityRule;
use App\Models\User;
use App\Quality\InvalidTransition;
use App\Quality\IssueService;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Issue queue and lifecycle actions (FR-Q4). */
class QualityIssueController extends Controller
{
    public function __construct(private IssueService $issues) {}

    public function index(Request $request): Response
    {
        $status = $request->input('status', 'live');
        $issues = QualityIssue::query()
            ->with(['item:id,name,sku', 'rule:id,name,category', 'assignee:id,name'])
            ->when($status === 'live', fn ($q) => $q->live(), fn ($q) => $q->when($status !== 'all', fn ($w) => $w->where('status', $status)))
            ->when($request->input('severity'), fn ($q, $s) => $q->where('severity', $s))
            ->when($request->input('rule_id'), fn ($q, $r) => $q->where('quality_rule_id', $r))
            ->when($request->input('mine'), fn ($q) => $q->where('assigned_to', $request->user()->id))
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->whereHas('item', fn ($w) => $w
                ->where('name', 'ilike', "%{$s}%")->orWhere('sku', 'ilike', "%{$s}%")))
            ->orderByRaw("case severity when 'error' then 0 else 1 end")->latest('id')
            ->paginate(25)->withQueryString();

        // One grouped query feeds every count on the page, so the cards always add up (FR-Q10).
        $byStatus = QualityIssue::query()->select('status', DB::raw('count(*) as n'))->groupBy('status')->pluck('n', 'status');

        return Inertia::render('item/quality-issues/Index', [
            'issues' => $issues->through(fn (QualityIssue $i) => [
                'id' => $i->id, 'item_id' => $i->item_id, 'item' => $i->item?->name, 'sku' => $i->item?->sku,
                'rule' => $i->rule?->name, 'category' => $i->rule?->category, 'severity' => $i->severity,
                'message' => $i->message, 'status' => $i->status, 'assignee' => $i->assignee?->name,
                'updated_at' => $i->updated_at->toIso8601String(),
            ]),
            'counts' => collect(QualityIssue::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($byStatus[$s] ?? 0)]),
            'rules' => QualityRule::orderBy('name')->get(['id', 'name']),
            'assignees' => User::where('status', 'active')->orderBy('name')->get(['id', 'name']),
            'filters' => [...$request->only('severity', 'rule_id', 'mine', 'search'), 'status' => $status],
        ]);
    }

    public function assign(Request $request, QualityIssue $issue): RedirectResponse
    {
        $data = $request->validate(['assigned_to' => ['required', 'integer']]);

        return $this->attempt(fn () => $this->issues->assign($issue, (int) $data['assigned_to'], $request->user()->id), 'Issue assigned.');
    }

    public function resolve(Request $request, QualityIssue $issue): RedirectResponse
    {
        $data = $request->validate(['comment' => ['nullable', 'string', 'max:500']]);

        return $this->attempt(fn () => $this->issues->resolve($issue, $request->user()->id, $data['comment'] ?? null), 'Marked as resolved. Recheck to close it.');
    }

    public function dismiss(Request $request, QualityIssue $issue): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Say why this issue is acceptable.']);

        return $this->attempt(fn () => $this->issues->dismiss($issue, $request->user()->id, $data['reason']), 'Issue dismissed.');
    }

    public function reopen(Request $request, QualityIssue $issue): RedirectResponse
    {
        return $this->attempt(fn () => $this->issues->reopen($issue, $request->user()->id), 'Issue reopened.');
    }

    public function recheck(Request $request, QualityIssue $issue): RedirectResponse
    {
        try {
            $status = $this->issues->recheck($issue, $request->user()->id);
        } catch (InvalidTransition $e) {
            return back()->with('error', $e->getMessage());
        }

        return $status === 'closed'
            ? back()->with('success', 'Check passed: issue closed.')
            : back()->with('error', 'Check still fails: issue moved back to in progress.');
    }

    private function attempt(Closure $action, string $done): RedirectResponse
    {
        try {
            $action();
        } catch (InvalidTransition $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $done);
    }
}
