<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use App\Services\RegisterService;
use App\Services\SaleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SaleHistoryTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private Register $register;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->store = Store::factory()->create(['code' => 'T01']);
        $this->register = Register::factory()->create(['store_id' => $this->store->id, 'code' => 'C01']);
    }

    /** @param  array<int, string>  $permissions */
    private function user(array $permissions, ?Store $store = null): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);
        $user->assignStores([($store ?? $this->store)->id]);

        return $user;
    }

    /** Opens a session for $user and sells one product with it. */
    private function sellAs(User $user, Product $product, ?Register $register = null, ?Store $store = null): Sale
    {
        $opening = RegisterOpening::create([
            'store_id' => ($store ?? $this->store)->id,
            'register_id' => ($register ?? $this->register)->id,
            'user_id' => $user->id,
            'opening_float_cents' => 0,
            'opened_at' => now(),
            'status' => 'open',
        ]);

        return app(SaleService::class)->sell(
            $user,
            $opening,
            [['product_id' => $product->id, 'quantity' => 2000, 'discount_type' => null, 'discount_value' => 0]],
            [['method' => 'cash', 'amount' => 23200, 'tendered' => null, 'reference' => null]],
            null,
        );
    }

    private function product(): Product
    {
        return Product::factory()->create(['unit' => 'piece', 'price_cents' => 11600, 'tax_rate' => 1600]);
    }

    private function otherStore(): array
    {
        $store = Store::factory()->create(['code' => 'T99']);
        $register = Register::factory()->create(['store_id' => $store->id, 'code' => 'C09']);

        return [$store, $register];
    }

    public function test_index_guest_is_redirected(): void
    {
        $this->get(route('sales.index'))->assertRedirect(route('login'));
    }

    public function test_index_without_permissions_gets_403(): void
    {
        $this->actingAs(User::factory()->create())->get(route('sales.index'))->assertForbidden();
    }

    public function test_seller_only_sees_own_sales_of_today(): void
    {
        $product = $this->product();
        $seller = $this->user(['sell']);
        $other = $this->user(['sell']);
        $other->update(['name' => 'Other cashier']);
        $otherRegister = Register::factory()->create(['store_id' => $this->store->id, 'code' => 'C02']);

        $own = $this->sellAs($seller, $product);
        $this->sellAs($other, $product, $otherRegister);
        $old = $this->sellAs($seller, $product, $otherRegister);
        RegisterOpening::query()->where('user_id', $seller->id)->update(['status' => 'closed']);
        $old->update(['sold_at' => now()->subDays(3)]);

        $this->actingAs($seller)->get(route('sales.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('sales/Index')
                ->has('sales.data', 1)
                ->where('sales.data.0.id', $own->id)
                ->where('canCancel', false));
    }

    public function test_manager_sees_all_sales_of_accessible_stores_only(): void
    {
        $product = $this->product();
        $manager = $this->user(['cancel sales']);
        $seller = $this->user(['sell']);
        [$store2, $register2] = $this->otherStore();
        $seller2 = $this->user(['sell'], $store2);

        $mine = $this->sellAs($seller, $product);
        $this->sellAs($seller2, $product, $register2, $store2);

        $this->actingAs($manager)->get(route('sales.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('sales.data', 1)
                ->where('sales.data.0.id', $mine->id)
                ->where('canCancel', true));
    }

    public function test_filters_by_status_and_receipt_search(): void
    {
        $product = $this->product();
        $manager = $this->user(['cancel sales']);
        $seller = $this->user(['sell']);
        $register2 = Register::factory()->create(['store_id' => $this->store->id, 'code' => 'C02']);
        $seller2 = $this->user(['sell']);

        $first = $this->sellAs($seller, $product);
        $second = $this->sellAs($seller2, $product, $register2);
        app(SaleService::class)->cancel($manager, $second, 'Customer changed mind');

        $this->actingAs($manager)->get(route('sales.index', ['status' => 'cancelled']))
            ->assertInertia(fn (Assert $page) => $page->has('sales.data', 1)->where('sales.data.0.id', $second->id));

        $this->actingAs($manager)->get(route('sales.index', ['search' => 'C01-0000']))
            ->assertInertia(fn (Assert $page) => $page->has('sales.data', 1)->where('sales.data.0.id', $first->id));

        $this->actingAs($manager)->get(route('sales.index', ['search' => '%']))
            ->assertInertia(fn (Assert $page) => $page->has('sales.data', 0));
    }

    public function test_store_filter_ignores_non_accessible_stores(): void
    {
        $product = $this->product();
        $manager = $this->user(['cancel sales']);
        [$store2, $register2] = $this->otherStore();
        $seller2 = $this->user(['sell'], $store2);
        $this->sellAs($seller2, $product, $register2, $store2);

        $this->actingAs($manager)->get(route('sales.index', ['store_id' => $store2->id]))
            ->assertInertia(fn (Assert $page) => $page->has('sales.data', 0)->has('stores', 1));
    }

    public function test_show_own_sale_is_ok_but_other_cashier_and_other_store_are_forbidden(): void
    {
        $product = $this->product();
        $seller = $this->user(['sell']);
        $other = $this->user(['sell']);
        $register2 = Register::factory()->create(['store_id' => $this->store->id, 'code' => 'C02']);
        [$store2, $register3] = $this->otherStore();
        $seller3 = $this->user(['sell'], $store2);

        $own = $this->sellAs($seller, $product);
        $others = $this->sellAs($other, $product, $register2);
        $foreign = $this->sellAs($seller3, $product, $register3, $store2);

        $this->actingAs($seller)->get(route('sales.show', $own))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('sales/Show')
                ->where('sale.receipt_number', $own->receipt_number)
                ->where('canPrint', true)
                ->where('canCancel', false));
        $this->actingAs($seller)->get(route('sales.show', $others))->assertForbidden();
        $this->actingAs($seller)->get(route('sales.show', $foreign))->assertForbidden();
    }

    public function test_cancel_requires_permission_and_reason(): void
    {
        $product = $this->product();
        $seller = $this->user(['sell']);
        $manager = $this->user(['cancel sales']);
        $sale = $this->sellAs($seller, $product);

        $this->actingAs($seller)->post(route('sales.cancel', $sale), ['reason' => 'Mistake made'])->assertForbidden();
        $this->actingAs($manager)->post(route('sales.cancel', $sale), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($manager)->post(route('sales.cancel', $sale), ['reason' => 'ab'])->assertSessionHasErrors('reason');

        $this->assertSame('completed', $sale->fresh()->status);
    }

    public function test_cancel_returns_stock_and_leaves_the_register_summary(): void
    {
        $product = $this->product();
        $product->movements()->create([
            'store_id' => $this->store->id, 'type' => 'receipt', 'quantity' => 10000, 'occurred_at' => now(),
        ]);
        $seller = $this->user(['sell']);
        $manager = $this->user(['cancel sales']);
        $sale = $this->sellAs($seller, $product);
        $opening = RegisterOpening::query()->where('user_id', $seller->id)->firstOrFail();

        $this->assertSame(8000, $product->stockAt($this->store));
        $this->assertSame(1, app(RegisterService::class)->summary($opening)['sales_count']);

        $this->actingAs($manager)->post(route('sales.cancel', $sale), ['reason' => 'Customer changed mind'])
            ->assertRedirect(route('sales.show', $sale));

        $sale->refresh();
        $this->assertSame('cancelled', $sale->status);
        $this->assertNotNull($sale->cancelled_at);
        $this->assertSame($manager->id, $sale->cancelled_by);
        $this->assertSame('Customer changed mind', $sale->cancellation_reason);

        $return = $sale->movements()->where('type', 'return')->get();
        $this->assertCount(1, $return);
        $this->assertSame(2000, $return[0]->quantity);
        $this->assertSame($product->id, $return[0]->product_id);
        $this->assertSame(10000, $product->stockAt($this->store));
        $this->assertSame(0, app(RegisterService::class)->summary($opening)['sales_count']);
    }

    public function test_cancelling_twice_is_a_validation_error_even_for_admin(): void
    {
        $product = $this->product();
        $seller = $this->user(['sell']);
        $admin = User::factory()->create()->assignRole('admin');
        $sale = $this->sellAs($seller, $product);

        $this->actingAs($admin)->post(route('sales.cancel', $sale), ['reason' => 'First time'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('sales.cancel', $sale), ['reason' => 'Second time'])->assertSessionHasErrors('reason');

        $this->assertSame(1, $sale->movements()->where('type', 'return')->count());

        $this->expectException(ValidationException::class);
        app(SaleService::class)->cancel($admin, $sale, 'Third time');
    }

    public function test_cancel_in_a_non_accessible_store_is_forbidden(): void
    {
        $product = $this->product();
        $manager = $this->user(['cancel sales']);
        [$store2, $register2] = $this->otherStore();
        $seller2 = $this->user(['sell'], $store2);
        $sale = $this->sellAs($seller2, $product, $register2, $store2);

        $this->actingAs($manager)->post(route('sales.cancel', $sale), ['reason' => 'Not my store'])->assertForbidden();
        $this->assertSame('completed', $sale->fresh()->status);

        $this->expectException(ValidationException::class);
        app(SaleService::class)->cancel($manager, $sale, 'Not my store');
    }

    public function test_day_filter_uses_the_display_timezone(): void
    {
        config(['app.display_timezone' => 'America/Mexico_City']);
        $sale = $this->sellAs($this->user(['sell']), $this->product());
        $sale->update(['sold_at' => '2026-12-17 00:40:00']);
        $manager = $this->user(['cancel sales']);

        $this->actingAs($manager)->get(route('sales.index', ['date' => '2026-12-16']))
            ->assertInertia(fn (Assert $page) => $page->has('sales.data', 1)->where('sales.data.0.id', $sale->id));
        $this->actingAs($manager)->get(route('sales.index', ['date' => '2026-12-17']))
            ->assertInertia(fn (Assert $page) => $page->has('sales.data', 0));
    }
}
