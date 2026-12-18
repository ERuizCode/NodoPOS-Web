<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductKitTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Store $store;

    private Product $coffee;

    private Product $bread;

    private Product $kit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole(User::ADMIN_ROLE);
        $this->store = Store::factory()->create();
        RegisterOpening::create([
            'store_id' => $this->store->id,
            'register_id' => Register::factory()->create(['store_id' => $this->store->id])->id,
            'user_id' => $this->admin->id,
            'opening_float_cents' => 0,
            'opened_at' => now(),
            'status' => 'open',
        ]);

        $this->coffee = Product::factory()->create(['name' => 'Coffee', 'unit' => 'piece']);
        $this->bread = Product::factory()->create(['name' => 'Bread', 'unit' => 'piece']);
        $this->kit = Product::factory()->create(['name' => 'Breakfast', 'unit' => 'piece', 'price_cents' => 5000]);
        $this->kit->kitItems()->createMany([
            ['component_id' => $this->coffee->id, 'quantity' => 1000],
            ['component_id' => $this->bread->id, 'quantity' => 2000],
        ]);

        foreach ([[$this->coffee, 10000], [$this->bread, 7000]] as [$product, $quantity]) {
            InventoryMovement::create([
                'store_id' => $this->store->id, 'product_id' => $product->id, 'user_id' => $this->admin->id,
                'type' => 'adjustment', 'quantity' => $quantity, 'occurred_at' => now(),
            ]);
        }
    }

    /** @return array<string, int> */
    private function stock(): array
    {
        return collect([$this->coffee, $this->bread, $this->kit])
            ->mapWithKeys(fn (Product $product) => [$product->name => (int) InventoryMovement::query()->where('product_id', $product->id)->sum('quantity')])
            ->all();
    }

    public function test_selling_returning_and_cancelling_a_kit_moves_its_components(): void
    {
        // Bread limits it: 7 breads / 2 per kit = 3 kits.
        $this->actingAs($this->admin)->get(route('pos.index', ['search' => 'Breakfast']))
            ->assertInertia(fn (Assert $page) => $page->where('results.0.stock', 3000));

        $this->actingAs($this->admin)->post(route('pos.sales.store'), [
            'items' => [['product_id' => $this->kit->id, 'quantity' => 2]],
            'payments' => [['method' => 'card', 'amount' => 100]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['Coffee' => 8000, 'Bread' => 3000, 'Breakfast' => 0], $this->stock());

        $sale = Sale::with('items')->sole();
        $this->actingAs($this->admin)->post(route('sales.returns.store', $sale), [
            'reason' => 'Cold',
            'items' => [['sale_item_id' => $sale->items->sole()->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['Coffee' => 9000, 'Bread' => 5000, 'Breakfast' => 0], $this->stock());

        $this->actingAs($this->admin)->post(route('pos.sales.store'), [
            'items' => [['product_id' => $this->kit->id, 'quantity' => 1]],
            'payments' => [['method' => 'card', 'amount' => 50]],
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('sales.cancel', Sale::query()->latest('sequence')->first()), ['reason' => 'Mistake'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['Coffee' => 9000, 'Bread' => 5000, 'Breakfast' => 0], $this->stock());
    }

    public function test_returns_and_cancels_use_the_recipe_as_sold(): void
    {
        $this->actingAs($this->admin)->post(route('pos.sales.store'), [
            'items' => [['product_id' => $this->kit->id, 'quantity' => 2]],
            'payments' => [['method' => 'card', 'amount' => 100]],
        ])->assertSessionHasNoErrors();

        // The recipe changes after the sale: one bread instead of two, and no coffee.
        $this->kit->kitItems()->delete();
        $this->kit->kitItems()->create(['component_id' => $this->bread->id, 'quantity' => 1000]);

        $sale = Sale::with('items')->sole();
        $this->actingAs($this->admin)->post(route('sales.returns.store', $sale), [
            'reason' => 'Cold',
            'items' => [['sale_item_id' => $sale->items->sole()->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(['Coffee' => 9000, 'Bread' => 5000, 'Breakfast' => 0], $this->stock());
    }

    public function test_kits_hold_no_stock_of_their_own(): void
    {
        $other = Store::factory()->create();

        $this->actingAs($this->admin)->post(route('transfers.store'), [
            'from_store_id' => $this->store->id,
            'to_store_id' => $other->id,
            'items' => [['product_id' => $this->kit->id, 'quantity' => 1]],
        ])->assertSessionHasErrors(['items.0.product_id' => __('products.not_stockable')]);

        $this->actingAs($this->admin)->get(route('inventory.index', ['store_id' => $this->store->id]))
            ->assertInertia(fn (Assert $page) => $page->where('products.data', fn ($rows) => collect($rows)->pluck('name')->doesntContain('Breakfast')));
    }

    public function test_a_component_of_a_kit_cannot_be_deleted_until_the_kit_is(): void
    {
        $response = $this->actingAs($this->admin)
            ->from(route('admin.products.index'))
            ->delete(route('admin.products.destroy', $this->coffee))
            ->assertRedirect(route('admin.products.index'));

        $this->assertSame(__('products.delete_used_in_kit'), $response->baseResponse->getSession()->get('inertia.flash_data')['toast']['message'] ?? null);
        $this->assertNotSoftDeleted($this->coffee);

        $this->actingAs($this->admin)
            ->delete(route('admin.products.destroy', $this->kit))
            ->assertRedirect(route('admin.products.index'));
        $this->assertSoftDeleted($this->kit);

        $this->actingAs($this->admin)
            ->delete(route('admin.products.destroy', $this->coffee))
            ->assertRedirect(route('admin.products.index'));
        $this->assertSoftDeleted($this->coffee);
    }

    public function test_kits_are_one_level(): void
    {
        $data = ['unit' => 'piece', 'price' => '10', 'tax_rate' => '16', 'active' => true, 'kit_items_sent' => '1'];

        // Another kit as component, the product itself, a repeated component, or a component turned into a kit.
        $this->actingAs($this->admin)->post(route('admin.products.store'), [...$data, 'name' => 'Combo', 'kit_items' => [['component_id' => $this->kit->id, 'quantity' => '1']]])
            ->assertSessionHasErrors(['kit_items' => __('products.invalid_components')]);
        $this->actingAs($this->admin)->put(route('admin.products.update', $this->bread), [...$data, 'name' => 'Bread', 'kit_items' => [['component_id' => $this->bread->id, 'quantity' => '1']]])
            ->assertSessionHasErrors(['kit_items' => __('products.invalid_components')]);
        $this->actingAs($this->admin)->post(route('admin.products.store'), [...$data, 'name' => 'Combo', 'kit_items' => [['component_id' => $this->bread->id, 'quantity' => '1'], ['component_id' => $this->bread->id, 'quantity' => '2']]])
            ->assertSessionHasErrors(['kit_items' => __('products.invalid_components')]);
        $this->actingAs($this->admin)->put(route('admin.products.update', $this->coffee), [...$data, 'name' => 'Coffee', 'kit_items' => [['component_id' => $this->bread->id, 'quantity' => '1']]])
            ->assertSessionHasErrors(['kit_items' => __('products.cannot_be_kit')]);

        $this->actingAs($this->admin)->post(route('admin.products.store'), [...$data, 'name' => 'Combo', 'kit_items' => [['component_id' => $this->bread->id, 'quantity' => '1.5']]])
            ->assertSessionHasNoErrors();
        $this->assertSame(1500, Product::query()->where('name', 'Combo')->sole()->kitItems()->sole()->quantity);

        // Sending the flag with no rows turns the kit back into a regular product.
        $this->actingAs($this->admin)->put(route('admin.products.update', $this->kit), [...$data, 'name' => 'Breakfast'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->kit->kitItems()->count());
    }
}
