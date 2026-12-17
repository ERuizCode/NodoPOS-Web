<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use App\Services\SaleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WholesaleAndSaleDiscountTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->store = Store::factory()->create(['code' => 'T01']);
    }

    private function seller(string $role = User::ADMIN_ROLE): User
    {
        $user = User::factory()->create()->assignRole($role);
        $user->assignStores([$this->store->id]);

        RegisterOpening::create([
            'store_id' => $this->store->id,
            'register_id' => Register::factory()->create(['store_id' => $this->store->id])->id,
            'user_id' => $user->id,
            'opening_float_cents' => 0,
            'opened_at' => now(),
            'status' => 'open',
        ]);

        return $user;
    }

    private function product(array $attributes = []): Product
    {
        return Product::factory()->create(['unit' => 'piece', 'price_cents' => 10000, 'tax_rate' => 1600, ...$attributes]);
    }

    public function test_spread_discount_adds_up_exactly_and_never_exceeds_a_line(): void
    {
        $this->assertSame([333, 334, 333], SaleService::spreadDiscount([1000, 1000, 1000], ['type' => 'amount', 'value' => 1000]));
        $this->assertSame([1000, 1, 0], SaleService::spreadDiscount([1000, 1, 0], ['type' => 'amount', 'value' => 1001]));
        $this->assertSame([150, 50], SaleService::spreadDiscount([1500, 500], ['type' => 'percent', 'value' => 1000]));
        $this->assertSame([0, 0], SaleService::spreadDiscount([0, 0], null));

        $this->expectException(ValidationException::class);
        SaleService::spreadDiscount([100], ['type' => 'amount', 'value' => 101]);
    }

    public function test_wholesale_price_applies_from_the_minimum_quantity(): void
    {
        $user = $this->seller();
        $product = $this->product(['wholesale_price_cents' => 8000, 'wholesale_min_quantity' => 3000]);

        $this->actingAs($user)->post(route('pos.sales.store'), [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payments' => [['method' => 'card', 'amount' => 200]],
        ])->assertSessionHasNoErrors();

        $this->actingAs($user)->post(route('pos.sales.store'), [
            'items' => [['product_id' => $product->id, 'quantity' => 3]],
            'payments' => [['method' => 'card', 'amount' => 240]],
        ])->assertSessionHasNoErrors();

        $this->assertSame([10000, 8000], Sale::query()->orderBy('sequence')->with('items')->get()
            ->map(fn (Sale $sale) => $sale->items->sole()->unit_price_cents)->all());
    }

    public function test_sale_discount_is_spread_over_the_lines_with_their_tax(): void
    {
        $user = $this->seller();
        $taxed = $this->product();
        $exempt = $this->product(['price_cents' => 5000, 'tax_rate' => 0]);

        // 15,000 after a 10 % line discount on the first line (9,000 + 5,000 = 14,000), then 10 % off the sale.
        $this->actingAs($user)->post(route('pos.sales.store'), [
            'items' => [
                ['product_id' => $taxed->id, 'quantity' => 1, 'discount_type' => 'percent', 'discount_value' => 10],
                ['product_id' => $exempt->id, 'quantity' => 1],
            ],
            'discount_type' => 'percent',
            'discount_value' => 10,
            'payments' => [['method' => 'card', 'amount' => 126]],
        ])->assertSessionHasNoErrors();

        $sale = Sale::with('items')->sole();
        $items = $sale->items->keyBy('product_id');
        $this->assertSame(12600, $sale->total_cents);
        $this->assertSame(2400, $sale->discount_cents);
        $this->assertSame(1900, $items[$taxed->id]->discount_cents);
        $this->assertSame(8100, $items[$taxed->id]->line_total_cents);
        $this->assertSame(1117, $items[$taxed->id]->tax_cents);
        $this->assertSame(4500, $items[$exempt->id]->line_total_cents);
        $this->assertSame(1117, $sale->tax_cents);
    }

    public function test_sale_discount_needs_permission_and_cannot_exceed_the_total(): void
    {
        $cashier = $this->seller('cashier');
        $product = $this->product();

        $this->actingAs($cashier)->post(route('pos.sales.store'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'discount_type' => 'amount',
            'discount_value' => 10,
            'payments' => [['method' => 'card', 'amount' => 90]],
        ])->assertSessionHasErrors(['discount_value' => __('pos.discount_not_allowed')]);

        $admin = $this->seller();
        $this->actingAs($admin)->post(route('pos.sales.store'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'discount_type' => 'amount',
            'discount_value' => 101,
            'payments' => [['method' => 'card', 'amount' => 1]],
        ])->assertSessionHasErrors(['discount_value' => __('pos.discount_too_large')]);

        $this->assertSame(0, Sale::count());
    }

    public function test_product_form_saves_wholesale_price_as_a_pair(): void
    {
        $admin = User::factory()->create()->assignRole(User::ADMIN_ROLE);
        $product = $this->product();
        $data = ['name' => $product->name, 'unit' => 'piece', 'price' => '100', 'tax_rate' => '16', 'active' => true];

        $this->actingAs($admin)->put(route('admin.products.update', $product), [...$data, 'wholesale_price' => '80'])
            ->assertSessionHasErrors('wholesale_min_quantity');

        $this->actingAs($admin)->put(route('admin.products.update', $product), [
            ...$data, 'wholesale_price' => '80.50', 'wholesale_min_quantity' => '12',
        ])->assertSessionHasNoErrors();
        $product->refresh();
        $this->assertSame(8050, $product->wholesale_price_cents);
        $this->assertSame(12000, $product->wholesale_min_quantity);

        $this->actingAs($admin)->put(route('admin.products.update', $product), [
            ...$data, 'wholesale_price' => '', 'wholesale_min_quantity' => '',
        ])->assertSessionHasNoErrors();
        $this->assertNull($product->fresh()->wholesale_price_cents);
        $this->assertNull($product->fresh()->wholesale_min_quantity);
    }
}
