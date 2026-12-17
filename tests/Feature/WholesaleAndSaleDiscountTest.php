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

    public function test_the_highest_tier_reached_sets_the_price(): void
    {
        $user = $this->seller();
        $product = $this->product();
        $product->priceTiers()->createMany([
            ['min_quantity' => 6000, 'price_cents' => 7000],
            ['min_quantity' => 3000, 'price_cents' => 8000],
        ]);

        foreach ([[2, 200], [3, 240], [5, 400], [6, 420]] as [$quantity, $amount]) {
            $this->actingAs($user)->post(route('pos.sales.store'), [
                'items' => [['product_id' => $product->id, 'quantity' => $quantity]],
                'payments' => [['method' => 'card', 'amount' => $amount]],
            ])->assertSessionHasNoErrors();
        }

        $this->assertSame([10000, 8000, 8000, 7000], Sale::query()->orderBy('sequence')->with('items')->get()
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

    public function test_product_form_replaces_the_tiers(): void
    {
        $admin = User::factory()->create()->assignRole(User::ADMIN_ROLE);
        $product = $this->product();
        $data = ['name' => $product->name, 'unit' => 'piece', 'price' => '100', 'tax_rate' => '16', 'active' => true, 'price_tiers_sent' => '1'];
        $tiers = fn () => $product->priceTiers()->get()->map->only(['min_quantity', 'price_cents'])->all();

        $this->actingAs($admin)->put(route('admin.products.update', $product), [
            ...$data, 'price_tiers' => [['min_quantity' => '12', 'price' => '80'], ['min_quantity' => '12.000', 'price' => '70']],
        ])->assertSessionHasErrors(['price_tiers' => __('products.tier_duplicate')]);

        $this->actingAs($admin)->put(route('admin.products.update', $product), [
            ...$data, 'price_tiers' => [['min_quantity' => '24', 'price' => '75'], ['min_quantity' => '12', 'price' => '80.50']],
        ])->assertSessionHasNoErrors();
        $this->assertSame([['min_quantity' => 12000, 'price_cents' => 8050], ['min_quantity' => 24000, 'price_cents' => 7500]], $tiers());

        // Without the flag (e.g. another client) the tiers stay; with it and no rows they are cleared.
        $this->actingAs($admin)->put(route('admin.products.update', $product), [...$data, 'price_tiers_sent' => null])->assertSessionHasNoErrors();
        $this->assertCount(2, $tiers());
        $this->actingAs($admin)->put(route('admin.products.update', $product), $data)->assertSessionHasNoErrors();
        $this->assertSame([], $tiers());
    }
}
