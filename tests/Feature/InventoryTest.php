<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductStore;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\SaleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InventoryTest extends TestCase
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

    private function user(string $role, ?Store $store = null): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $user->assignStores([($store ?? $this->store)->id]);

        return $user;
    }

    private function product(string $unit = 'piece', string $name = 'Widget'): Product
    {
        return Product::factory()->create(['unit' => $unit, 'name' => $name, 'price_cents' => 11600, 'tax_rate' => 1600]);
    }

    private function sell(User $seller, Product $product, int $quantity = 2000): Sale
    {
        $opening = RegisterOpening::query()->where('user_id', $seller->id)->where('status', 'open')->first()
            ?? RegisterOpening::create([
                'store_id' => $this->store->id,
                'register_id' => $this->register->id,
                'user_id' => $seller->id,
                'opening_float_cents' => 0,
                'opened_at' => now(),
                'status' => 'open',
            ]);

        return app(SaleService::class)->sell(
            $seller,
            $opening,
            [['product_id' => $product->id, 'quantity' => $quantity, 'discount_type' => null, 'discount_value' => 0]],
            [['method' => 'cash', 'amount' => 11600 * $quantity / 1000, 'tendered' => null, 'reference' => null]],
            null,
        );
    }

    private function adjust(User $user, Product $product, int $quantity, ?Store $store = null): InventoryMovement
    {
        return app(InventoryService::class)->adjust($user, $store ?? $this->store, $product, $quantity, 'Count');
    }

    private function stockShown(User $user, array $query = []): mixed
    {
        $stock = null;

        $this->actingAs($user)->get(route('inventory.index', $query))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$stock) {
                $stock = $page->toArray()['props']['products']['data'][0]['stock'] ?? null;
            });

        return $stock;
    }

    // ---- service ----

    public function test_stock_query_and_low_stock_count_numbers(): void
    {
        $service = app(InventoryService::class);
        $warehouse = $this->user('warehouse');
        $other = Store::factory()->create();
        $a = $this->product('piece', 'Alpha');
        $b = $this->product('kg', 'Beta');
        $c = $this->product('piece', 'Gamma');
        $inactive = Product::factory()->create(['active' => false]);

        $this->adjust($warehouse, $a, 3000);
        $this->adjust($warehouse, $a, -1000);
        $this->adjust($warehouse, $b, 10000);
        $this->adjust($warehouse, $a, 1);
        ProductStore::create(['product_id' => $a->id, 'store_id' => $this->store->id, 'min_stock' => 5000]);
        ProductStore::create(['product_id' => $b->id, 'store_id' => $this->store->id, 'min_stock' => 5000]);
        ProductStore::create(['product_id' => $c->id, 'store_id' => $this->store->id, 'min_stock' => 1000]);
        ProductStore::create(['product_id' => $a->id, 'store_id' => $other->id, 'min_stock' => 100]);
        ProductStore::create(['product_id' => $inactive->id, 'store_id' => $this->store->id, 'min_stock' => 100]);

        $rows = $service->stockQuery($this->store)->orderBy('products.name')->get();

        $this->assertSame(['Alpha', 'Beta', 'Gamma'], $rows->pluck('name')->all());
        $this->assertSame([2001, 10000, 0], $rows->map(fn ($row) => (int) $row->getAttribute('stock'))->all());
        $this->assertSame([5000, 5000, 1000], $rows->map(fn ($row) => (int) $row->getAttribute('min_stock'))->all());

        // Alpha (2001 < 5000) and Gamma (0 < 1000) at this store; Alpha at the other store (0 < 100).
        $this->assertSame(2, $service->lowStockCount([$this->store->id]));
        $this->assertSame(3, $service->lowStockCount([$this->store->id, $other->id]));
        $this->assertSame(0, $service->lowStockCount([]));
    }

    // ---- index ----

    public function test_index_guest_is_redirected(): void
    {
        $this->get(route('inventory.index'))->assertRedirect(route('login'));
    }

    public function test_index_without_permission_gets_403(): void
    {
        $this->actingAs(User::factory()->create())->get(route('inventory.index'))->assertForbidden();
    }

    public function test_index_shows_stock_after_adjustment_sale_and_cancel(): void
    {
        $cashier = $this->user('cashier');
        $warehouse = $this->user('warehouse');
        $product = $this->product();

        $this->adjust($warehouse, $product, 10000);
        $this->assertSame(10000, $this->stockShown($cashier));

        $sale = $this->sell($cashier, $product);
        $this->assertSame(8000, $this->stockShown($cashier));

        app(SaleService::class)->cancel($cashier, $sale, 'Mistake');
        $this->assertSame(10000, $this->stockShown($cashier));

        $this->adjust($warehouse, $product, -1000);
        $this->assertSame(9000, $this->stockShown($cashier));
    }

    public function test_index_can_show_negative_stock(): void
    {
        $cashier = $this->user('cashier');
        $this->sell($cashier, $this->product());

        $this->assertSame(-2000, $this->stockShown($cashier));
    }

    public function test_index_never_shows_a_store_the_user_cannot_access(): void
    {
        $cashier = $this->user('cashier');
        $other = Store::factory()->create();
        $product = $this->product();
        $this->adjust($this->user('warehouse', $other), $product, 5000, $other);

        $this->actingAs($cashier)->get(route('inventory.index', ['store_id' => $other->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.store_id', $this->store->id)
                ->where('products.data.0.stock', 0)
                ->has('stores', 1));
    }

    public function test_index_low_only_and_search_filters(): void
    {
        $warehouse = $this->user('warehouse');
        $low = $this->product('piece', 'Low item');
        $fine = $this->product('piece', 'Fine item');
        $fine->update(['image_path' => 'products/fine.webp']);
        $none = $this->product('piece', '100%_sure');
        $this->adjust($warehouse, $low, 2000);
        $this->adjust($warehouse, $fine, 9000);
        ProductStore::create(['product_id' => $low->id, 'store_id' => $this->store->id, 'min_stock' => 5000]);
        ProductStore::create(['product_id' => $fine->id, 'store_id' => $this->store->id, 'min_stock' => 5000]);

        $this->actingAs($warehouse)->get(route('inventory.index', ['low_only' => 1]))
            ->assertInertia(fn (Assert $page) => $page
                ->has('products.data', 1)
                ->where('products.data.0.id', $low->id)
                ->where('products.data.0.low', true));

        $this->actingAs($warehouse)->get(route('inventory.index', ['search' => 'fine']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('products.data', 1)
                ->where('products.data.0.id', $fine->id)
                ->where('products.data.0.image_url', Storage::disk('public')->url('products/fine.webp')));

        $this->actingAs($warehouse)->get(route('inventory.index', ['search' => '%_']))
            ->assertInertia(fn (Assert $page) => $page->has('products.data', 1)->where('products.data.0.id', $none->id));

        $this->actingAs($warehouse)->get(route('inventory.index', ['search' => $fine->barcode]))
            ->assertInertia(fn (Assert $page) => $page->has('products.data', 1));
    }

    // ---- movements ----

    public function test_movements_lists_only_that_store_and_forbids_others(): void
    {
        $warehouse = $this->user('warehouse');
        $other = Store::factory()->create();
        $product = $this->product();
        $product->update(['image_path' => 'products/movements.webp']);
        $this->adjust($warehouse, $product, 3000);
        $this->adjust($this->user('warehouse', $other), $product, 7000, $other);

        $this->actingAs($warehouse)->get(route('inventory.movements', ['product' => $product, 'store_id' => $this->store->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('inventory/Movements')
                ->has('movements.data', 1)
                ->where('movements.data.0.quantity', 3000)
                ->where('movements.data.0.type', 'adjustment')
                ->where('product.stock', 3000)
                ->where('product.image_url', Storage::disk('public')->url('products/movements.webp')));

        $this->actingAs($warehouse)->get(route('inventory.movements', ['product' => $product, 'store_id' => $other->id]))
            ->assertForbidden();
        $this->actingAs($warehouse)->get(route('inventory.movements', ['product' => $product]))->assertForbidden();
    }

    public function test_movements_link_a_sale_only_when_the_user_can_view_it(): void
    {
        $cashier = $this->user('cashier');
        $warehouse = $this->user('warehouse');
        $product = $this->product();
        $sale = $this->sell($cashier, $product);
        $url = route('inventory.movements', ['product' => $product, 'store_id' => $this->store->id]);

        $this->actingAs($cashier)->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('movements.data.0.source.id', $sale->id)
            ->where('movements.data.0.source.label', $sale->receipt_number)
            ->where('movements.data.0.source.linkable', true));

        $this->actingAs($warehouse)->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('movements.data.0.source.label', $sale->receipt_number)
            ->where('movements.data.0.source.linkable', false));
    }

    // ---- adjustments ----

    /** @return array<string, mixed> */
    private function payload(Product $product, string $quantity = '2.5', array $override = []): array
    {
        return ['store_id' => $this->store->id, 'product_id' => $product->id, 'quantity' => $quantity, 'notes' => 'Recount', ...$override];
    }

    public function test_cashier_cannot_adjust(): void
    {
        $this->actingAs($this->user('cashier'))
            ->post(route('inventory.adjustments.store'), $this->payload($this->product('kg')))
            ->assertForbidden();
        $this->assertSame(0, InventoryMovement::count());
    }

    public function test_warehouse_adjusts_with_decimal_and_negative_quantities(): void
    {
        $warehouse = $this->user('warehouse');
        $kg = $this->product('kg', 'Rice');
        $piece = $this->product('piece', 'Pen');

        $this->actingAs($warehouse)->post(route('inventory.adjustments.store'), $this->payload($kg))->assertRedirect();
        $this->actingAs($warehouse)->post(route('inventory.adjustments.store'), $this->payload($piece, '-1'))->assertRedirect();

        $movement = InventoryMovement::query()->where('product_id', $kg->id)->firstOrFail();
        $this->assertSame(2500, $movement->quantity);
        $this->assertSame('adjustment', $movement->type);
        $this->assertNull($movement->register_id);
        $this->assertNull($movement->source_id);
        $this->assertSame($warehouse->id, $movement->user_id);
        $this->assertSame('Recount', $movement->notes);
        $this->assertSame(-1000, $piece->stockAt($this->store));
    }

    public function test_adjustment_redirects_back_to_the_originating_page(): void
    {
        $product = $this->product('kg');
        $from = route('inventory.movements', ['product' => $product, 'store_id' => $this->store->id]);

        $this->actingAs($this->user('warehouse'))->from($from)
            ->post(route('inventory.adjustments.store'), $this->payload($product))
            ->assertRedirect($from);
    }

    public function test_invalid_adjustments_are_rejected(): void
    {
        $warehouse = $this->user('warehouse');
        $other = Store::factory()->create();
        $kg = $this->product('kg');
        $piece = $this->product('piece');
        $inactive = Product::factory()->create(['active' => false]);
        $trashed = $this->product();
        $trashed->delete();

        $cases = [
            'quantity' => [$this->payload($kg, '0'), 'quantity'],
            'zero decimal' => [$this->payload($kg, '0.000'), 'quantity'],
            'fractional piece' => [$this->payload($piece, '1.5'), 'quantity'],
            'four decimals' => [$this->payload($kg, '1.2345'), 'quantity'],
            'too large' => [$this->payload($kg, '1000000'), 'quantity'],
            'no notes' => [$this->payload($kg, '1', ['notes' => '']), 'notes'],
            'short notes' => [$this->payload($kg, '1', ['notes' => 'ab']), 'notes'],
            'store not accessible' => [$this->payload($kg, '1', ['store_id' => $other->id]), 'store_id'],
            'inactive product' => [$this->payload($inactive), 'product_id'],
            'trashed product' => [$this->payload($trashed), 'product_id'],
        ];

        foreach ($cases as [$payload, $field]) {
            $this->actingAs($warehouse)->post(route('inventory.adjustments.store'), $payload)
                ->assertSessionHasErrors($field);
        }

        $this->assertSame(0, InventoryMovement::count());
    }

    public function test_service_rejects_invalid_adjustments(): void
    {
        $warehouse = $this->user('warehouse');
        $service = app(InventoryService::class);
        $product = $this->product();
        $inactiveStore = Store::factory()->create(['active' => false]);
        $warehouse->assignStores([$this->store->id, $inactiveStore->id]);

        foreach ([
            'quantity' => fn () => $service->adjust($warehouse, $this->store, $product, 0, 'Count'),
            'store_id' => fn () => $service->adjust($warehouse, $inactiveStore, $product, 1000, 'Count'),
        ] as $key => $call) {
            try {
                $call();
                $this->fail("Expected a validation error on $key.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($key, $e->errors());
            }
        }

        $this->assertSame(0, InventoryMovement::count());
    }

    // ---- shared low stock ----

    public function test_low_stock_is_shared_only_with_inventory_viewers(): void
    {
        $warehouse = $this->user('warehouse');
        $product = $this->product();
        $this->adjust($warehouse, $product, 1000);
        ProductStore::create(['product_id' => $product->id, 'store_id' => $this->store->id, 'min_stock' => 5000]);

        $this->actingAs($warehouse)->get(route('inventory.index'))
            ->assertInertia(fn (Assert $page) => $page->where('lowStock', 1));

        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('lowStock', null));
    }
}
