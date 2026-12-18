<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchaseService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PurchaseTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->store = Store::factory()->create(['code' => 'T01']);
    }

    private function user(string $role = 'warehouse', ?Store $store = null): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $user->assignStores([($store ?? $this->store)->id]);

        return $user;
    }

    private function product(string $unit = 'piece', int $taxRate = 1600): Product
    {
        return Product::factory()->create(['unit' => $unit, 'tax_rate' => $taxRate]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $items, array $overrides = []): array
    {
        return array_merge([
            'store_id' => $this->store->id,
            'supplier_id' => null,
            'supplier_invoice' => 'F-100',
            'purchased_at' => now()->subHour()->toIso8601String(),
            'notes' => null,
            'items' => $items,
        ], $overrides);
    }

    private function record(User $user, Product $product, int $quantity = 2000, int $cost = 1000, ?Store $store = null): Purchase
    {
        return app(PurchaseService::class)->record(
            $user,
            $store ?? $this->store,
            null,
            'F-1',
            now()->subHour(),
            null,
            [['product_id' => $product->id, 'quantity' => $quantity, 'unit_cost_cents' => $cost]],
        );
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('purchases.index'))->assertRedirect(route('login'));
    }

    public function test_cashier_is_forbidden_everywhere(): void
    {
        $cashier = $this->user('cashier');
        $purchase = $this->record($this->user(), $this->product());

        $this->actingAs($cashier)->get(route('purchases.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('purchases.create'))->assertForbidden();
        $this->actingAs($cashier)->post(route('purchases.store'), [])->assertForbidden();
        $this->actingAs($cashier)->get(route('purchases.show', $purchase))->assertForbidden();
        $this->actingAs($cashier)->post(route('purchases.cancel', $purchase), ['reason' => 'Mistake'])->assertForbidden();
    }

    public function test_purchase_of_another_store_is_forbidden(): void
    {
        $other = Store::factory()->create(['code' => 'T99']);
        $purchase = $this->record($this->user('warehouse', $other), $this->product(), store: $other);
        $warehouse = $this->user();

        $this->actingAs($warehouse)->get(route('purchases.show', $purchase))->assertForbidden();
        $this->actingAs($warehouse)->post(route('purchases.cancel', $purchase), ['reason' => 'Mistake'])->assertForbidden();
    }

    public function test_store_filter_ignores_stores_not_accessible(): void
    {
        $other = Store::factory()->create(['code' => 'T99']);
        $this->record($this->user('warehouse', $other), $this->product(), store: $other);
        $mine = $this->record($this->user(), $this->product());

        $this->actingAs($this->user())
            ->get(route('purchases.index', ['store_id' => $other->id]))
            ->assertInertia(fn (Assert $page) => $page->has('purchases.data', 0));

        $this->actingAs($this->user())
            ->get(route('purchases.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('purchases.data', 1)
                ->where('purchases.data.0.id', $mine->id));
    }

    public function test_recording_computes_exact_totals_and_stock(): void
    {
        $kilos = $this->product('kg', 0);
        $pieces = $this->product('piece', 1600);
        $supplier = Supplier::factory()->create();
        $user = $this->user();

        $response = $this->actingAs($user)->post(route('purchases.store'), $this->payload([
            ['product_id' => $kilos->id, 'quantity' => '2.5', 'unit_cost' => '40.00'],
            ['product_id' => $pieces->id, 'quantity' => '3', 'unit_cost' => '12.35'],
        ], ['supplier_id' => $supplier->id]));

        $purchase = Purchase::query()->firstOrFail();
        $response->assertRedirect(route('purchases.show', $purchase));

        $this->assertSame(10000 + 3705, $purchase->total_cents);
        $this->assertSame($purchase->total_cents, $purchase->subtotal_cents);
        $this->assertSame((int) round(3705 * 1600 / 11600), $purchase->tax_cents);
        $this->assertSame('recorded', $purchase->status);
        $this->assertNull($purchase->register_id);
        $this->assertSame($user->id, $purchase->user_id);
        $this->assertSame([10000, 3705], $purchase->items()->orderByDesc('line_total_cents')->pluck('line_total_cents')->all());

        $movements = InventoryMovement::query()->where('source_id', $purchase->id)->get();
        $this->assertCount(2, $movements);
        $this->assertSame(['receipt'], $movements->pluck('type')->unique()->all());
        $this->assertSame('purchase', $movements->first()->source_type);
        $this->assertSame(2500, $kilos->stockAt($this->store));
        $this->assertSame(3000, $pieces->stockAt($this->store));
    }

    public function test_recording_validations(): void
    {
        $user = $this->user();
        $piece = $this->product('piece');
        $kilo = $this->product('kg');
        $inactive = Product::factory()->create(['active' => false]);
        $trashed = Supplier::factory()->create();
        $trashed->delete();
        $other = Store::factory()->create();
        $line = ['product_id' => $kilo->id, 'quantity' => '1', 'unit_cost' => '10'];

        $this->actingAs($user)->post(route('purchases.store'), $this->payload([]))->assertSessionHasErrors('items');
        $this->actingAs($user)->post(route('purchases.store'), $this->payload([['quantity' => '0'] + $line]))->assertSessionHasErrors('items.0.quantity');
        $this->actingAs($user)->post(route('purchases.store'), $this->payload([['product_id' => $piece->id, 'quantity' => '1.5'] + $line]))->assertSessionHasErrors('items.0.quantity');
        $this->actingAs($user)->post(route('purchases.store'), $this->payload([$line, $line]))->assertSessionHasErrors('items.1.product_id');
        $this->actingAs($user)->post(route('purchases.store'), $this->payload([['product_id' => $inactive->id] + $line]))->assertSessionHasErrors('items.0.product_id');
        $this->actingAs($user)->post(route('purchases.store'), $this->payload([$line], ['supplier_id' => $trashed->id]))->assertSessionHasErrors('supplier_id');
        $this->actingAs($user)->post(route('purchases.store'), $this->payload([$line], ['store_id' => $other->id]))->assertSessionHasErrors('store_id');
        $this->actingAs($user)->post(route('purchases.store'), $this->payload([$line], ['purchased_at' => now()->addDay()->toIso8601String()]))->assertSessionHasErrors('purchased_at');

        $this->assertSame(0, Purchase::query()->count());
    }

    public function test_service_rejects_a_store_that_is_not_accessible(): void
    {
        $other = Store::factory()->create();

        $this->expectException(ValidationException::class);

        $this->record($this->user(), $this->product(), store: $other);
    }

    public function test_half_cents_round_and_cost_limits_apply(): void
    {
        $user = $this->user();
        $product = $this->product('kg', 0);
        $line = fn (string $quantity, string $cost) => [['product_id' => $product->id, 'quantity' => $quantity, 'unit_cost' => $cost]];

        // 1 x 29 / 1000 = 0.029 cents: rounds to 0.
        $this->actingAs($user)->post(route('purchases.store'), $this->payload($line('0.001', '0.29')))->assertSessionHasNoErrors();
        // 500 x 1 / 1000 = 0.5 cents: half rounds up to 1.
        $this->actingAs($user)->post(route('purchases.store'), $this->payload($line('0.5', '0.01')))->assertSessionHasNoErrors();

        $this->assertSame([0, 1], Purchase::query()->orderBy('total_cents')->pluck('total_cents')->all());

        $this->actingAs($user)->post(route('purchases.store'), $this->payload($line('1', '1.005')))->assertSessionHasErrors('items.0.unit_cost');
        $this->actingAs($user)->post(route('purchases.store'), $this->payload($line('1', '10000000')))->assertSessionHasErrors('items.0.unit_cost');
    }

    public function test_service_rejects_inactive_or_trashed_store(): void
    {
        $user = $this->user();
        $product = $this->product();

        $this->store->update(['active' => false]);

        try {
            $this->record($user, $product);
            $this->fail('Inactive store accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('store_id', $e->errors());
        }

        $this->store->update(['active' => true]);
        $this->store->delete();

        $this->expectException(ValidationException::class);
        $this->record($user, $product);
    }

    public function test_inventory_movements_link_a_purchase_only_when_the_user_can_view_it(): void
    {
        $warehouse = $this->user();
        $cashier = $this->user('cashier');
        $product = $this->product();
        $purchase = $this->record($warehouse, $product);
        $url = route('inventory.movements', ['product' => $product, 'store_id' => $this->store->id]);

        $this->actingAs($warehouse)->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('movements.data.0.source.type', 'purchase')
            ->where('movements.data.0.source.id', $purchase->id)
            ->where('movements.data.0.source.label', __('purchases.title').' F-1')
            ->where('movements.data.0.source.linkable', true));

        $this->actingAs($cashier)->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('movements.data.0.source.linkable', false));
    }

    public function test_cancel_reverses_stock_and_records_who_and_why(): void
    {
        $product = $this->product();
        $buyer = $this->user();
        $canceller = $this->user();
        $purchase = $this->record($buyer, $product, 4000);

        $this->actingAs($canceller)->post(route('purchases.cancel', $purchase), [])->assertSessionHasErrors('reason');
        $this->assertSame(4000, $product->stockAt($this->store));

        $this->actingAs($canceller)
            ->post(route('purchases.cancel', $purchase), ['reason' => 'Wrong supplier'])
            ->assertRedirect(route('purchases.show', $purchase));

        $this->assertSame('cancelled', $purchase->refresh()->status);
        $this->assertSame(0, $product->stockAt($this->store));

        $adjustment = InventoryMovement::query()->where('source_id', $purchase->id)->where('type', 'adjustment')->sole();
        $this->assertSame(-4000, $adjustment->quantity);
        $this->assertSame($canceller->id, $adjustment->user_id);

        $this->actingAs($canceller)
            ->get(route('purchases.show', $purchase))
            ->assertInertia(fn (Assert $page) => $page
                ->where('purchase.status', 'cancelled')
                ->where('purchase.cancelled_by', $canceller->name)
                ->where('purchase.cancellation_reason', 'Wrong supplier')
                ->where('canCancel', false)
                ->whereNot('purchase.cancelled_at', null));
    }

    public function test_cancelling_twice_fails_even_for_admin(): void
    {
        $purchase = $this->record($this->user(), $this->product());
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->post(route('purchases.cancel', $purchase), ['reason' => 'First'])->assertRedirect();
        $this->actingAs($admin)->post(route('purchases.cancel', $purchase), ['reason' => 'Second'])->assertSessionHasErrors('reason');

        $this->assertSame(1, InventoryMovement::query()->where('type', 'adjustment')->count());
    }

    public function test_create_lists_products_with_images_and_ranks_exact_barcode_first(): void
    {
        $user = $this->user();
        $byName = Product::factory()->create([
            'name' => 'AAA 7501000000001 loose',
            'barcode' => '9990000000009',
            'sku' => 'SKU-BAG',
        ]);
        $exact = Product::factory()->create([
            'name' => 'ZZZ exact',
            'barcode' => '7501000000001',
            'sku' => 'SKU-TEA',
            'image_path' => 'products/tea.webp',
        ]);

        $this->actingAs($user)->get(route('purchases.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('purchases/Create')
                ->count('results', 2)
                ->where('results.0.id', $byName->id)
                ->where('results.0.image_url', null)
                ->where('results.1.id', $exact->id)
                ->where('results.1.image_url', Storage::disk('public')->url('products/tea.webp')));

        $this->actingAs($user)->get(route('purchases.create', ['search' => '7501000000001']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('results.0.id', $exact->id)
                ->where('results.1.id', $byName->id));
    }

    public function test_quick_product_is_created_and_flashed_back_to_the_purchase(): void
    {
        $user = $this->user();

        $this->actingAs($user)->get(route('purchases.create'))
            ->assertInertia(fn (Assert $page) => $page->has('categories')->where('units.0', 'piece'));

        $this->actingAs($user)
            ->from(route('purchases.create'))
            ->post(route('purchases.products.store'), [
                'name' => 'Galletas nuevas',
                'barcode' => '7500000000123',
                'unit' => 'piece',
                'price' => '18.50',
                'tax_rate' => '16',
                'active' => true,
            ])
            ->assertRedirect(route('purchases.create'))
            ->assertInertiaFlash('purchase_product.name', 'Galletas nuevas')
            ->assertInertiaFlash('purchase_product.last_cost_cents', null);

        $this->assertDatabaseHas('products', ['name' => 'Galletas nuevas', 'price_cents' => 1850, 'tax_rate' => 1600]);
    }

    public function test_quick_product_needs_the_manage_products_permission(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('record stock entries');
        $user->assignStores([$this->store->id]);

        $this->actingAs($user)->get(route('purchases.create'))
            ->assertInertia(fn (Assert $page) => $page->where('categories', null));

        $this->actingAs($user)->post(route('purchases.products.store'), [
            'name' => 'Sin permiso',
            'unit' => 'piece',
            'price' => '1',
            'tax_rate' => '16',
            'active' => true,
        ])->assertForbidden();

        $this->assertDatabaseMissing('products', ['name' => 'Sin permiso']);
    }

    public function test_index_filters_by_status_invoice_and_date_in_display_timezone(): void
    {
        $user = $this->user();
        $product = $this->product();

        $service = app(PurchaseService::class);
        $items = [['product_id' => $product->id, 'quantity' => 1000, 'unit_cost_cents' => 100]];
        // 02:00 UTC is still the previous day in Mexico City.
        $early = $service->record($user, $this->store, null, 'ALPHA', Carbon::parse('2026-03-10 02:00:00', 'UTC'), null, $items);
        $late = $service->record($user, $this->store, null, 'BETA', Carbon::parse('2026-03-10 18:00:00', 'UTC'), null, $items);
        $service->cancel($user, $late, 'Mistake');

        $ids = fn (array $query) => $this->actingAs($user)
            ->get(route('purchases.index', $query))
            ->viewData('page')['props']['purchases']['data'];

        $this->assertCount(2, $ids([]));
        $this->assertSame([$late->id], array_column($ids(['status' => 'cancelled']), 'id'));
        $this->assertSame([$early->id], array_column($ids(['search' => 'ALP']), 'id'));
        $this->assertCount(0, $ids(['search' => '%']));
        $this->assertSame([$early->id], array_column($ids(['date_from' => '2026-03-09', 'date_to' => '2026-03-09']), 'id'));
        $this->assertSame([$late->id], array_column($ids(['date_from' => '2026-03-10', 'date_to' => '2026-03-10']), 'id'));
    }
}
