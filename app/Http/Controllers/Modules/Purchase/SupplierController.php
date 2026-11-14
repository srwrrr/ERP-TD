<?php

namespace App\Http\Controllers\Modules\Purchase;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    public function index(Request $request): Response
    {
        $suppliers = Supplier::query()->withCount('purchaseOrders')
            ->when($request->string('search')->toString(), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'ilike', "%{$s}%")->orWhere('supplier_code', 'ilike', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderBy('name')->paginate(15)->withQueryString();

        return Inertia::render('purchase/suppliers/Index', ['suppliers' => $suppliers, 'filters' => $request->only('search', 'status')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $supplier = Supplier::create([...$this->validated($request), 'supplier_code' => 'SUP-'.str_pad((string) ((int) Supplier::withTrashed()->max('id') + 1), 4, '0', STR_PAD_LEFT)]);
        AuditLog::record('supplier.created', $supplier, "Created supplier {$supplier->supplier_code}");

        return back()->with('success', "Supplier {$supplier->supplier_code} created.");
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($this->validated($request));
        AuditLog::record('supplier.updated', $supplier, "Updated supplier {$supplier->supplier_code}");

        return back()->with('success', 'Supplier updated.');
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        if ($supplier->purchaseOrders()->exists()) {
            return back()->with('error', 'This supplier has purchase orders. Mark them inactive instead.');
        }

        AuditLog::record('supplier.deleted', $supplier, "Deleted supplier {$supplier->supplier_code}");
        $supplier->delete();

        return back()->with('success', 'Supplier deleted.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'bin' => ['nullable', 'string', 'max:30'],
            'country' => ['nullable', 'string', 'max:60'],
            'status' => ['required', 'in:active,inactive'],
        ]);
    }
}
