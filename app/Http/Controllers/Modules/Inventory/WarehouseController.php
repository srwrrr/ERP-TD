<?php

namespace App\Http\Controllers\Modules\Inventory;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class WarehouseController extends Controller
{
    public function index(Request $request): Response
    {
        $ids = $request->user()->accessibleWarehouseIds();

        $warehouses = Warehouse::query()->with('branch:id,name')
            ->withSum('stocks as units', 'quantity')
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->orderBy('name')->get()
            ->map(fn (Warehouse $w) => [
                ...$w->only('id', 'code', 'name', 'address', 'city', 'phone', 'manager_name', 'is_active', 'is_default', 'branch_id'),
                'branch' => $w->branch?->name, 'units' => (int) $w->units,
            ]);

        return Inertia::render('inventory/warehouses/Index', [
            'warehouses' => $warehouses,
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $warehouse = Warehouse::create($this->validated($request));
        AuditLog::record('warehouse.created', $warehouse, "Created warehouse {$warehouse->code}");

        return back()->with('success', 'Warehouse created.');
    }

    public function update(Request $request, Warehouse $warehouse): RedirectResponse
    {
        $warehouse->update($this->validated($request, $warehouse));
        AuditLog::record('warehouse.updated', $warehouse, "Updated warehouse {$warehouse->code}");

        return back()->with('success', 'Warehouse updated.');
    }

    public function destroy(Warehouse $warehouse): RedirectResponse
    {
        if ($warehouse->stocks()->where('quantity', '>', 0)->exists()) {
            return back()->with('error', 'This warehouse still holds stock.');
        }

        AuditLog::record('warehouse.deleted', $warehouse, "Deleted warehouse {$warehouse->code}");
        $warehouse->stocks()->delete();
        $warehouse->delete();

        return back()->with('success', 'Warehouse deleted.');
    }

    private function validated(Request $request, ?Warehouse $warehouse = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('warehouses', 'code')->ignore($warehouse?->id)],
            'name' => ['required', 'string', 'max:120'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:30'],
            'manager_name' => ['nullable', 'string', 'max:120'],
            'is_active' => ['boolean'],
            'is_default' => ['boolean'],
        ]);
    }
}
