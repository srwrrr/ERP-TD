<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Item;
use App\Models\ItemVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * BASELINE invoicing: an invoice is approved the moment it is saved, stock is deducted immediately,
 * and the customer's balance moves by the unpaid amount. There is no approval step.
 */
class InvoiceService
{
    public function __construct(private StockService $stock)
    {
    }

    /**
     * @param array{customer_id:int, warehouse_id:int, sale_date?:string, discount?:float, notes?:?string, is_cod?:bool,
     *              source?:string, pos_session_id?:?int, branch_id?:?int,
     *              items:array<int,array{item_id:int,item_variant_id?:?int,quantity:int,unit_price:float,discount?:float}>,
     *              payments?:array<int,array{method:string,amount:float,reference?:?string}>} $data
     */
    public function create(User $user, array $data): Invoice
    {
        return DB::transaction(function () use ($user, $data) {
            $customer = Customer::query()->lockForUpdate()->findOrFail($data['customer_id']);

            $lines = [];
            $subtotal = 0.0;
            foreach ($data['items'] as $i => $line) {
                $item = Item::findOrFail($line['item_id']);
                $variant = ! empty($line['item_variant_id']) ? ItemVariant::findOrFail($line['item_variant_id']) : null;
                if ($item->has_variants && ! $variant) {
                    throw ValidationException::withMessages(["items.{$i}.item_variant_id" => "Pick a variant for {$item->name}."]);
                }

                $qty = (int) $line['quantity'];
                $lineDiscount = (float) ($line['discount'] ?? 0);
                $total = round($qty * (float) $line['unit_price'] - $lineDiscount, 2);
                if ($total < 0) {
                    throw ValidationException::withMessages(["items.{$i}.discount" => 'Discount is larger than the line total.']);
                }

                $lines[] = [
                    'item_id' => $item->id, 'item_variant_id' => $variant?->id, 'quantity' => $qty,
                    'unit_price' => $line['unit_price'], 'discount' => $lineDiscount, 'line_total' => $total,
                    'unit_cost' => $variant?->purchasing_price ?? $item->purchasing_price,
                ];
                $subtotal += $total;
            }

            $discount = (float) ($data['discount'] ?? 0);
            $grand = round($subtotal - $discount, 2);
            if ($grand < 0) {
                throw ValidationException::withMessages(['discount' => 'Discount is larger than the invoice total.']);
            }

            $payments = collect($data['payments'] ?? [])->filter(fn ($p) => (float) $p['amount'] > 0)->values();
            $paid = round((float) $payments->sum('amount'), 2);
            if ($paid > $grand) {
                throw ValidationException::withMessages(['payments' => 'Payments are more than the invoice total.']);
            }
            $due = round($grand - $paid, 2);

            if ($due > 0) {
                if ($customer->is_walk_in) {
                    throw ValidationException::withMessages(['payments' => 'Walk-in customers must pay in full. Choose a registered customer to sell on credit.']);
                }
                if ($customer->current_balance + $due > $customer->credit_limit) {
                    throw ValidationException::withMessages(['customer_id' => 'Credit limit exceeded for this customer.']);
                }
            }

            $invoice = Invoice::create([
                'invoice_number' => StockService::reference('INV', 'invoices'),
                'sale_date' => $data['sale_date'] ?? today()->toDateString(),
                'customer_id' => $customer->id, 'warehouse_id' => $data['warehouse_id'], 'branch_id' => $data['branch_id'] ?? null,
                'pos_session_id' => $data['pos_session_id'] ?? null, 'source' => $data['source'] ?? 'direct',
                'status' => 'approved', 'payment_status' => $due == 0 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'),
                'subtotal' => $subtotal, 'discount' => $discount, 'grand_total' => $grand,
                'paid_amount' => $paid, 'due_amount' => $due, 'is_cod' => $data['is_cod'] ?? false,
                'notes' => $data['notes'] ?? null, 'created_by' => $user->id,
            ]);

            foreach ($lines as $line) {
                $invoice->items()->create($line);
                $this->stock->change((int) $data['warehouse_id'], $line['item_id'], $line['item_variant_id'], -$line['quantity'], 'sale', $invoice);
            }
            foreach ($payments as $p) {
                $invoice->payments()->create([...$p, 'received_by' => $user->id]);
            }

            if ($due > 0) {
                $customer->increment('current_balance', $due);
            }

            return $invoice->load('items', 'payments');
        });
    }

    /** Puts the goods back into stock and removes the unpaid amount from the customer's balance. */
    public function cancel(Invoice $invoice): void
    {
        if ($invoice->status === 'cancelled') {
            throw ValidationException::withMessages(['invoice' => 'This invoice is already cancelled.']);
        }
        if ($invoice->returns()->where('status', 'approved')->exists()) {
            throw ValidationException::withMessages(['invoice' => 'This invoice has approved returns and cannot be cancelled.']);
        }

        DB::transaction(function () use ($invoice) {
            foreach ($invoice->items as $line) {
                $this->stock->change($invoice->warehouse_id, $line->item_id, $line->item_variant_id, $line->quantity, 'sale_cancel', $invoice);
            }
            if ($invoice->due_amount > 0) {
                Customer::whereKey($invoice->customer_id)->decrement('current_balance', $invoice->due_amount);
            }
            $invoice->update(['status' => 'cancelled', 'due_amount' => 0]);
        });
    }
}
