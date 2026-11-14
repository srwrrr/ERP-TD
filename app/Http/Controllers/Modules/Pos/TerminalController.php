<?php

namespace App\Http\Controllers\Modules\Pos;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\PosSession;
use App\Services\InvoiceService;
use App\Support\ItemOptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TerminalController extends Controller
{
    public const METHODS = ['cash', 'card', 'mobile'];

    public function show(Request $request): Response|RedirectResponse
    {
        $session = PosSession::with('counter.outlet')->where('user_id', $request->user()->id)->where('status', 'open')->first();

        if (! $session) {
            return to_route('pos.sessions.index')->with('error', 'Open a counter session before using the terminal.');
        }

        $warehouseId = $session->counter->outlet->warehouse_id;

        return Inertia::render('pos/terminal/Show', [
            'session' => [...$session->only('id', 'session_number'), 'counter' => $session->counter->name, 'outlet' => $session->counter->outlet->name],
            'items' => ItemOptions::all('sale'),
            'stock' => ItemOptions::stockMap([$warehouseId]),
            'warehouseId' => $warehouseId,
            'walkIn' => $this->walkIn()->only('id', 'name'),
            'customers' => Customer::where('status', 'active')->where('is_walk_in', false)->orderBy('name')->limit(300)->get(['id', 'name', 'phone', 'customer_code']),
            'methods' => self::METHODS,
            'recent' => $session->invoices()->latest('id')->take(8)->get(['id', 'invoice_number', 'grand_total', 'status']),
        ]);
    }

    public function checkout(Request $request, InvoiceService $service): RedirectResponse
    {
        $session = PosSession::with('counter.outlet')->where('user_id', $request->user()->id)->where('status', 'open')->first();
        if (! $session) {
            return to_route('pos.sessions.index')->with('error', 'Your session is closed. Open a new one to continue selling.');
        }

        $data = $request->validate([
            'customer_id' => ['nullable', 'exists:customers,id'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_id' => ['required', 'exists:items,id'],
            'items.*.item_variant_id' => ['nullable', 'exists:item_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'payments' => ['required', 'array', 'min:1'],
            'payments.*.method' => ['required', 'in:'.implode(',', self::METHODS)],
            'payments.*.amount' => ['required', 'numeric', 'min:0'],
            'payments.*.reference' => ['nullable', 'string', 'max:80'],
        ]);

        $outlet = $session->counter->outlet;
        $invoice = $service->create($request->user(), [
            ...$data, 'customer_id' => $data['customer_id'] ?? $this->walkIn()->id, 'warehouse_id' => $outlet->warehouse_id,
            'branch_id' => $outlet->branch_id, 'sale_date' => today()->toDateString(), 'source' => 'pos', 'pos_session_id' => $session->id,
        ]);

        AuditLog::record('pos.sale', $invoice, "POS sale {$invoice->invoice_number}", ['total' => $invoice->grand_total]);

        return back()->with('success', "Sale {$invoice->invoice_number} completed: ৳".number_format((float) $invoice->grand_total, 2));
    }

    private function walkIn(): Customer
    {
        return Customer::firstOrCreate(['is_walk_in' => true], ['customer_code' => 'CUS-WALKIN', 'name' => 'Walk-in customer', 'status' => 'active']);
    }
}
