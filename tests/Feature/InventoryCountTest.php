<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryCount;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Store;
use App\Models\User;
use App\Services\SaleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InventoryCountTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->store = Store::factory()->create(['code' => 'T01']);
    }

    private function user(string $role, ?Store $store = null): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $user->assignStores([($store ?? $this->store)->id]);

        return $user;
    }

    private function product(int $stock, string $unit = 'piece', ?Category $category = null): Product
    {
        $product = Product::factory()->create([
            'unit' => $unit, 'price_cents' => 1000, 'tax_rate' => 0, 'category_id' => $category?->id,
        ]);

        if ($stock !== 0) {
            $product->movements()->create([
                'store_id' => $this->store->id, 'type' => 'receipt', 'quantity' => $stock, 'occurred_at' => now(),
            ]);
        }

        return $product;
    }

    private function start(User $user, array $data = []): InventoryCount
    {
        $this->actingAs($user)->post(route('inventory.counts.store'), ['store_id' => $this->store->id] + $data)
            ->assertSessionHasNoErrors();

        return InventoryCount::query()->latest()->firstOrFail();
    }

    public function test_applying_a_count_adjusts_only_the_differences_using_stock_at_apply_time(): void
    {
        $warehouse = $this->user('warehouse');
        $short = $this->product(10000);
        $exact = $this->product(5000);
        $uncounted = $this->product(7000);

        $count = $this->start($warehouse, ['notes' => 'Year end']);
        $this->assertSame('open', $count->status);

        $this->actingAs($warehouse)->put(route('inventory.counts.update', $count), ['lines' => [
            ['product_id' => $short->id, 'counted' => '8'],
            ['product_id' => $exact->id, 'counted' => '5'],
        ]])->assertSessionHasNoErrors();

        // A sale after counting began: the count still sets stock to what was counted.
        $cashier = $this->user('cashier');
        $register = Register::factory()->create(['store_id' => $this->store->id]);
        $opening = RegisterOpening::create([
            'store_id' => $this->store->id, 'register_id' => $register->id, 'user_id' => $cashier->id,
            'opening_float_cents' => 0, 'opened_at' => now(), 'status' => 'open',
        ]);
        app(SaleService::class)->sell($cashier, $opening,
            [['product_id' => $short->id, 'quantity' => 1000, 'discount_type' => null, 'discount_value' => 0]],
            [['method' => 'cash', 'amount' => 1000, 'tendered' => null, 'reference' => null]], null);

        $this->actingAs($warehouse)->post(route('inventory.counts.apply', $count))
            ->assertRedirect(route('inventory.counts.show', $count));

        $count->refresh();
        $this->assertSame('applied', $count->status);
        $this->assertSame($warehouse->id, $count->applied_by);
        $this->assertSame(8000, $short->stockAt($this->store));
        $this->assertSame(5000, $exact->stockAt($this->store));
        $this->assertSame(7000, $uncounted->stockAt($this->store));

        $movement = InventoryMovement::query()->where('source_type', 'inventory_count')->sole();
        $this->assertSame($short->id, $movement->product_id);
        $this->assertSame(-1000, $movement->quantity);
        $this->assertSame('adjustment', $movement->type);
        $this->assertSame('Year end', $movement->notes);

        $item = $count->items()->where('product_id', $short->id)->sole();
        $this->assertSame(9000, $item->expected_quantity);
        $this->assertSame(-1000, $item->difference);

        // Applied counts are read-only.
        $this->actingAs($warehouse)->put(route('inventory.counts.update', $count), ['lines' => [
            ['product_id' => $short->id, 'counted' => '1'],
        ]])->assertSessionHasErrors(['lines' => __('inventory_counts.not_open')]);
        $this->actingAs($warehouse)->post(route('inventory.counts.apply', $count))
            ->assertSessionHasErrors(['count' => __('inventory_counts.not_open')]);

        $this->actingAs($warehouse)->get(route('inventory.counts.show', $count))
            ->assertInertia(fn (Assert $page) => $page
                ->component('inventory/counts/Show')
                ->where('canEdit', false)
                ->has('products.data', 2));
    }

    public function test_one_open_count_per_store_and_empty_counts_cannot_be_applied(): void
    {
        $warehouse = $this->user('warehouse');
        $count = $this->start($warehouse);

        $this->actingAs($warehouse)->post(route('inventory.counts.store'), ['store_id' => $this->store->id])
            ->assertSessionHasErrors(['store_id' => __('inventory_counts.already_open')]);

        $this->actingAs($warehouse)->post(route('inventory.counts.apply', $count))
            ->assertSessionHasErrors(['count' => __('inventory_counts.empty')]);

        $this->actingAs($warehouse)->post(route('inventory.counts.cancel', $count))->assertRedirect();
        $this->assertSame('cancelled', $count->fresh()->status);

        $this->start($warehouse);
        $this->assertSame(2, InventoryCount::count());
    }

    public function test_lines_respect_category_whole_units_and_can_be_removed(): void
    {
        $warehouse = $this->user('warehouse');
        $drinks = Category::factory()->create();
        $water = $this->product(1000, 'piece', $drinks);
        $water->update(['image_path' => 'products/water.webp']);
        $rice = $this->product(1000, 'kg');

        $count = $this->start($warehouse, ['category_id' => $drinks->id]);

        $this->actingAs($warehouse)->put(route('inventory.counts.update', $count), ['lines' => [
            ['product_id' => $rice->id, 'counted' => '1.5'],
        ]])->assertSessionHasErrors(['lines' => __('inventory_counts.invalid_product')]);

        $this->actingAs($warehouse)->put(route('inventory.counts.update', $count), ['lines' => [
            ['product_id' => $water->id, 'counted' => '1.5'],
        ]])->assertSessionHasErrors(['lines.0.counted' => __('pos.whole_quantity')]);

        $this->actingAs($warehouse)->put(route('inventory.counts.update', $count), ['lines' => [
            ['product_id' => $water->id, 'counted' => '3'],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(3000, $count->items()->sole()->counted_quantity);

        $this->actingAs($warehouse)->put(route('inventory.counts.update', $count), ['lines' => [
            ['product_id' => $water->id, 'counted' => null],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(0, $count->items()->count());

        $this->actingAs($warehouse)->get(route('inventory.counts.show', $count))
            ->assertInertia(fn (Assert $page) => $page
                ->where('canEdit', true)
                ->has('products.data', 1)
                ->where('products.data.0.id', $water->id)
                ->where('products.data.0.stock', 1000)
                ->where('products.data.0.image_url', Storage::disk('public')->url('products/water.webp')));
    }

    public function test_permissions_and_store_access(): void
    {
        $cashier = $this->user('cashier');
        $this->actingAs($cashier)->get(route('inventory.counts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canStart', false));
        $this->actingAs($cashier)->post(route('inventory.counts.store'), ['store_id' => $this->store->id])
            ->assertForbidden();

        $count = $this->start($this->user('warehouse'));
        $this->actingAs($cashier)->post(route('inventory.counts.apply', $count))->assertForbidden();

        $foreign = $this->user('warehouse', Store::factory()->create());
        $this->actingAs($foreign)->get(route('inventory.counts.show', $count))->assertForbidden();
        $this->actingAs($foreign)->post(route('inventory.counts.cancel', $count))->assertForbidden();
        $this->actingAs($foreign)->post(route('inventory.counts.store'), ['store_id' => $this->store->id])
            ->assertSessionHasErrors(['store_id' => __('common.store_not_allowed')]);
    }
}
