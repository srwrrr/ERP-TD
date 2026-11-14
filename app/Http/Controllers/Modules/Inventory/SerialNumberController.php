<?php

namespace App\Http\Controllers\Modules\Inventory;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\SerialNumber;
use App\Models\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SerialNumberController extends Controller
{
    public const STATUSES = ['in_stock', 'sold', 'in_rma', 'scrapped'];

    public function index(Request $request): Response
    {
        $ids = $request->user()->accessibleWarehouseIds();

        $serials = SerialNumber::query()
            ->with(['item:id,name,sku', 'warehouse:id,name'])
            ->when($ids !== null, fn ($q) => $q->whereIn('warehouse_id', $ids))
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where('serial_number', 'ilike', "%{$s}%"))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('warehouse_id'), fn ($q, $w) => $q->where('warehouse_id', $w))
            ->latest('id')->paginate(20)->withQueryString();

        return Inertia::render('inventory/serials/Index', [
            'serials' => $serials->through(fn (SerialNumber $s) => [
                'id' => $s->id, 'serial_number' => $s->serial_number, 'status' => $s->status,
                'item' => $s->item->name, 'sku' => $s->item->sku, 'warehouse' => $s->warehouse?->name,
                'warranty_expiry' => $s->warranty_expiry?->toDateString(), 'cost' => $s->cost,
            ]),
            'statuses' => self::STATUSES,
            'warehouses' => Warehouse::when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('name')->get(['id', 'name']),
            'serializedItems' => Item::where('is_serialized', true)->orderBy('name')->get(['id', 'name', 'sku']),
            'filters' => $request->only('search', 'status', 'warehouse_id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'item_id' => ['required', Rule::exists('items', 'id')->where('is_serialized', true)],
            'serial_number' => ['required', 'string', 'max:80', Rule::unique('serial_numbers')->where('item_id', $request->input('item_id'))],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'warranty_expiry' => ['nullable', 'date'],
            'cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        $serial = SerialNumber::create($data);
        AuditLog::record('serial.created', $serial, "Registered serial {$serial->serial_number}");

        return back()->with('success', 'Serial number registered.');
    }

    public function update(Request $request, SerialNumber $serial): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(self::STATUSES)]]);

        $old = $serial->status;
        $serial->update($data);
        AuditLog::record('serial.updated', $serial, "Serial {$serial->serial_number} status changed", ['status' => [$old, $data['status']]]);

        return back()->with('success', 'Serial status updated.');
    }

    public function destroy(SerialNumber $serial): RedirectResponse
    {
        AuditLog::record('serial.deleted', $serial, "Deleted serial {$serial->serial_number}");
        $serial->delete();

        return back()->with('success', 'Serial number deleted.');
    }
}
