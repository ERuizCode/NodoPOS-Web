<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole($role);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('admin.categories.index'))->assertRedirect(route('login'));
    }

    public function test_cashier_cannot_manage_categories(): void
    {
        $cashier = $this->userWithRole('cashier');
        $category = Category::factory()->create();

        $this->actingAs($cashier)->get(route('admin.categories.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('admin.categories.create'))->assertForbidden();
        $this->actingAs($cashier)->get(route('admin.categories.edit', $category))->assertForbidden();
        $this->actingAs($cashier)->post(route('admin.categories.store'), ['name' => 'New'])->assertForbidden();
        $this->actingAs($cashier)->put(route('admin.categories.update', $category), ['name' => 'Changed'])->assertForbidden();
        $this->actingAs($cashier)->delete(route('admin.categories.destroy', $category))->assertForbidden();
    }

    public function test_cashier_is_forbidden_before_validation(): void
    {
        $cashier = $this->userWithRole('cashier');

        $this->actingAs($cashier)
            ->post(route('admin.categories.store'), ['name' => ''])
            ->assertForbidden()
            ->assertSessionHasNoErrors();
    }

    public function test_warehouse_can_list_categories(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        $beverages = Category::factory()->create(['name' => 'Beverages', 'description' => 'Drinks']);
        Product::factory()->for($beverages)->create();
        Category::factory()->create(['name' => 'Snacks', 'description' => null]);

        $this->actingAs($warehouse)
            ->get(route('admin.categories.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/categories/Index')
                ->has('categories.data', 2)
                ->where('categories.data.0.name', 'Beverages')
                ->where('categories.data.0.description', 'Drinks')
                ->where('categories.data.0.products_count', fn ($count) => (int) $count === 1)
                ->where('categories.data.1.name', 'Snacks')
                ->where('filters.search', '')
            );
    }

    public function test_search_filters_categories_by_name(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        Category::factory()->create(['name' => 'Beverages']);
        Category::factory()->create(['name' => 'Snacks']);

        $this->actingAs($warehouse)
            ->get(route('admin.categories.index', ['search' => 'Bev']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('categories.data', 1)
                ->where('categories.data.0.name', 'Beverages')
                ->where('filters.search', 'Bev')
            );
    }

    public function test_search_treats_like_wildcards_literally(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        Category::factory()->create(['name' => 'A B']);
        Category::factory()->create(['name' => 'A_B']);
        Category::factory()->create(['name' => '50 items']);
        Category::factory()->create(['name' => 'Discount 50%']);

        $this->actingAs($warehouse)
            ->get(route('admin.categories.index', ['search' => 'A_B']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('categories.data', 1)
                ->where('categories.data.0.name', 'A_B')
            );

        $this->actingAs($warehouse)
            ->get(route('admin.categories.index', ['search' => '50%']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('categories.data', 1)
                ->where('categories.data.0.name', 'Discount 50%')
            );
    }

    public function test_warehouse_can_create_a_category(): void
    {
        $warehouse = $this->userWithRole('warehouse');

        $this->actingAs($warehouse)
            ->post(route('admin.categories.store'), ['name' => 'Beverages', 'description' => 'Drinks'])
            ->assertRedirect(route('admin.categories.index'));

        $this->assertDatabaseHas('categories', [
            'name' => 'Beverages',
            'description' => 'Drinks',
            'deleted_at' => null,
        ]);
    }

    public function test_a_category_created_from_the_product_form_returns_there(): void
    {
        $warehouse = $this->userWithRole('warehouse');

        $this->actingAs($warehouse)
            ->from(route('admin.products.create'))
            ->post(route('admin.categories.store'), ['name' => 'Snacks', 'inline' => true])
            ->assertRedirect(route('admin.products.create'))
            ->assertInertiaFlash('created_category.name', 'Snacks');

        $this->assertDatabaseHas('categories', ['name' => 'Snacks']);
    }

    public function test_category_created_from_a_purchase_goes_back_to_the_purchase(): void
    {
        $warehouse = $this->userWithRole('warehouse');

        $this->actingAs($warehouse)
            ->from(route('purchases.create'))
            ->post(route('admin.categories.store'), ['name' => 'Panadería', 'inline' => true])
            ->assertRedirect(route('purchases.create'))
            ->assertInertiaFlash('created_category.name', 'Panadería');
    }

    public function test_inline_category_needs_the_manage_products_permission(): void
    {
        $this->actingAs($this->userWithRole('cashier'))
            ->post(route('admin.categories.store'), ['name' => 'Sin permiso', 'inline' => true])
            ->assertForbidden();

        $this->assertDatabaseMissing('categories', ['name' => 'Sin permiso']);
    }

    public function test_name_is_required_and_unique(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        Category::factory()->create(['name' => 'Beverages']);

        $this->actingAs($warehouse)
            ->post(route('admin.categories.store'), ['name' => ''])
            ->assertSessionHasErrors('name');

        $this->actingAs($warehouse)
            ->post(route('admin.categories.store'), ['name' => 'Beverages'])
            ->assertSessionHasErrors('name');
    }

    public function test_name_can_be_reused_after_soft_delete(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        Category::factory()->create(['name' => 'Beverages'])->delete();

        $this->actingAs($warehouse)
            ->post(route('admin.categories.store'), ['name' => 'Beverages'])
            ->assertRedirect(route('admin.categories.index'));

        $this->assertDatabaseCount('categories', 2);
    }

    public function test_warehouse_can_update_a_category(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        $category = Category::factory()->create(['name' => 'Beverages', 'description' => 'Drinks']);

        $this->actingAs($warehouse)
            ->put(route('admin.categories.update', $category), ['name' => 'Drinks', 'description' => 'Cold drinks'])
            ->assertRedirect(route('admin.categories.index'));

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Drinks',
            'description' => 'Cold drinks',
        ]);
    }

    public function test_warehouse_can_update_a_category_keeping_its_own_name(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        $category = Category::factory()->create(['name' => 'Beverages', 'description' => 'Drinks']);

        $this->actingAs($warehouse)
            ->put(route('admin.categories.update', $category), ['name' => 'Beverages', 'description' => 'Cold drinks'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.categories.index'));

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Beverages',
            'description' => 'Cold drinks',
        ]);
    }

    public function test_update_cannot_take_another_categorys_name(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        Category::factory()->create(['name' => 'Beverages']);
        $category = Category::factory()->create(['name' => 'Snacks']);

        $this->actingAs($warehouse)
            ->put(route('admin.categories.update', $category), ['name' => 'Beverages'])
            ->assertSessionHasErrors('name');

        $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'Snacks']);
    }

    public function test_warehouse_can_soft_delete_a_category(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        $category = Category::factory()->create();

        $this->actingAs($warehouse)
            ->delete(route('admin.categories.destroy', $category))
            ->assertRedirect(route('admin.categories.index'));

        $this->assertSoftDeleted($category);
    }

    public function test_category_with_products_cannot_be_deleted(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        $category = Category::factory()->create();
        Product::factory()->for($category)->create();

        $this->actingAs($warehouse)
            ->from(route('admin.categories.index'))
            ->delete(route('admin.categories.destroy', $category))
            ->assertRedirect(route('admin.categories.index'));

        $this->assertNotSoftDeleted($category);
    }
}
