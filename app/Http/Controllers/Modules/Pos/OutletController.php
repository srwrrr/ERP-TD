<?php

namespace App\Http\Controllers\Modules\Pos;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Counter;
use App\Models\Outlet;
use App\Models\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OutletController extends Controller
{
    public function index(Request $request): Response
    {
        $ids = $request->user()->accessibleWarehouseIds();

        return Inertia::render('pos/outlets/Index', [
            'outlets' => Outlet::with(['branch:id,name', 'warehouse:id,name'])->withCount('counters')
                ->when($ids !== null, fn ($q) => $q->whereIn('warehouse_id', $ids))->orderBy('name')->get(),
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $outlet = Outlet::create($this->validated($request));
        AuditLog::record('outlet.created', $outlet, "Created outlet {$outlet->code}");

        return back()->with('success', 'Outlet created.');
    }

    public function update(Request $request, Outlet $outlet): RedirectResponse
    {
        $outlet->update($this->validated($request, $outlet));
        AuditLog::record('outlet.updated', $outlet, "Updated outlet {$outlet->code}");

        return back()->with('success', 'Outlet updated.');
    }

    public function destroy(Outlet $outlet): RedirectResponse
    {
        if (Counter::where('outlet_id', $outlet->id)->whereHas('sessions')->exists()) {
            return back()->with('error', 'This outlet has session history. Mark it inactive instead.');
        }

        AuditLog::record('outlet.deleted', $outlet, "Deleted outlet {$outlet->code}");
        $outlet->counters()->delete();
        $outlet->delete();

        return back()->with('success', 'Outlet deleted.');
    }

    private function validated(Request $request, ?Outlet $outlet = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('outlets', 'code')->ignore($outlet?->id)],
            'name' => ['required', 'string', 'max:120'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ]);
    }
}
