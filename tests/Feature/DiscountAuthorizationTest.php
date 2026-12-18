<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use App\Services\DiscountAuthorizationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DiscountAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private User $cashier;

    private User $supervisor;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->store = Store::factory()->create(['code' => 'T01']);
        $register = Register::factory()->create(['store_id' => $this->store->id, 'code' => 'C01']);

        $this->cashier = User::factory()->create(['name' => 'Cashier'])->assignRole('cashier');
        $this->cashier->assignStores([$this->store->id]);

        $this->supervisor = User::factory()->create(['name' => 'Supervisor', 'pin_hash' => Hash::make('4321')])
            ->givePermissionTo('apply discounts');
        $this->supervisor->assignStores([$this->store->id]);

        RegisterOpening::create([
            'store_id' => $this->store->id, 'register_id' => $register->id, 'user_id' => $this->cashier->id,
            'opening_float_cents' => 0, 'opened_at' => now(), 'status' => 'open',
        ]);

        $this->product = Product::factory()->create(['unit' => 'piece', 'price_cents' => 10000, 'tax_rate' => 1600]);
    }

    /** One unit with 10 % off: 90.00. */
    private function discountedSale(): array
    {
        return [
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'discount_type' => 'percent', 'discount_value' => 10]],
            'payments' => [['method' => 'card', 'amount' => 90]],
        ];
    }

    private function authorize(string $pin, ?User $supervisor = null): TestResponse
    {
        return $this->actingAs($this->cashier)->post(route('pos.discount-authorization.store'), [
            'supervisor_id' => ($supervisor ?? $this->supervisor)->id,
            'pin' => $pin,
        ]);
    }

    public function test_a_supervisor_pin_allows_one_discounted_sale_and_the_sale_keeps_who_allowed_it(): void
    {
        $this->actingAs($this->cashier)->post(route('pos.sales.store'), $this->discountedSale())
            ->assertSessionHasErrors('items.0.discount_value');

        $this->actingAs($this->cashier)->get(route('pos.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('canDiscount', false)
                ->where('discountAuthorizedBy', null)
                ->reloadOnly('supervisors', fn (Assert $reloaded) => $reloaded
                    ->has('supervisors', 1)
                    ->where('supervisors.0.id', $this->supervisor->id)));

        $this->authorize('1111')->assertSessionHasErrors(['pin' => __('pos.pin_invalid')]);
        $this->authorize('4321')->assertSessionHasNoErrors();

        $this->actingAs($this->cashier)->get(route('pos.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('canDiscount', true)
                ->where('discountAuthorizedBy', 'Supervisor'));

        $this->actingAs($this->cashier)->post(route('pos.sales.store'), $this->discountedSale())
            ->assertSessionHasNoErrors();
        $this->assertSame($this->supervisor->id, Sale::query()->sole()->discount_authorized_by);

        // Used up by that sale.
        $this->actingAs($this->cashier)->post(route('pos.sales.store'), $this->discountedSale())
            ->assertSessionHasErrors('items.0.discount_value');
    }

    public function test_the_authorization_expires_and_wrong_pins_are_limited(): void
    {
        $this->authorize('4321');
        $this->travel(DiscountAuthorizationService::MINUTES + 1)->minutes();

        $this->actingAs($this->cashier)->post(route('pos.sales.store'), $this->discountedSale())
            ->assertSessionHasErrors('items.0.discount_value');

        foreach (range(1, 5) as $try) {
            $this->authorize('0000')->assertSessionHasErrors(['pin' => __('pos.pin_invalid')]);
        }

        // Even the right PIN waits once the tries run out.
        $this->authorize('4321')->assertSessionHasErrors('pin');
        $this->assertNotSame(__('pos.pin_invalid'), session('errors')->first('pin'));
    }

    public function test_only_active_users_with_a_pin_the_permission_and_the_store_can_authorize(): void
    {
        $otherStore = Store::factory()->create(['code' => 'T02']);
        $outsider = User::factory()->create(['pin_hash' => Hash::make('4321')])->givePermissionTo('apply discounts');
        $outsider->assignStores([$otherStore->id]);
        $noPermission = User::factory()->create(['pin_hash' => Hash::make('4321')])->assignRole('cashier');
        $noPermission->assignStores([$this->store->id]);
        $inactive = User::factory()->create(['active' => false, 'pin_hash' => Hash::make('4321')])->givePermissionTo('apply discounts');
        $inactive->assignStores([$this->store->id]);

        foreach ([$outsider, $noPermission, $inactive] as $user) {
            $this->authorize('4321', $user)->assertSessionHasErrors(['pin' => __('pos.pin_invalid')]);
        }

        // The cashier cannot authorize themselves either, even with a PIN.
        $this->cashier->update(['pin_hash' => Hash::make('4321')]);
        $this->authorize('4321', $this->cashier)->assertSessionHasErrors('pin');
    }

    public function test_a_cashier_with_the_permission_records_no_authorizer(): void
    {
        $this->cashier->givePermissionTo('apply discounts');

        $this->actingAs($this->cashier)->post(route('pos.sales.store'), $this->discountedSale())
            ->assertSessionHasNoErrors();

        $this->assertNull(Sale::query()->sole()->discount_authorized_by);
    }
}
