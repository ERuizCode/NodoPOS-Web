<?php

namespace Tests\Feature;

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

class ProductVariantTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Product $shirt;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole(User::ADMIN_ROLE);
        $this->shirt = Product::factory()->create(['name' => 'Shirt', 'unit' => 'piece', 'price_cents' => 20000]);
    }

    private function variant(string $name, array $attributes = []): Product
    {
        return Product::factory()->create(['name' => $name, 'parent_id' => $this->shirt->id, 'unit' => 'piece', ...$attributes]);
    }

    public function test_pos_nests_variants_and_only_sells_them(): void
    {
        $small = $this->variant('Shirt S', ['price_cents' => 19000, 'barcode' => '111']);
        $this->variant('Shirt M');

        $store = Store::factory()->create();
        RegisterOpening::create([
            'store_id' => $store->id,
            'register_id' => Register::factory()->create(['store_id' => $store->id])->id,
            'user_id' => $this->admin->id,
            'opening_float_cents' => 0,
            'opened_at' => now(),
            'status' => 'open',
        ]);

        $this->actingAs($this->admin)->get(route('pos.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->count('results', 1)
                ->where('results.0.name', 'Shirt')
                ->count('results.0.variants', 2)
                ->where('results.0.variants.1.price_cents', 19000));

        // A search finds the variant itself, e.g. by its barcode.
        $this->actingAs($this->admin)->get(route('pos.index', ['search' => '111']))
            ->assertInertia(fn (Assert $page) => $page->where('results.0.id', $small->id));

        $this->actingAs($this->admin)->post(route('pos.sales.store'), [
            'items' => [['product_id' => $this->shirt->id, 'quantity' => 1]],
            'payments' => [['method' => 'card', 'amount' => 200]],
        ])->assertSessionHasErrors(['items.0.product_id' => __('pos.choose_variant')]);

        $this->actingAs($this->admin)->post(route('pos.sales.store'), [
            'items' => [['product_id' => $small->id, 'quantity' => 1]],
            'payments' => [['method' => 'card', 'amount' => 190]],
        ])->assertSessionHasNoErrors();

        $this->assertSame('Shirt S', Sale::sole()->items()->sole()->product_name);
    }

    public function test_variants_are_one_level_and_protect_their_parent(): void
    {
        $small = $this->variant('Shirt S');
        $data = ['unit' => 'piece', 'price' => '100', 'tax_rate' => '16', 'active' => true];

        // A variant of a variant, a product with variants becoming a variant, or itself as parent.
        $this->actingAs($this->admin)->post(route('admin.products.store'), [...$data, 'name' => 'Nested', 'parent_id' => $small->id])
            ->assertSessionHasErrors('parent_id');
        $other = Product::factory()->create();
        $this->actingAs($this->admin)->put(route('admin.products.update', $this->shirt), [...$data, 'name' => 'Shirt', 'parent_id' => $other->id])
            ->assertSessionHasErrors(['parent_id' => __('products.has_variants')]);
        $this->actingAs($this->admin)->put(route('admin.products.update', $other), [...$data, 'name' => 'Other', 'parent_id' => $other->id])
            ->assertSessionHasErrors('parent_id');

        $this->actingAs($this->admin)->post(route('admin.products.store'), [...$data, 'name' => 'Shirt L', 'parent_id' => $this->shirt->id])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, $this->shirt->variants()->count());

        $this->actingAs($this->admin)->delete(route('admin.products.destroy', $this->shirt));
        $this->assertNotSoftDeleted($this->shirt);

        $this->actingAs($this->admin)->get(route('admin.products.create', ['parent' => $this->shirt->id]))
            ->assertInertia(fn (Assert $page) => $page->where('template.parent_id', $this->shirt->id)->where('template.price', '200.00'));

        // A malformed ?parent[]= must not crash the form.
        $this->actingAs($this->admin)->get(route('admin.products.create').'?parent[]='.$this->shirt->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('template', null));
    }
}
