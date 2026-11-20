<?php

namespace App\Http\Controllers\Modules\Item;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SpecificationTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SpecificationTemplateController extends Controller
{
    public function index(Request $request): Response
    {
        $templates = SpecificationTemplate::with('rows:id,specification_template_id,group,label,position')
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where('name', 'ilike', "%{$s}%"))
            ->orderBy('name')->paginate(20)->withQueryString();

        return Inertia::render('item/specification-templates/Index', [
            'templates' => $templates,
            'stats' => ['total' => SpecificationTemplate::count(), 'active' => SpecificationTemplate::where('is_active', true)->count()],
            'filters' => $request->only('search'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $template = DB::transaction(function () use ($data) {
            $template = SpecificationTemplate::create(collect($data)->except('rows')->all());
            $this->syncRows($template, $data['rows']);

            return $template;
        });
        AuditLog::record('spec_template.created', $template, "Created specification template {$template->name}");

        return back()->with('success', 'Template created.');
    }

    public function update(Request $request, SpecificationTemplate $specificationTemplate): RedirectResponse
    {
        $data = $this->validated($request, $specificationTemplate);
        DB::transaction(function () use ($specificationTemplate, $data) {
            $specificationTemplate->update(collect($data)->except('rows')->all());
            $this->syncRows($specificationTemplate, $data['rows']);
        });
        AuditLog::record('spec_template.updated', $specificationTemplate, "Updated specification template {$specificationTemplate->name}");

        return back()->with('success', 'Template updated.');
    }

    public function destroy(SpecificationTemplate $specificationTemplate): RedirectResponse
    {
        AuditLog::record('spec_template.deleted', $specificationTemplate, "Deleted specification template {$specificationTemplate->name}");
        $specificationTemplate->delete();

        return back()->with('success', 'Template deleted.');
    }

    private function validated(Request $request, ?SpecificationTemplate $template = null): array
    {
        // Rows with an empty label are dropped (blank lines in the editor).
        $request->merge(['rows' => collect($request->input('rows', []))
            ->map(fn ($r) => ['group' => trim((string) ($r['group'] ?? '')) ?: null, 'label' => trim((string) ($r['label'] ?? ''))])
            ->filter(fn ($r) => $r['label'] !== '')->values()->all()]);

        return $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('specification_templates', 'name')->ignore($template?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
            'rows' => ['required', 'array', 'min:1', 'max:100'],
            'rows.*.group' => ['nullable', 'string', 'max:60'],
            'rows.*.label' => ['required', 'string', 'max:80'],
        ], ['rows.required' => 'Add at least one specification row.']);
    }

    private function syncRows(SpecificationTemplate $template, array $rows): void
    {
        $template->rows()->delete();
        foreach ($rows as $i => $row) {
            $template->rows()->create([...$row, 'position' => $i]);
        }
    }
}
