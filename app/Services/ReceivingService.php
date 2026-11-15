<?php

namespace App\Services;

use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** BASELINE goods receiving: stock is added the moment a receipt is saved; partial receipts are allowed. */
class ReceivingService
{
    public function __construct(private StockService $stock)
    {
    }

    /** @param array<int,array{purchase_order_item_id:int, quantity:int}> $lines */
    public function receive(PurchaseOrder $order, User $user, array $lines, ?string $challan = null): GoodsReceipt
    {
        if (! in_array($order->status, ['approved', 'partial'], true)) {
            throw ValidationException::withMessages(['order' => 'Only approved orders can be received.']);
        }

        return DB::transaction(function () use ($order, $user, $lines, $challan) {
            $order->load('items');

            $receipt = GoodsReceipt::create([
                'receipt_number' => StockService::reference('GRN', 'goods_receipts'),
                'purchase_order_id' => $order->id, 'supplier_id' => $order->supplier_id,
                'warehouse_id' => $order->warehouse_id, 'received_by' => $user->id, 'supplier_challan' => $challan,
            ]);

            $any = false;
            foreach ($lines as $i => $line) {
                $qty = (int) $line['quantity'];
                if ($qty <= 0) {
                    continue;
                }
                $poItem = $order->items->firstWhere('id', (int) $line['purchase_order_item_id']);
                if (! $poItem) {
                    throw ValidationException::withMessages(["lines.{$i}.purchase_order_item_id" => 'This line does not belong to the order.']);
                }
                $remaining = $poItem->quantity - $poItem->received_quantity;
                if ($qty > $remaining) {
                    throw ValidationException::withMessages(["lines.{$i}.quantity" => "Only {$remaining} still to receive."]);
                }

                $receipt->items()->create([
                    'purchase_order_item_id' => $poItem->id, 'item_id' => $poItem->item_id,
                    'item_variant_id' => $poItem->item_variant_id, 'quantity' => $qty, 'unit_cost' => $poItem->unit_cost,
                ]);
                $poItem->increment('received_quantity', $qty);
                $this->stock->change($order->warehouse_id, $poItem->item_id, $poItem->item_variant_id, $qty, 'purchase_receipt', $receipt);
                $any = true;
            }

            if (! $any) {
                throw ValidationException::withMessages(['lines' => 'Enter a quantity for at least one line.']);
            }

            $fully = $order->items()->get()->every(fn ($i) => $i->received_quantity >= $i->quantity);
            $order->update(['status' => $fully ? 'received' : 'partial']);

            return $receipt;
        });
    }
}
