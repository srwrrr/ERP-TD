<?php

namespace App\Http\Controllers\Modules\Customer;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(Request $request): Response
    {
        $customers = Customer::query()->with('type:id,name')
            ->where('is_walk_in', false)
            ->when($request->string('search')->toString(), function ($q, $s) {
                $digits = Customer::normalizePhone($s);

                return $q->where(fn ($w) => $w->where('name', 'ilike', "%{$s}%")->orWhere('customer_code', 'ilike', "%{$s}%")
                    ->orWhere('email', 'ilike', "%{$s}%")->when($digits, fn ($x) => $x->orWhere('phone_normalized', 'like', "%{$digits}%")));
            })
            ->when($request->input('customer_type_id'), fn ($q, $t) => $q->where('customer_type_id', $t))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderBy('name')->paginate(15)->withQueryString();

        return Inertia::render('customer/customers/Index', [
            'customers' => $customers->through(fn (Customer $c) => [
                ...$c->only('id', 'customer_code', 'name', 'email', 'phone', 'address', 'bin', 'status', 'customer_type_id', 'credit_limit', 'current_balance'),
                'type' => $c->type?->name,
            ]),
            'types' => CustomerType::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'stats' => [
                'total' => Customer::where('is_walk_in', false)->count(),
                'with_balance' => Customer::where('current_balance', '>', 0)->count(),
                'outstanding' => (float) Customer::sum('current_balance'),
            ],
            'filters' => $request->only('search', 'customer_type_id', 'status'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $customer = Customer::create([
            ...$data, 'customer_code' => $this->nextCode(), 'phone_normalized' => Customer::normalizePhone($data['phone'] ?? null),
        ]);
        AuditLog::record('customer.created', $customer, "Created customer {$customer->customer_code}");

        return back()->with('success', "Customer {$customer->customer_code} created.");
    }

    public function show(Customer $customer): Response
    {
        $customer->load('type:id,name');

        return Inertia::render('customer/customers/Show', [
            'customer' => [
                ...$customer->only('id', 'customer_code', 'name', 'email', 'phone', 'address', 'bin', 'status', 'credit_limit', 'current_balance'),
                'type' => $customer->type?->name,
            ],
            'invoices' => $customer->invoices()->latest('id')->take(30)->get()
                ->map(fn ($i) => [...$i->only('id', 'invoice_number', 'status', 'payment_status', 'grand_total', 'due_amount'), 'date' => $i->sale_date->toDateString()]),
            'totals' => [
                'invoices' => $customer->invoices()->where('status', 'approved')->count(),
                'sales' => (float) $customer->invoices()->where('status', 'approved')->sum('grand_total'),
            ],
        ]);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $data = $this->validated($request);
        $customer->update([...$data, 'phone_normalized' => Customer::normalizePhone($data['phone'] ?? null)]);
        AuditLog::record('customer.updated', $customer, "Updated customer {$customer->customer_code}");

        return back()->with('success', 'Customer updated.');
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        if ($customer->invoices()->exists()) {
            return back()->with('error', 'This customer has invoices and cannot be deleted. Mark them inactive instead.');
        }

        AuditLog::record('customer.deleted', $customer, "Deleted customer {$customer->customer_code}");
        $customer->delete();

        return back()->with('success', 'Customer deleted.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'customer_type_id' => ['nullable', 'exists:customer_types,id'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'bin' => ['nullable', 'string', 'max:30'],
            'credit_limit' => ['required', 'numeric', 'min:0'],
            'status' => ['required', 'in:active,inactive'],
        ]);
    }

    private function nextCode(): string
    {
        return 'CUS-'.str_pad((string) ((int) Customer::withTrashed()->max('id') + 1), 5, '0', STR_PAD_LEFT);
    }
}
