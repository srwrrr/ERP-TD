<?php

namespace App\Http\Controllers\Modules\Sale;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\SaleReturn;
use App\Models\ApprovalRequest;
use App\Services\ApprovalService;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Customer returns. A return is requested against an invoice, then approved (stock goes back, the customer's
 * unpaid balance is reduced) or rejected. BASELINE: the requester may also approve their own return.
 */
class SaleReturnController extends Controller
{
    public const REASONS = ['defective', 'wrong_item', 'changed_mind', 'damaged_in_transit', 'other'];

    public function index(Request $request, ApprovalService $approvals): Response
    {
        $user = $request->user();

        $returns = SaleReturn::query()->with(['invoice:id,invoice_number', 'customer:id,name', 'requester:id,name'])
            ->tap(fn ($q) => $user->scopeQuery($q, 'sale.returns.view', 'warehouse_id', 'requested_by'))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->paginate(15)->withQueryString();

        $pending = ApprovalRequest::where(['action' => 'sale.return', 'subject_type' => 'SaleReturn', 'status' => 'pending'])
            ->whereIn('subject_id', $returns->pluck('id'))->get()->keyBy('subject_id');

        return Inertia::render('sale/returns/Index', [
            'returns' => $returns->through(fn (SaleReturn $r) => [
                ...$r->only('id', 'return_number', 'status', 'reason', 'refund_amount'),
                'tier' => $pending[$r->id]->tier ?? null,
                'blocked' => isset($pending[$r->id]) ? $approvals->blockReason($user, $pending[$r->id]) : null,
                'invoice' => $r->invoice->invoice_number, 'invoice_id' => $r->invoice_id, 'customer' => $r->customer->name,
                'requested_by' => $r->requester?->name, 'at' => $r->created_at->toIso8601String(),
            ]),
            'counts' => [
                'pending' => SaleReturn::where('status', 'pending')->count(), 'approved' => SaleReturn::where('status', 'approved')->count(),
                'rejected' => SaleReturn::where('status', 'rejected')->count(),
            ],
            'can' => ['approve' => $request->user()->hasPermission('sale.returns.approve'), 'reject' => $request->user()->hasPermission('sale.returns.reject')],
            'filters' => $request->only('status'),
        ]);
    }

    public function create(Request $request): Response
    {
        $invoice = Invoice::with(['customer:id,name', 'items.item:id,name,sku', 'items.variant:id,name'])->findOrFail($request->integer('invoice_id'));
        $ids = $request->user()->accessibleWarehouseIds();
        abort_if($invoice->status !== 'approved' || ($ids !== null && ! in_array($invoice->warehouse_id, $ids, true)), 404);

        return Inertia::render('sale/returns/Create', [
            'invoice' => [
                ...$invoice->only('id', 'invoice_number'), 'customer' => $invoice->customer->name, 'date' => $invoice->sale_date->toDateString(),
                'items' => $invoice->items->map(fn ($l) => [
                    'id' => $l->id, 'item' => $l->item->name, 'sku' => $l->item->sku, 'variant' => $l->variant?->name,
                    'sold' => $l->quantity, 'returned' => $l->returned_quantity, 'available' => $l->quantity - $l->returned_quantity,
                    'unit' => round($l->line_total / $l->quantity, 2),
                ])->filter(fn ($l) => $l['available'] > 0)->values(),
            ],
            'reasons' => self::REASONS,
        ]);
    }

