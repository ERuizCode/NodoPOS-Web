<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductStore;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole($role);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Coffee',
            'barcode' => '1234567890123',
            'sku' => 'SKU-1',
            'category_id' => null,
            'description' => null,
            'unit' => 'piece',
            'price' => '19.99',
            'tax_rate' => '16',
            'active' => true,
        ], $overrides);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('admin.products.index'))->assertRedirect(route('login'));
    }

    public function test_cashier_cannot_manage_products(): void
    {
        $cashier = $this->userWithRole('cashier');
        $product = Product::factory()->create();

        $this->actingAs($cashier)->get(route('admin.products.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('admin.products.create'))->assertForbidden();
        $this->actingAs($cashier)->get(route('admin.products.edit', $product))->assertForbidden();
        $this->actingAs($cashier)->post(route('admin.products.store'), $this->payload())->assertForbidden();
        $this->actingAs($cashier)->put(route('admin.products.update', $product), $this->payload())->assertForbidden();
        $this->actingAs($cashier)->delete(route('admin.products.destroy', $product))->assertForbidden();
    }

    public function test_cashier_is_forbidden_before_validation(): void
    {
        $cashier = $this->userWithRole('cashier');

        $this->actingAs($cashier)
            ->post(route('admin.products.store'), ['name' => ''])
            ->assertForbidden()
            ->assertSessionHasNoErrors();
    }

    public function test_warehouse_can_list_and_search_products(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        $category = Category::factory()->create(['name' => 'Drinks']);
        Product::factory()->for($category)->create([
            'name' => 'Coffee',
            'barcode' => '1111111111111',
            'sku' => 'SKU-COFFEE',
            'price_cents' => 1999,
        ]);
        Product::factory()->create([
            'name' => 'Tea',
            'barcode' => '2222222222222',
            'sku' => 'SKU-TEA',
        ]);

        $this->actingAs($warehouse)
            ->get(route('admin.products.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/products/Index')
                ->has('products.data', 2)
                ->where('products.data.0.name', 'Coffee')
                ->where('products.data.0.barcode', '1111111111111')
                ->where('products.data.0.sku', 'SKU-COFFEE')
                ->where('products.data.0.category', 'Drinks')
                ->where('products.data.0.price_cents', 1999)
                ->where('products.data.1.name', 'Tea')
                ->where('filters.search', '')
            );

        $this->actingAs($warehouse)
            ->get(route('admin.products.index', ['search' => 'Coffee']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('products.data', 1)
                ->where('products.data.0.name', 'Coffee')
            );

        $this->actingAs($warehouse)
            ->get(route('admin.products.index', ['search' => '2222222222222']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('products.data', 1)
                ->where('products.data.0.name', 'Tea')
            );

        $this->actingAs($warehouse)
            ->get(route('admin.products.index', ['search' => 'SKU-TEA']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('products.data', 1)
                ->where('products.data.0.name', 'Tea')
            );
    }

    public function test_warehouse_can_create_a_product(): void
    {
        $warehouse = $this->userWithRole('warehouse');

        $this->actingAs($warehouse)
            ->post(route('admin.products.store'), $this->payload())
            ->assertRedirect(route('admin.products.index'));

        $this->assertDatabaseHas('products', [
            'name' => 'Coffee',
            'barcode' => '1234567890123',
            'sku' => 'SKU-1',
            'unit' => 'piece',
            'price_cents' => 1999,
            'tax_rate' => 1600,
            'active' => true,
            'deleted_at' => null,
        ]);
    }

    public function test_product_validation(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        Product::factory()->create(['barcode' => '111', 'sku' => 'SKU-1']);

        $invalidPayloads = [
            'name' => $this->payload(['barcode' => '222', 'sku' => 'SKU-2', 'name' => '']),
            'unit' => $this->payload(['barcode' => '222', 'sku' => 'SKU-2', 'unit' => 'ton']),
            'price' => $this->payload(['barcode' => '222', 'sku' => 'SKU-2', 'price' => '-1']),
            'price_decimal' => $this->payload(['barcode' => '222', 'sku' => 'SKU-2', 'price' => '19.999']),
        ];

        foreach ($invalidPayloads as $field => $payload) {
            $errorField = str_starts_with($field, 'price') ? 'price' : $field;

            $this->actingAs($warehouse)
                ->post(route('admin.products.store'), $payload)
                ->assertSessionHasErrors($errorField);
        }

        $this->actingAs($warehouse)
            ->post(route('admin.products.store'), $this->payload(['barcode' => '111', 'sku' => 'SKU-2', 'name' => 'Other']))
            ->assertSessionHasErrors('barcode');

        $this->actingAs($warehouse)
            ->post(route('admin.products.store'), $this->payload(['barcode' => '222', 'sku' => 'SKU-1', 'name' => 'Other']))
            ->assertSessionHasErrors('sku');
    }

    public function test_barcode_can_be_reused_after_soft_delete_and_null_barcodes_are_allowed(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        Product::factory()->create(['barcode' => '111'])->delete();

        $this->actingAs($warehouse)
            ->post(route('admin.products.store'), $this->payload(['barcode' => '111', 'sku' => 'SKU-1']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.products.index'));

        $this->actingAs($warehouse)
            ->post(route('admin.products.store'), $this->payload(['name' => 'No barcode', 'barcode' => null, 'sku' => 'SKU-2']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.products.index'));

        $this->actingAs($warehouse)
            ->post(route('admin.products.store'), $this->payload(['name' => 'Also no barcode', 'barcode' => null, 'sku' => 'SKU-3']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.products.index'));

        $this->assertDatabaseCount('products', 4);
    }

    public function test_warehouse_can_update_a_product_keeping_its_own_barcode(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        $product = Product::factory()->create([
            'name' => 'Coffee',
            'barcode' => '123',
            'sku' => 'SKU-1',
        ]);

        $this->actingAs($warehouse)
            ->put(route('admin.products.update', $product), $this->payload([
                'name' => 'Espresso',
                'barcode' => '123',
                'sku' => 'SKU-1',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.products.index'));

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Espresso',
            'barcode' => '123',
            'sku' => 'SKU-1',
        ]);
    }

    public function test_warehouse_can_soft_delete_a_product(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        $product = Product::factory()->create();

        $this->actingAs($warehouse)
            ->delete(route('admin.products.destroy', $product))
            ->assertRedirect(route('admin.products.index'));

        $this->assertSoftDeleted($product);
    }

    public function test_admin_can_save_and_update_store_prices(): void
    {
        $admin = $this->userWithRole('admin');
        $storeA = Store::factory()->create();
        $storeB = Store::factory()->create();

        $this->actingAs($admin)
            ->post(route('admin.products.store'), $this->payload([
                'store_prices' => [
                    ['store_id' => $storeA->id, 'price' => '25.50', 'min_stock' => '2.5'],
                    ['store_id' => $storeB->id, 'price' => '', 'min_stock' => '0'],
                ],
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.products.index'));

        $product = Product::firstOrFail();

        $this->assertDatabaseHas('product_store', [
            'product_id' => $product->id,
            'store_id' => $storeA->id,
            'price_cents' => 2550,
            'min_stock' => 2500,
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('product_store', [
            'product_id' => $product->id,
            'store_id' => $storeB->id,
            'price_cents' => null,
            'min_stock' => 0,
            'deleted_at' => null,
        ]);
        $this->assertDatabaseCount('product_store', 2);

        $this->actingAs($admin)
            ->put(route('admin.products.update', $product), $this->payload([
                'store_prices' => [
                    ['store_id' => $storeA->id, 'price' => '30', 'min_stock' => '3'],
                    ['store_id' => $storeB->id, 'price' => '9.99', 'min_stock' => '1.5'],
                ],
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.products.index'));

        $this->assertDatabaseCount('product_store', 2);
        $this->assertDatabaseHas('product_store', [
            'product_id' => $product->id,
            'store_id' => $storeA->id,
            'price_cents' => 3000,
            'min_stock' => 3000,
        ]);
        $this->assertDatabaseHas('product_store', [
            'product_id' => $product->id,
            'store_id' => $storeB->id,
            'price_cents' => 999,
            'min_stock' => 1500,
        ]);
    }

    public function test_store_prices_are_limited_to_the_users_stores(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $mine = Store::factory()->create(['active' => true]);
        $other = Store::factory()->create(['active' => true]);
        $user = User::factory()->create();
        $user->givePermissionTo(['manage products', 'edit prices']);
        $user->assignStores([$mine->id]);

        $this->actingAs($user)->get(route('admin.products.create'))
            ->assertInertia(fn (Assert $page) => $page->has('stores', 1)->where('stores.0.id', $mine->id));

        $this->actingAs($user)->post(route('admin.products.store'), $this->payload([
            'store_prices' => [['store_id' => $other->id, 'price' => '1', 'min_stock' => '0']],
        ]))->assertSessionHasErrors(['store_prices.0.store_id' => __('common.store_not_allowed')]);
        $this->assertSame(0, Product::count());
    }

    public function test_warehouse_cannot_save_store_prices(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        $store = Store::factory()->create();

        $this->actingAs($warehouse)
            ->post(route('admin.products.store'), $this->payload([
                'store_prices' => [
                    ['store_id' => $store->id, 'price' => '25.50', 'min_stock' => '2.5'],
                ],
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.products.index'));

        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseCount('product_store', 0);
    }

    public function test_admin_saving_a_soft_deleted_store_price_restores_it(): void
    {
        $admin = $this->userWithRole('admin');
        $store = Store::factory()->create();

        $this->actingAs($admin)
            ->post(route('admin.products.store'), $this->payload([
                'store_prices' => [
                    ['store_id' => $store->id, 'price' => '25.50', 'min_stock' => '2.5'],
                ],
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.products.index'));

        $product = Product::firstOrFail();
        $productStore = ProductStore::where('product_id', $product->id)
            ->where('store_id', $store->id)
            ->firstOrFail();
        $productStore->delete();

        $this->actingAs($admin)
            ->put(route('admin.products.update', $product), $this->payload([
                'store_prices' => [
                    ['store_id' => $store->id, 'price' => '30', 'min_stock' => '3'],
                ],
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.products.index'));

        $this->assertDatabaseCount('product_store', 1);
        $this->assertDatabaseHas('product_store', [
            'id' => $productStore->id,
            'product_id' => $product->id,
            'store_id' => $store->id,
            'price_cents' => 3000,
            'min_stock' => 3000,
            'deleted_at' => null,
        ]);
    }

    public function test_warehouse_cannot_change_store_prices_on_update(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        $store = Store::factory()->create();
        $product = Product::factory()->create();
        $productStore = ProductStore::create([
            'product_id' => $product->id,
            'store_id' => $store->id,
            'price_cents' => 2550,
            'min_stock' => 2500,
        ]);

        $this->actingAs($warehouse)
            ->put(route('admin.products.update', $product), $this->payload([
                'store_prices' => [
                    ['store_id' => $store->id, 'price' => '99.99', 'min_stock' => '9'],
                ],
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.products.index'));

        $this->assertDatabaseCount('product_store', 1);
        $this->assertDatabaseHas('product_store', [
            'id' => $productStore->id,
            'product_id' => $product->id,
            'store_id' => $store->id,
            'price_cents' => 2550,
            'min_stock' => 2500,
            'deleted_at' => null,
        ]);
    }

    public function test_form_sends_stores_only_when_user_can_edit_prices(): void
    {
        $admin = $this->userWithRole('admin');
        $warehouse = $this->userWithRole('warehouse');
        Store::factory()->create(['code' => 'T01', 'name' => 'Main Store', 'active' => true]);

        $this->actingAs($admin)
            ->get(route('admin.products.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/products/Form')
                ->where('product', null)
                ->where('canEditStorePrices', true)
                ->has('categories')
                ->has('units')
                ->has('stores', 1)
                ->where('stores.0.code', 'T01')
                ->where('stores.0.name', 'Main Store')
                ->where('stores.0.price', null)
            );

        $this->actingAs($warehouse)
            ->get(route('admin.products.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/products/Form')
                ->where('product', null)
                ->where('canEditStorePrices', false)
                ->missing('stores')
            );
    }
}
