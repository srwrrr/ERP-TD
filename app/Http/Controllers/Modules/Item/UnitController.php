<?php

namespace App\Http\Controllers\Modules\Item;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\Unit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UnitController extends Controller
{
    public function index(Request $request): Response
    {
        $used = Item::query()->selectRaw('unit, count(*) as n')->groupBy('unit')->pluck('n', 'unit');
        $units = Unit::with('baseUnit:id,name,code')
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'ilike', "%{$s}%")->orWhere('code', 'ilike', "%{$s}%")))
            ->orderBy('name')->get()
            ->map(fn (Unit $u) => [
                ...$u->only('id', 'name', 'code', 'plural_name', 'base_unit_id', 'multiplier', 'is_active'),
                'base_unit' => $u->baseUnit?->name,
                'items_count' => (int) ($used[$u->code] ?? 0),
            ]);

        return Inertia::render('item/units/Index', ['units' => $units, 'filters' => $request->only('search')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $unit = Unit::create($this->validated($request));
        AuditLog::record('unit.created', $unit, "Created unit {$unit->name}");

        return back()->with('success', 'Unit created.');
    }

    public function update(Request $request, Unit $unit): RedirectResponse
    {
        $data = $this->validated($request, $unit);
        // Items keep the unit code; changing a code in use would leave them pointing at nothing.
        if ($data['code'] !== $unit->code && Item::where('unit', $unit->code)->exists()) {
            return back()->with('error', 'Items use this unit code, so it cannot change.');
        }

        $unit->update($data);
        AuditLog::record('unit.updated', $unit, "Updated unit {$unit->name}");

        return back()->with('success', 'Unit updated.');
    }

    public function destroy(Unit $unit): RedirectResponse
    {
        if (Item::where('unit', $unit->code)->exists()) {
            return back()->with('error', 'Items use this unit. Change them first.');
        }
        if (Unit::where('base_unit_id', $unit->id)->exists()) {
            return back()->with('error', 'Other units are based on this one.');
        }

        AuditLog::record('unit.deleted', $unit, "Deleted unit {$unit->name}");
        $unit->delete();

        return back()->with('success', 'Unit deleted.');
    }

    private function validated(Request $request, ?Unit $unit = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'code' => ['required', 'string', 'max:20', 'regex:/^[a-z0-9_-]+$/', Rule::unique('units', 'code')->ignore($unit?->id)],
            'plural_name' => ['nullable', 'string', 'max:40'],
            'base_unit_id' => ['nullable', 'integer', 'exists:units,id', Rule::notIn(array_filter([$unit?->id]))],
            'multiplier' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'is_active' => ['boolean'],
        ], [
            'code.regex' => 'Use lowercase letters, numbers, - or _ only.',
            'base_unit_id.not_in' => 'A unit cannot be based on itself.',
        ]);
    }
}
