<?php

namespace App\Http\Controllers\Modules\Item;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\QualityRule;
use App\Quality\QualityChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Admin-editable quality rules (FR-Q1, FR-Q2). Saving a rule re-checks the catalogue so the change shows at once. */
class QualityRuleController extends Controller
{
    public function __construct(private QualityChecker $checker) {}

    public function index(Request $request): Response
    {
        $rules = QualityRule::query()
            ->withCount(['issues as live_issues_count' => fn ($q) => $q->live()])
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where('name', 'ilike', "%{$s}%"))
            ->when($request->input('category'), fn ($q, $c) => $q->where('category', $c))
            ->orderBy('category')->orderBy('name')->get();

        return Inertia::render('item/quality-rules/Index', [
            'rules' => $rules->map(fn (QualityRule $r) => [
                ...$r->only('id', 'name', 'field', 'type', 'params', 'severity', 'category', 'is_active'),
                'live_issues' => $r->live_issues_count,
                'built_in' => in_array($r->type, QualityRule::BUILT_IN, true),
            ]),
            'options' => [
                'types' => array_keys(QualityRule::TYPES), 'fields' => QualityRule::FIELDS,
                'severities' => QualityRule::SEVERITIES, 'categories' => QualityRule::CATEGORIES,
            ],
            'filters' => $request->only('search', 'category'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $rule = QualityRule::create($this->validated($request));
        AuditLog::record('quality_rule.created', $rule, "Created quality rule {$rule->name}");

        return $this->recheck($request, 'Rule created.');
    }

    public function update(Request $request, QualityRule $qualityRule): RedirectResponse
    {
        $qualityRule->update(in_array($qualityRule->type, QualityRule::BUILT_IN, true)
            ? $request->validate([
                'name' => ['required', 'string', 'max:150', Rule::unique('quality_rules', 'name')->ignore($qualityRule->id)],
                'severity' => ['required', Rule::in(QualityRule::SEVERITIES)],
                'category' => ['required', Rule::in(QualityRule::CATEGORIES)],
                'is_active' => ['boolean'],
            ])
            : $this->validated($request, $qualityRule));
        AuditLog::record('quality_rule.updated', $qualityRule, "Updated quality rule {$qualityRule->name}");

        return $this->recheck($request, 'Rule updated.');
    }

    public function destroy(QualityRule $qualityRule): RedirectResponse
    {
        // Issues keep their history; a rule that has raised any can only be switched off.
        if (in_array($qualityRule->type, QualityRule::BUILT_IN, true) || $qualityRule->issues()->exists()) {
            return back()->with('error', 'This rule is built in or has issue history. Turn it off instead of deleting it.');
        }
        AuditLog::record('quality_rule.deleted', $qualityRule, "Deleted quality rule {$qualityRule->name}");
        $qualityRule->delete();

        return back()->with('success', 'Rule deleted.');
    }

    /** Full re-check of every item ("Run all checks"). */
    public function run(Request $request): RedirectResponse
    {
        return $this->recheck($request, 'Checks finished.');
    }

    private function recheck(Request $request, string $done): RedirectResponse
    {
        $sum = $this->checker->checkAll($request->user()->id);
        AuditLog::record('quality.run', null, 'Ran item quality checks', $sum);

        return back()->with('success', "{$done} {$sum['items']} items checked: {$sum['opened']} issues opened, {$sum['closed']} closed.");
    }

    private function validated(Request $request, ?QualityRule $rule = null): array
    {
        $fields = array_keys(QualityRule::FIELDS);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('quality_rules', 'name')->ignore($rule?->id)],
            'field' => ['required', Rule::in($fields)],
            'type' => ['required', Rule::in(array_keys(QualityRule::TYPES))],
            'severity' => ['required', Rule::in(QualityRule::SEVERITIES)],
            'category' => ['required', Rule::in(QualityRule::CATEGORIES)],
            'is_active' => ['boolean'],
            'min' => ['nullable', 'numeric', 'min:0'],
            'max' => ['nullable', 'numeric', 'min:0'],
            'other' => ['nullable', Rule::in($fields), 'different:field'],
            'values' => ['nullable', 'string', 'max:1000'],
            'scope_field' => ['nullable', Rule::in($fields)],
            'scope_mode' => ['nullable', Rule::in(['in', 'not_in'])],
            'scope_values' => ['nullable', 'string', 'max:1000'],
        ]);

        $params = [];
        $needs = QualityRule::TYPES[$data['type']];
        if (array_intersect($needs, ['min', 'max'])) {
            foreach (['min', 'max'] as $k) {
                if (in_array($k, $needs, true) && ($data[$k] ?? null) !== null) {
                    $params[$k] = $data[$k] + 0;
                }
            }
            if (! $params) {
                throw ValidationException::withMessages(['min' => 'Give a minimum, a maximum or both.']);
            }
            if (isset($params['min'], $params['max']) && $params['min'] > $params['max']) {
                throw ValidationException::withMessages(['max' => 'Maximum must not be below the minimum.']);
            }
        }
        if (in_array('other', $needs, true)) {
            $params['other'] = $data['other'] ?? throw ValidationException::withMessages(['other' => 'Choose the field to compare with.']);
        }
        if (in_array('values', $needs, true)) {
            $params['values'] = $this->list($data['values'] ?? '') ?: throw ValidationException::withMessages(['values' => 'List at least one allowed value.']);
        }
        $scopeValues = $this->list($data['scope_values'] ?? '');
        if (($data['scope_field'] ?? null) || $scopeValues) {
            if (! ($data['scope_field'] ?? null) || ! $scopeValues) {
                throw ValidationException::withMessages(['scope_values' => 'A scope needs both a field and at least one value.']);
            }
            $params['scope'] = ['field' => $data['scope_field'], ($data['scope_mode'] ?? 'in') => $scopeValues];
        }

        return [
            ...collect($data)->only('name', 'field', 'type', 'severity', 'category')->all(),
            'is_active' => $data['is_active'] ?? true,
            'params' => $params ?: null,
        ];
    }

    /** @return list<string> */
    private function list(string $csv): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(',', $csv)), fn ($v) => $v !== '')));
    }
}
