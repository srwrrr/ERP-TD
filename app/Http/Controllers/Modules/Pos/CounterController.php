<?php

namespace App\Http\Controllers\Modules\Pos;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Counter;
use App\Models\Outlet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CounterController extends Controller
{
    public function index(Request $request): Response
    {
        $ids = $request->user()->accessibleWarehouseIds();
        $outletScope = fn ($q) => $q->when($ids !== null, fn ($w) => $w->whereIn('warehouse_id', $ids));

        return Inertia::render('pos/counters/Index', [
            'counters' => Counter::with('outlet:id,name')->whereHas('outlet', $outletScope)->orderBy('outlet_id')->orderBy('code')->get()
                ->map(fn ($c) => [...$c->only('id', 'outlet_id', 'code', 'name', 'is_active'), 'outlet' => $c->outlet->name]),
            'outlets' => Outlet::where('is_active', true)->tap($outletScope)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $counter = Counter::create($this->validated($request));
        AuditLog::record('counter.created', $counter, "Created counter {$counter->code}");

        return back()->with('success', 'Counter created.');
    }

    public function update(Request $request, Counter $counter): RedirectResponse
    {
        $counter->update($this->validated($request, $counter));
        AuditLog::record('counter.updated', $counter, "Updated counter {$counter->code}");

        return back()->with('success', 'Counter updated.');
    }

    public function destroy(Counter $counter): RedirectResponse
    {
        if ($counter->sessions()->exists()) {
            return back()->with('error', 'This counter has session history. Mark it inactive instead.');
        }

        AuditLog::record('counter.deleted', $counter, "Deleted counter {$counter->code}");
        $counter->delete();

        return back()->with('success', 'Counter deleted.');
    }

    private function validated(Request $request, ?Counter $counter = null): array
    {
        return $request->validate([
            'outlet_id' => ['required', 'exists:outlets,id'],
            'code' => ['required', 'string', 'max:20', Rule::unique('counters', 'code')->where('outlet_id', $request->input('outlet_id'))->ignore($counter?->id)],
            'name' => ['required', 'string', 'max:120'],
            'is_active' => ['boolean'],
        ]);
    }
}