    public function store(Request $request, ApprovalService $approvals): RedirectResponse
    {
        $data = $request->validate([
            'invoice_id' => ['required', 'exists:invoices,id'],
            'reason' => ['required', 'in:'.implode(',', self::REASONS)],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.invoice_item_id' => ['required', 'exists:invoice_items,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        $return = DB::transaction(function () use ($data, $request, $approvals) {
            $invoice = Invoice::findOrFail($data['invoice_id']);
            if ($invoice->status !== 'approved') {
                throw ValidationException::withMessages(['invoice_id' => 'Only approved invoices can have returns.']);
            }

            $return = SaleReturn::create([
                'return_number' => StockService::reference('RET', 'sale_returns'), 'invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id, 'warehouse_id' => $invoice->warehouse_id, 'reason' => $data['reason'],
                'notes' => $data['notes'] ?? null, 'requested_by' => $request->user()->id,
            ]);

            $total = 0;
            foreach ($data['items'] as $i => $line) {
                $ii = InvoiceItem::where('invoice_id', $invoice->id)->find($line['invoice_item_id']);
                if (! $ii) {
                    throw ValidationException::withMessages(["items.{$i}.invoice_item_id" => 'This line is not on the invoice.']);
                }
                $pending = (int) DB::table('sale_return_items as ri')->join('sale_returns as r', 'r.id', '=', 'ri.sale_return_id')
                    ->where('ri.invoice_item_id', $ii->id)->whereIn('r.status', ['pending'])->sum('ri.quantity');
                $available = $ii->quantity - $ii->returned_quantity - $pending;
                if ($line['quantity'] > $available) {
                    throw ValidationException::withMessages(["items.{$i}.quantity" => "Only {$available} can still be returned."]);
                }
                $amount = round($ii->line_total / $ii->quantity * $line['quantity'], 2);
                $return->items()->create([
                    'invoice_item_id' => $ii->id, 'item_id' => $ii->item_id, 'item_variant_id' => $ii->item_variant_id,
                    'quantity' => $line['quantity'], 'amount' => $amount,
                ]);
                $total += $amount;
            }
            $return->update(['refund_amount' => $total]);
            $approvals->request($return, 'sale.return', $total, $request->user());

            return $return;
        });

        AuditLog::record('return.requested', $return, "Return {$return->return_number} requested");

        return to_route('sale.returns.index')->with('success', "Return {$return->return_number} requested.");
    }

    public function approve(Request $request, SaleReturn $return, StockService $stock, ApprovalService $approvals): RedirectResponse
    {
        abort_unless($request->user()->canAccessRecord('sale.returns.approve', $return->warehouse_id, $return->requested_by), 404);
        if ($return->status !== 'pending') {
            return back()->with('error', 'Only pending returns can be approved.');
        }

        $approval = $approvals->for($return, 'sale.return', (float) $return->refund_amount, $return->requested_by);
        if ($reason = $approvals->blockReason($request->user(), $approval)) {
            return back()->with('error', $reason);
        }

        DB::transaction(function () use ($return, $request, $stock, $approvals, $approval) {
            $approvals->approve($approval, $request->user());
            $return->load('items');
            foreach ($return->items as $line) {
                $stock->change($return->warehouse_id, $line->item_id, $line->item_variant_id, $line->quantity, 'sale_return', $return);
                InvoiceItem::whereKey($line->invoice_item_id)->increment('returned_quantity', $line->quantity);
            }

            // The refund first cancels out anything the customer still owes on this invoice.
            $invoice = Invoice::lockForUpdate()->find($return->invoice_id);
            $offset = min((float) $invoice->due_amount, (float) $return->refund_amount);
            if ($offset > 0) {
                $invoice->update(['due_amount' => $invoice->due_amount - $offset]);
                Customer::whereKey($return->customer_id)->decrement('current_balance', $offset);
            }

            $return->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()]);
        });

        AuditLog::record('return.approved', $return, "Return {$return->return_number} approved");

        return back()->with('success', 'Return approved. Stock restored.');
    }

    public function reject(Request $request, SaleReturn $return, ApprovalService $approvals): RedirectResponse
    {
        if ($return->status !== 'pending') {
            return back()->with('error', 'Only pending returns can be rejected.');
        }

        $approvals->reject($approvals->for($return, 'sale.return', (float) $return->refund_amount, $return->requested_by), $request->user());

        $return->update(['status' => 'rejected', 'approved_by' => $request->user()->id, 'approved_at' => now()]);
        AuditLog::record('return.rejected', $return, "Return {$return->return_number} rejected");

        return back()->with('success', 'Return rejected.');
    }
}
