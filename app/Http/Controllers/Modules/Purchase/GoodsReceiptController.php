<?php

namespace App\Http\Controllers\Modules\Purchase;

use App\Http\Controllers\Controller;
use App\Models\GoodsReceipt;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GoodsReceiptController extends Controller
{
    public function index(Request $request): Response
    {
        $receipts = GoodsReceipt::query()->with(['supplier:id,name', 'warehouse:id,name', 'purchaseOrder:id,order_number', 'receiver:id,name'])
            ->withSum('items as units', 'quantity')
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('receipt_number', 'ilike', "%{$s}%")->orWhere('supplier_challan', 'ilike', "%{$s}%")))
            ->latest('id')->paginate(15)->withQueryString();

        return Inertia::render('purchase/receipts/Index', [
            'receipts' => $receipts->through(fn (GoodsReceipt $r) => [
                ...$r->only('id', 'receipt_number', 'supplier_challan'), 'supplier' => $r->supplier->name, 'warehouse' => $r->warehouse->name,
                'order' => $r->purchaseOrder->order_number, 'order_id' => $r->purchase_order_id, 'units' => (int) $r->units,
                'received_by' => $r->receiver?->name, 'at' => $r->created_at->toIso8601String(),
            ]),
            'filters' => $request->only('search'),
        ]);
    }
}
