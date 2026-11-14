<?php

namespace App\Http\Controllers\Modules\Customer;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CustomerType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CustomerTypeController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('customer/types/Index', [
            'types' => CustomerType::withCount('customers')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60', 'unique:customer_types,name'], 'is_active' => ['boolean']]);
        $type = CustomerType::create([...$data, 'slug' => Str::slug($data['name'])]);
        AuditLog::record('customer-type.created', $type, "Created customer type {$type->name}");

        return back()->with('success', 'Customer type created.');
    }

    public function update(Request $request, CustomerType $type): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60', Rule::unique('customer_types', 'name')->ignore($type->id)], 'is_active' => ['boolean']]);
        $type->update([...$data, 'slug' => Str::slug($data['name'])]);
        AuditLog::record('customer-type.updated', $type, "Updated customer type {$type->name}");

        return back()->with('success', 'Customer type updated.');
    }

    public function destroy(CustomerType $type): RedirectResponse
    {
        if ($type->customers()->exists()) {
            return back()->with('error', 'Customers use this type. Reassign them first.');
        }

        AuditLog::record('customer-type.deleted', $type, "Deleted customer type {$type->name}");
        $type->delete();

        return back()->with('success', 'Customer type deleted.');
    }
}
