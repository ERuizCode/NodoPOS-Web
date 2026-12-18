<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\FiltersQueries;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CustomerRequest;
use App\Models\Customer;
use App\Models\User;
use App\Services\CustomerCreditService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    use FiltersQueries;

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Customer::class);

        $search = trim((string) $request->query('search'));

        $customers = Customer::query()
            ->select(['id', 'name', 'tax_id', 'email', 'phone', 'credit_limit_cents'])
            ->withSum('creditEntries as credit_balance_cents', 'amount_cents')
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereRaw("name like ? escape '!'", [$this->like($search)])
                ->orWhereRaw("tax_id like ? escape '!'", [$this->like($search)])
                ->orWhereRaw("email like ? escape '!'", [$this->like($search)])
                ->orWhereRaw("phone like ? escape '!'", [$this->like($search)])))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Customer $customer) => [
                ...$customer->only(['id', 'name', 'tax_id', 'email', 'phone', 'credit_limit_cents']),
                'credit_balance_cents' => (int) $customer->getAttribute('credit_balance_cents'),
            ]);

        return Inertia::render('admin/customers/Index', [
            'customers' => $customers,
            'filters' => ['search' => $search],
            'canCollect' => $request->user()->can('collectPayment', Customer::class),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Customer::class);

        return Inertia::render('admin/customers/Form', [
            'customer' => null,
            'canManageCredit' => $request->user()->can('manage credit'),
        ]);
    }

    public function store(CustomerRequest $request): RedirectResponse
    {
        Customer::create($request->customerAttributes());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('customers.created')]);

        return to_route('admin.customers.index');
    }

    public function edit(Request $request, Customer $customer): Response
    {
        Gate::authorize('update', $customer);

        return Inertia::render('admin/customers/Form', [
            'customer' => [
                ...$customer->only(['id', 'name', 'tax_id', 'legal_name', 'tax_regime', 'tax_postal_code', 'cfdi_use', 'email', 'phone', 'address', 'notes']),
                'credit_limit' => number_format($customer->credit_limit_cents / 100, 2, '.', ''),
            ],
            'canManageCredit' => $request->user()->can('manage credit'),
        ]);
    }

    public function collectPayment(Request $request, Customer $customer, CustomerCreditService $credit): RedirectResponse
    {
        Gate::authorize('collectPayment', Customer::class);

        $validated = $request->validate(
            ['amount' => ['required', 'numeric', 'min:0.01', 'max:99999999.99', 'decimal:0,2']],
            [],
            ['amount' => __('credit.amount')],
        );

        /** @var User $user */
        $user = $request->user();

        $credit->collect($user, $customer, Money::toCents($validated['amount']));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('credit.payment_recorded')]);

        return back();
    }

    public function update(CustomerRequest $request, Customer $customer): RedirectResponse
    {
        $customer->update($request->customerAttributes());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('customers.updated')]);

        return to_route('admin.customers.index');
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        Gate::authorize('delete', $customer);

        // A deleted customer can no longer pay: settle the balance first.
        if ($customer->creditBalance() !== 0) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('customers.has_balance')]);

            return back();
        }

        $customer->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('customers.deleted')]);

        return to_route('admin.customers.index');
    }
}
