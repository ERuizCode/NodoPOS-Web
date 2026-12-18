<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use App\Services\RegisterService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerCreditTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->store = Store::factory()->create(['code' => 'T01']);
        $this->product = Product::factory()->create(['unit' => 'piece', 'price_cents' => 10000, 'tax_rate' => 0]);
    }

    private function cashier(): User
    {
        $user = User::factory()->create()->assignRole('cashier');
        $user->givePermissionTo('return sales');
        $user->assignStores([$this->store->id]);

        return $user;
    }

    private function open(User $user): RegisterOpening
    {
        return RegisterOpening::create([
            'store_id' => $this->store->id,
            'register_id' => Register::factory()->create(['store_id' => $this->store->id])->id,
            'user_id' => $user->id,
            'opening_float_cents' => 0,
            'opened_at' => now(),
            'status' => 'open',
        ]);
    }

    private function sellOnCredit(User $user, Customer $customer, int $quantity, array $payments): TestResponse
    {
        return $this->actingAs($user)->post(route('pos.sales.store'), [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => $quantity]],
            'payments' => $payments,
        ]);
    }

    public function test_credit_sales_respect_the_limit_and_payments_reach_the_drawer(): void
    {
        $cashier = $this->cashier();
        $opening = $this->open($cashier);
        $customer = Customer::factory()->create(['credit_limit_cents' => 25000]);
        $none = Customer::factory()->create();

        $this->sellOnCredit($cashier, $none, 1, [['method' => 'credit', 'amount' => 100]])
            ->assertSessionHasErrors(['payments' => __('credit.not_enabled')]);
        $this->actingAs($cashier)->post(route('pos.sales.store'), [
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'credit', 'amount' => 100]],
        ])->assertSessionHasErrors(['payments' => __('credit.needs_customer')]);

        $this->sellOnCredit($cashier, $customer, 2, [['method' => 'credit', 'amount' => 200]])->assertSessionHasNoErrors();
        $this->assertSame(20000, $customer->creditBalance());

        // 200 owed + 100 more would pass the 250 limit; paying part in cash keeps it within.
        $this->sellOnCredit($cashier, $customer, 1, [['method' => 'credit', 'amount' => 100]])
            ->assertSessionHasErrors(['payments' => __('credit.limit_exceeded')]);
        $this->sellOnCredit($cashier, $customer, 1, [['method' => 'cash', 'amount' => 50], ['method' => 'credit', 'amount' => 50]])
            ->assertSessionHasNoErrors();
        $this->assertSame(25000, $customer->creditBalance());

        $this->actingAs($cashier)->post(route('admin.customers.payments.store', $customer), ['amount' => '300'])
            ->assertSessionHasErrors(['amount' => __('credit.payment_too_large')]);
        $this->actingAs($cashier)->post(route('admin.customers.payments.store', $customer), ['amount' => '120'])
            ->assertSessionHasNoErrors();
        $this->assertSame(13000, $customer->creditBalance());

        $summary = app(RegisterService::class)->summary($opening);
        $this->assertSame(25000, $summary['credit_total_cents']);
        $this->assertSame(12000, $summary['credit_payments_cents']);
        // Cash: 50 from the mixed sale plus the 120 payment.
        $this->assertSame(17000, $summary['expected_cash_cents']);

        $this->actingAs($cashier)->get(route('pos.index', ['customer_search' => $customer->name]))
            ->assertInertia(fn (Assert $page) => $page->reloadOnly('customers', fn (Assert $reload) => $reload
                ->where('customers.0.credit_available_cents', 12000)));
    }

    public function test_returns_and_cancellations_give_the_credit_back(): void
    {
        $cashier = $this->cashier();
        $opening = $this->open($cashier);
        $customer = Customer::factory()->create(['credit_limit_cents' => 100000]);

        // 300: 100 cash + 200 on credit. Returning two units (200) goes entirely to the balance.
        $this->sellOnCredit($cashier, $customer, 3, [['method' => 'cash', 'amount' => 100], ['method' => 'credit', 'amount' => 200]])
            ->assertSessionHasNoErrors();
        $sale = Sale::with('items')->sole();

        $this->actingAs($cashier)->post(route('sales.returns.store', $sale), [
            'reason' => 'Damaged',
            'items' => [['sale_item_id' => $sale->items->sole()->id, 'quantity' => 2]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, $customer->creditBalance());
        $this->assertSame(20000, $sale->returns()->sole()->credit_cents);
        $this->assertSame(0, app(RegisterService::class)->summary($opening)['refunds_cents']);

        // The last unit was paid in cash: its refund leaves the drawer.
        $this->actingAs($cashier)->post(route('sales.returns.store', $sale), [
            'reason' => 'Damaged',
            'items' => [['sale_item_id' => $sale->items->sole()->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(10000, app(RegisterService::class)->summary($opening)['refunds_cents']);
        $this->assertSame(0, $customer->creditBalance());

        $this->sellOnCredit($cashier, $customer, 1, [['method' => 'credit', 'amount' => 100]])->assertSessionHasNoErrors();
        $second = Sale::query()->latest('sequence')->first();
        $admin = User::factory()->create()->assignRole(User::ADMIN_ROLE);
        $this->actingAs($admin)->post(route('sales.cancel', $second), ['reason' => 'Wrong customer'])->assertSessionHasNoErrors();
        $this->assertSame(0, $customer->creditBalance());
    }

    public function test_a_customer_with_a_balance_cannot_be_deleted(): void
    {
        $admin = User::factory()->create()->assignRole(User::ADMIN_ROLE);
        $customer = Customer::factory()->create(['credit_limit_cents' => 50000]);
        $cashier = $this->cashier();
        $this->open($cashier);
        $this->sellOnCredit($cashier, $customer, 1, [['method' => 'credit', 'amount' => 100]])->assertSessionHasNoErrors();

        $this->actingAs($admin)->delete(route('admin.customers.destroy', $customer));
        $this->assertNotSoftDeleted($customer);
    }

    public function test_only_users_who_manage_credit_change_the_limit(): void
    {
        $cashier = $this->cashier();
        $customer = Customer::factory()->create(['credit_limit_cents' => 0]);

        $this->actingAs($cashier)->put(route('admin.customers.update', $customer), ['name' => $customer->name, 'credit_limit' => '500'])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, $customer->fresh()->credit_limit_cents);

        $cashier->givePermissionTo('manage credit');
        $this->actingAs($cashier)->put(route('admin.customers.update', $customer), ['name' => $customer->name, 'credit_limit' => '500'])
            ->assertSessionHasNoErrors();
        $this->assertSame(50000, $customer->fresh()->credit_limit_cents);

        // Payments need an open register session.
        $customer->creditEntries()->create([
            'store_id' => $this->store->id, 'user_id' => $cashier->id, 'type' => 'sale', 'amount_cents' => 1000, 'occurred_at' => now(),
        ]);
        $this->actingAs($cashier)->post(route('admin.customers.payments.store', $customer), ['amount' => '5'])
            ->assertSessionHasErrors(['amount' => __('credit.no_open_session')]);
        $this->actingAs(User::factory()->create()->assignRole('warehouse'))
            ->post(route('admin.customers.payments.store', $customer), ['amount' => '5'])->assertForbidden();
    }
}
