<?php

namespace App\Http\Controllers\Modules\Purchase;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Requisition;
use App\Models\Warehouse;
use App\Services\StockService;
use App\Support\ItemOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** A request from a store or department to buy stock. BASELINE: the requester may approve their own requisition. */
class RequisitionController extends Controller
{
    public function index(Request $request): Response
    {
        $requisitions = Requisition::query()->with(['requester:id,name', 'warehouse:id,name'])->withCount('items')->withSum('items as total_quantity', 'quantity')
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->paginate(15)->withQueryString();

        return Inertia::render('purchase/requisitions/Index', [
            'requisitions' => $requisitions->through(fn (Requisition $r) => [
                ...$r->only('id', 'requisition_number', 'status', 'notes'), 'requester' => $r->requester->name, 'warehouse' => $r->warehouse->name,
                'required_date' => $r->required_date?->toDateString(), 'lines' => $r->items_count, 'quantity' => (int) $r->total_quantity,
                'at' => $r->created_at->toIso8601String(),
            ]),
            'can' => ['approve' => $request->user()->hasPermission('purchase.requisitions.approve'), 'reject' => $request->user()->hasPermission('purchase.requisitions.reject')],
            'filters' => $request->only('status'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('purchase/requisitions/Create', [
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
            'items' => collect(ItemOptions::all('purchase'))->map(fn ($i) => ['id' => $i['id'], 'name' => $i['name'], 'sku' => $i['sku'], 'variants' => $i['variants']->map->only('id', 'name', 'sku')]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'required_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'exists:items,id'],
            'items.*.item_variant_id' => ['nullable', 'exists:item_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        $requisition = DB::transaction(function () use ($data, $request) {
            $r = Requisition::create([
                'requisition_number' => StockService::reference('REQ', 'requisitions'), 'requested_by' => $request->user()->id,
                'warehouse_id' => $data['warehouse_id'], 'required_date' => $data['required_date'] ?? null, 'notes' => $data['notes'] ?? null,
            ]);
            $r->items()->createMany($data['items']);

            return $r;
        });

        AuditLog::record('requisition.created', $requisition, "Requisition {$requisition->requisition_number} created");

        return to_route('purchase.requisitions.index')->with('success', "Requisition {$requisition->requisition_number} submitted.");
    }

    public function approve(Request $request, Requisition $requisition): RedirectResponse
    {
        return $this->decide($request, $requisition, 'approved');
    }

    public function reject(Request $request, Requisition $requisition): RedirectResponse
    {
        return $this->decide($request, $requisition, 'rejected');
    }

    private function decide(Request $request, Requisition $requisition, string $status): RedirectResponse
    {
        if ($requisition->status !== 'pending') {
            return back()->with('error', 'Only pending requisitions can be decided.');
        }

        $requisition->update(['status' => $status, 'approved_by' => $request->user()->id, 'approved_at' => now()]);
        AuditLog::record("requisition.{$status}", $requisition, "Requisition {$requisition->requisition_number} {$status}");

        return back()->with('success', "Requisition {$status}.");
    }
}
