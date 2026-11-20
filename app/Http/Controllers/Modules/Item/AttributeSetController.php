<?php

namespace App\Http\Controllers\Modules\Item;

use App\Http\Controllers\Controller;
use App\Models\AttributeSet;
use App\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AttributeSetController extends Controller
{
    public function index(Request $request): Response
    {
        $sets = AttributeSet::with('values:id,attribute_set_id,value,position')
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'ilike', "%{$s}%")->orWhere('code', 'ilike', "%{$s}%")))
            ->orderBy('name')->paginate(20)->withQueryString();

        return Inertia::render('item/attribute-sets/Index', [
            'sets' => $sets,
            'stats' => ['total' => AttributeSet::count(), 'required' => AttributeSet::where('is_required', true)->count()],
            'filters' => $request->only('search'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $set = DB::transaction(function () use ($data) {
            $set = AttributeSet::create(collect($data)->except('values')->all());
            $this->syncValues($set, $data['values']);

            return $set;
        });
        AuditLog::record('attribute_set.created', $set, "Created attribute set {$set->name}");

        return back()->with('success', 'Attribute set created.');
    }

    public function update(Request $request, AttributeSet $attributeSet): RedirectResponse
    {
        $data = $this->validated($request, $attributeSet);
        DB::transaction(function () use ($attributeSet, $data) {
            $attributeSet->update(collect($data)->except('values')->all());
            $this->syncValues($attributeSet, $data['values']);
        });
        AuditLog::record('attribute_set.updated', $attributeSet, "Updated attribute set {$attributeSet->name}");

        return back()->with('success', 'Attribute set updated.');
    }

    public function destroy(AttributeSet $attributeSet): RedirectResponse
    {
        AuditLog::record('attribute_set.deleted', $attributeSet, "Deleted attribute set {$attributeSet->name}");
        $attributeSet->delete();

        return back()->with('success', 'Attribute set deleted.');
    }

    private function validated(Request $request, ?AttributeSet $set = null): array
    {
        // Blank lines from the form are ignored; values keep the order they were typed in.
        $request->merge(['values' => collect($request->input('values', []))->map(fn ($v) => trim((string) $v))->filter()->values()->all()]);

        return $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'code' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_]+$/', Rule::unique('attribute_sets', 'code')->ignore($set?->id)],
            'is_required' => ['boolean'],
            'is_active' => ['boolean'],
            'values' => ['required', 'array', 'min:1', 'max:200'],
            'values.*' => ['string', 'max:80', 'distinct:ignore_case'],
        ], [
            'code.regex' => 'Use lowercase letters, numbers and _ only.',
            'values.required' => 'Add at least one value.',
            'values.*.distinct' => 'Each value can appear only once.',
        ]);
    }

    private function syncValues(AttributeSet $set, array $values): void
    {
        $set->values()->delete();
        foreach ($values as $i => $value) {
            $set->values()->create(['value' => $value, 'position' => $i]);
        }
    }
}
