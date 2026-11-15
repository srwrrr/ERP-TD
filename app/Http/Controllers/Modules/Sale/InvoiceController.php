<?php

namespace App\Http\Controllers\Modules\Sale;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Warehouse;
use App\Services\InvoiceService;
use App\Support\ItemOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    public const METHODS = ['cash', 'card', 'mobile', 'bank'];

    public function index(Request $request): Response
    {
        $user = $request->user();

        $invoices = Invoice::query()->with(['customer:id,name', 'warehouse:id,name'])
            ->tap(fn ($q) => $user->scopeQuery($q, 'sale.direct-invoices.view'))
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('invoice_number', 'ilike', "%{$s}%")->orWhereHas('customer', fn ($c) => $c->where('name', 'ilike', "%{$s}%"))))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('payment_status'), fn ($q, $s) => $q->where('payment_status', $s))
            ->when($request->input('source'), fn ($q, $s) => $q->where('source', $s))
            ->when($request->input('from'), fn ($q, $d) => $q->whereDate('sale_date', '>=', $d))
            ->when($request->input('to'), fn ($q, $d) => $q->whereDate('sale_date', '<=', $d))
            ->latest('id')->paginate(15)->withQueryString();

        $totals = Invoice::query()->where('status', 'approved')->tap(fn ($q) => $user->scopeQuery($q, 'sale.direct-invoices.view'));

        return Inertia::render('sale/invoices/Index', [
            'invoices' => $invoices->through(fn (Invoice $i) => [
                ...$i->only('id', 'invoice_number', 'status', 'payment_status', 'source', 'grand_total', 'paid_amount', 'due_amount'),
                'date' => $i->sale_date->toDateString(), 'customer' => $i->customer->name, 'warehouse' => $i->warehouse->name,
            ]),
            'summary' => [
                'count' => (clone $totals)->count(), 'sales' => (float) (clone $totals)->sum('grand_total'),
                'due' => (float) (clone $totals)->sum('due_amount'),
            ],
            'filters' => $request->only('search', 'status', 'payment_status', 'source', 'from', 'to'),
        ]);
    }

    public function create(Request $request): Response
    {
        $ids = $request->user()->accessibleWarehouseIds();

        return Inertia::render('sale/invoices/Create', [
            'warehouses' => Warehouse::where('is_active', true)->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('name')->get(['id', 'name', 'code', 'branch_id']),
            'customers' => Customer::where('status', 'active')->orderBy('is_walk_in', 'desc')->orderBy('name')->limit(500)
                ->get(['id', 'name', 'customer_code', 'phone', 'is_walk_in', 'credit_limit', 'current_balance']),
            'items' => ItemOptions::all('sale'),
            'stock' => ItemOptions::stockMap($ids),
            'methods' => self::METHODS,
        ]);
    }

    public function store(Request $request, InvoiceService $service): RedirectResponse
    {
        $ids = $request->user()->accessibleWarehouseIds();

        $data = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'warehouse_id' => ['required', 'exists:warehouses,id', fn ($a, $v, $fail) => $ids !== null && ! in_array((int) $v, $ids, true) ? $fail('You do not have access to this warehouse.') : null],
            'sale_date' => ['required', 'date'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'is_cod' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'exists:items,id'],
            'items.*.item_variant_id' => ['nullable', 'exists:item_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'payments' => ['array'],
            'payments.*.method' => ['required', 'in:'.implode(',', self::METHODS)],
            'payments.*.amount' => ['required', 'numeric', 'min:0'],
            'payments.*.reference' => ['nullable', 'string', 'max:80'],
        ]);

        $data['branch_id'] = Warehouse::whereKey($data['warehouse_id'])->value('branch_id');
        $invoice = $service->create($request->user(), $data);

        AuditLog::record('invoice.created', $invoice, "Invoice {$invoice->invoice_number}", ['total' => $invoice->grand_total]);

        return to_route('sale.invoices.show', $invoice)->with('success', "Invoice {$invoice->invoice_number} created.");
    }

    public function show(Request $request, Invoice $invoice): Response
    {
        $this->authorizeRecord($request, $invoice, 'sale.direct-invoices.view');
        $invoice->load(['customer', 'warehouse:id,name', 'creator:id,name', 'items.item:id,name,sku', 'items.variant:id,name', 'payments', 'returns:id,invoice_id,return_number,status,refund_amount']);

        return Inertia::render('sale/invoices/Show', [
            'invoice' => [
                ...$invoice->only('id', 'invoice_number', 'status', 'payment_status', 'source', 'subtotal', 'discount', 'grand_total', 'paid_amount', 'due_amount', 'is_cod', 'notes'),
                'date' => $invoice->sale_date->toDateString(), 'warehouse' => $invoice->warehouse->name, 'created_by' => $invoice->creator?->name,
                'customer' => ['id' => $invoice->customer->id, 'name' => $invoice->customer->name, 'phone' => $invoice->customer->phone, 'code' => $invoice->customer->customer_code],
                'items' => $invoice->items->map(fn ($l) => [
                    'id' => $l->id, 'item' => $l->item->name, 'sku' => $l->item->sku, 'variant' => $l->variant?->name, 'quantity' => $l->quantity,
                    'unit_price' => $l->unit_price, 'discount' => $l->discount, 'line_total' => $l->line_total, 'returned' => $l->returned_quantity,
                ]),
                'payments' => $invoice->payments->map(fn ($p) => ['id' => $p->id, 'method' => $p->method, 'amount' => $p->amount, 'reference' => $p->reference, 'at' => $p->paid_at?->toIso8601String()]),
                'returns' => $invoice->returns,
            ],
            'can' => [
                'cancel' => $request->user()->hasPermission('sale.direct-invoices.cancel'),
                'return' => $request->user()->hasPermission('sale.returns.create'),
            ],
        ]);
    }

    public function cancel(Request $request, Invoice $invoice, InvoiceService $service): RedirectResponse
    {
        $this->authorizeRecord($request, $invoice, 'sale.direct-invoices.cancel');
        $service->cancel($invoice);
        AuditLog::record('invoice.cancelled', $invoice, "Invoice {$invoice->invoice_number} cancelled");

        return back()->with('success', 'Invoice cancelled and stock restored.');
    }

    /** A record outside the user's data scope looks like it does not exist (404). */
    private function authorizeRecord(Request $request, Invoice $invoice, string $slug): void
    {
        abort_unless($request->user()->canAccessRecord($slug, $invoice->warehouse_id, $invoice->created_by), 404);
    }
}
