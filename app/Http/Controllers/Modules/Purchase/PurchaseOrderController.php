<?php

namespace App\Http\Controllers\Modules\Purchase;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PurchaseOrder;
use App\Models\Requisition;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\ReceivingService;
use App\Services\StockService;
use App\Support\ItemOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Flow: draft → approved → partial/received (via goods receipts). BASELINE: the creator may approve their own order. */
class PurchaseOrderController extends Controller
{
    public function index(Request $request): Response
    {
        $orders = PurchaseOrder::query()->with(['supplier:id,name', 'warehouse:id,name'])->withCount('items')
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('order_number', 'ilike', "%{$s}%")->orWhereHas('supplier', fn ($x) => $x->where('name', 'ilike', "%{$s}%"))))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->paginate(15)->withQueryString();

        return Inertia::render('purchase/orders/Index', [
            'orders' => $orders->through(fn (PurchaseOrder $o) => [
                ...$o->only('id', 'order_number', 'status', 'total'), 'supplier' => $o->supplier->name, 'warehouse' => $o->warehouse->name,
                'order_date' => $o->order_date->toDateString(), 'expected_date' => $o->expected_date?->toDateString(), 'lines' => $o->items_count,
            ]),
            'filters' => $request->only('search', 'status'),
        ]);
    }

    public function create(Request $request): Response
    {
        $requisition = $request->integer('requisition_id') ? Requisition::with('items')->where('status', 'approved')->find($request->integer('requisition_id')) : null;
        $options = collect(ItemOptions::all('purchase'));

        return Inertia::render('purchase/orders/Create', [
            'suppliers' => Supplier::where('status', 'active')->orderBy('name')->get(['id', 'name', 'supplier_code']),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
            'items' => $options,
            'prefill' => $requisition ? [
                'requisition_id' => $requisition->id, 'warehouse_id' => $requisition->warehouse_id,
                'items' => $requisition->items->map(fn ($l) => [
                    'item_id' => $l->item_id, 'item_variant_id' => $l->item_variant_id, 'quantity' => $l->quantity,
                    'unit_cost' => $options->firstWhere('id', $l->item_id)['price'] ?? 0,
                ]),
            ] : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'requisition_id' => ['nullable', 'exists:requisitions,id'],
            'order_date' => ['required', 'date'],
            'expected_date' => ['nullable', 'date', 'after_or_equal:order_date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'exists:items,id'],
            'items.*.item_variant_id' => ['nullable', 'exists:item_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
        ]);

        $order = DB::transaction(function () use ($data, $request) {
            $order = PurchaseOrder::create([
                ...collect($data)->except('items')->all(), 'order_number' => StockService::reference('PO', 'purchase_orders'),
                'created_by' => $request->user()->id,
                'total' => collect($data['items'])->sum(fn ($l) => $l['quantity'] * $l['unit_cost']),
            ]);
            $order->items()->createMany($data['items']);
            if (! empty($data['requisition_id'])) {
                Requisition::whereKey($data['requisition_id'])->update(['status' => 'ordered']);
            }

            return $order;
        });

        AuditLog::record('purchase-order.created', $order, "Purchase order {$order->order_number} created", ['total' => $order->total]);

        return to_route('purchase.orders.show', $order)->with('success', "Order {$order->order_number} created as a draft.");
    }

    public function show(Request $request, PurchaseOrder $order): Response
    {
        $order->load(['supplier', 'warehouse:id,name', 'creator:id,name', 'items.item:id,name,sku', 'items.variant:id,name', 'receipts:id,purchase_order_id,receipt_number,created_at']);

        return Inertia::render('purchase/orders/Show', [
            'order' => [
                ...$order->only('id', 'order_number', 'status', 'total', 'notes'), 'order_date' => $order->order_date->toDateString(),
                'expected_date' => $order->expected_date?->toDateString(), 'warehouse' => $order->warehouse->name, 'created_by' => $order->creator?->name,
                'supplier' => $order->supplier->only('id', 'name', 'supplier_code', 'phone'),
                'items' => $order->items->map(fn ($l) => [
                    'id' => $l->id, 'item' => $l->item->name, 'sku' => $l->item->sku, 'variant' => $l->variant?->name,
                    'quantity' => $l->quantity, 'received' => $l->received_quantity, 'remaining' => $l->quantity - $l->received_quantity, 'unit_cost' => $l->unit_cost,
                ]),
                'receipts' => $order->receipts->map(fn ($r) => ['id' => $r->id, 'receipt_number' => $r->receipt_number, 'at' => $r->created_at->toIso8601String()]),
            ],
            'can' => [
                'approve' => $request->user()->hasPermission('purchase.orders.approve'),
                'receive' => $request->user()->hasPermission('purchase.orders.receive'),
                'cancel' => $request->user()->hasPermission('purchase.orders.cancel'),
            ],
        ]);
    }

    public function approve(Request $request, PurchaseOrder $order): RedirectResponse
    {
        if ($order->status !== 'draft') {
            return back()->with('error', 'Only draft orders can be approved.');
        }

        $order->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()]);
        AuditLog::record('purchase-order.approved', $order, "Purchase order {$order->order_number} approved");

        return back()->with('success', 'Order approved.');
    }

    public function cancel(PurchaseOrder $order): RedirectResponse
    {
        if (! in_array($order->status, ['draft', 'approved'], true)) {
            return back()->with('error', 'Orders that have received goods cannot be cancelled.');
        }

        $order->update(['status' => 'cancelled']);
        AuditLog::record('purchase-order.cancelled', $order, "Purchase order {$order->order_number} cancelled");

        return back()->with('success', 'Order cancelled.');
    }

    public function receive(Request $request, PurchaseOrder $order, ReceivingService $receiving): RedirectResponse
    {
        $data = $request->validate([
            'supplier_challan' => ['nullable', 'string', 'max:80'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.purchase_order_item_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'integer', 'min:0'],
        ]);

        $receipt = $receiving->receive($order, $request->user(), $data['lines'], $data['supplier_challan'] ?? null);
        AuditLog::record('goods.received', $receipt, "Goods receipt {$receipt->receipt_number} for {$order->order_number}");

        return back()->with('success', "Receipt {$receipt->receipt_number} saved. Stock updated.");
    }
}
