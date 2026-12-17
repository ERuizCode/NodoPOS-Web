<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\SaleItem;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CfdiDataTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole(User::ADMIN_ROLE);
    }

    public function test_product_fiscal_fields_are_validated_and_snapshotted_on_sales(): void
    {
        $payload = ['name' => 'Soda', 'unit' => 'piece', 'price' => '20', 'tax_rate' => '16', 'active' => true];

        $this->actingAs($this->admin)->post(route('admin.products.store'), [...$payload, 'sat_product_code' => '5020', 'sat_unit_code' => 'h87', 'ieps_rate' => '400'])
            ->assertSessionHasErrors(['sat_product_code', 'sat_unit_code', 'ieps_rate']);

        $this->actingAs($this->admin)->post(route('admin.products.store'), [...$payload, 'sat_product_code' => '50202306', 'sat_unit_code' => 'H87', 'ieps_rate' => '8'])
            ->assertSessionHasNoErrors();

        $product = Product::sole();
        $this->assertSame(['50202306', 'H87', 800], [$product->sat_product_code, $product->sat_unit_code, $product->ieps_rate]);

        $store = Store::factory()->create();
        RegisterOpening::create([
            'store_id' => $store->id,
            'register_id' => Register::factory()->create(['store_id' => $store->id])->id,
            'user_id' => $this->admin->id,
            'opening_float_cents' => 0,
            'opened_at' => now(),
            'status' => 'open',
        ]);

        $this->actingAs($this->admin)->post(route('pos.sales.store'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 20]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(800, SaleItem::sole()->ieps_rate);
    }

    public function test_customer_and_store_tax_data(): void
    {
        $customer = Customer::factory()->create();

        $this->actingAs($this->admin)->put(route('admin.customers.update', $customer), [
            'name' => $customer->name, 'tax_regime' => '61', 'tax_postal_code' => 'abcde', 'cfdi_use' => 'gastos',
        ])->assertSessionHasErrors(['tax_regime', 'tax_postal_code', 'cfdi_use']);

        $this->actingAs($this->admin)->put(route('admin.customers.update', $customer), [
            'name' => $customer->name, 'legal_name' => 'ACME SA DE CV', 'tax_regime' => '601', 'tax_postal_code' => '06600', 'cfdi_use' => 'G03',
        ])->assertSessionHasNoErrors();

        $this->assertSame(['ACME SA DE CV', '601', '06600', 'G03'], array_values($customer->fresh()->only(['legal_name', 'tax_regime', 'tax_postal_code', 'cfdi_use'])));

        $store = Store::factory()->create();
        $this->actingAs($this->admin)->put(route('admin.stores.update', $store), [
            'code' => $store->code, 'name' => $store->name, 'locale' => 'es', 'active' => true,
            'legal_name' => 'Tienda SA', 'tax_regime' => '626', 'postal_code' => '64000',
        ])->assertSessionHasNoErrors();

        $this->assertSame(['Tienda SA', '626', '64000'], array_values($store->fresh()->only(['legal_name', 'tax_regime', 'postal_code'])));
    }
}
