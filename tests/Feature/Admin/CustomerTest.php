<?php

namespace Tests\Feature\Admin;

use App\Models\Customer;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole($role);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('admin.customers.index'))->assertRedirect(route('login'));
    }

    public function test_warehouse_cannot_manage_customers(): void
    {
        $warehouse = $this->userWithRole('warehouse');
        $customer = Customer::factory()->create();

        $this->actingAs($warehouse)->get(route('admin.customers.index'))->assertForbidden();
        $this->actingAs($warehouse)->get(route('admin.customers.create'))->assertForbidden();
        $this->actingAs($warehouse)->get(route('admin.customers.edit', $customer))->assertForbidden();
        $this->actingAs($warehouse)->post(route('admin.customers.store'), ['name' => 'New'])->assertForbidden();
        $this->actingAs($warehouse)->put(route('admin.customers.update', $customer), ['name' => 'Changed'])->assertForbidden();
        $this->actingAs($warehouse)->delete(route('admin.customers.destroy', $customer))->assertForbidden();
    }

    public function test_warehouse_is_forbidden_before_validation(): void
    {
        $warehouse = $this->userWithRole('warehouse');

        $this->actingAs($warehouse)
            ->post(route('admin.customers.store'), ['name' => ''])
            ->assertForbidden()
            ->assertSessionHasNoErrors();
    }

    public function test_cashier_can_list_customers(): void
    {
        $cashier = $this->userWithRole('cashier');
        Customer::factory()->create([
            'name' => 'Ana',
            'tax_id' => 'AAAA010101AAA',
            'email' => 'ana@example.com',
            'phone' => '5551111111',
        ]);
        Customer::factory()->create([
            'name' => 'Beto',
            'tax_id' => null,
            'email' => null,
            'phone' => null,
        ]);

        $this->actingAs($cashier)
            ->get(route('admin.customers.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/customers/Index')
                ->has('customers.data', 2)
                ->where('customers.data.0.name', 'Ana')
                ->where('customers.data.0.tax_id', 'AAAA010101AAA')
                ->where('customers.data.0.email', 'ana@example.com')
                ->where('customers.data.1.name', 'Beto')
                ->where('filters.search', '')
            );
    }

    public function test_search_filters_customers_by_tax_id_or_email(): void
    {
        $cashier = $this->userWithRole('cashier');
        Customer::factory()->create([
            'name' => 'Ana',
            'tax_id' => 'AAAA010101AAA',
            'email' => 'ana@example.com',
            'phone' => '5551111111',
        ]);
        Customer::factory()->create([
            'name' => 'Beto',
            'tax_id' => 'BBBB010101BBB',
            'email' => 'beto@example.com',
            'phone' => '5552222222',
        ]);

        $this->actingAs($cashier)
            ->get(route('admin.customers.index', ['search' => 'AAAA']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('customers.data', 1)
                ->where('customers.data.0.name', 'Ana')
                ->where('filters.search', 'AAAA')
            );

        $this->actingAs($cashier)
            ->get(route('admin.customers.index', ['search' => 'beto@']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('customers.data', 1)
                ->where('customers.data.0.name', 'Beto')
            );
    }

    public function test_cashier_can_create_a_customer(): void
    {
        $cashier = $this->userWithRole('cashier');

        $this->actingAs($cashier)
            ->post(route('admin.customers.store'), [
                'name' => 'Ana',
                'tax_id' => 'AAAA010101AAA',
                'email' => 'ana@example.com',
                'phone' => '5551111111',
                'address' => 'Calle 1',
                'notes' => 'Pays in cash',
            ])
            ->assertRedirect(route('admin.customers.index'));

        $this->assertDatabaseHas('customers', [
            'name' => 'Ana',
            'tax_id' => 'AAAA010101AAA',
            'email' => 'ana@example.com',
            'phone' => '5551111111',
            'address' => 'Calle 1',
            'notes' => 'Pays in cash',
            'deleted_at' => null,
        ]);
    }

    public function test_name_email_and_tax_id_are_validated(): void
    {
        $cashier = $this->userWithRole('cashier');

        $this->actingAs($cashier)
            ->post(route('admin.customers.store'), ['name' => ''])
            ->assertSessionHasErrors('name');

        $this->actingAs($cashier)
            ->post(route('admin.customers.store'), ['name' => 'Ana', 'email' => 'not-an-email'])
            ->assertSessionHasErrors('email');

        $this->actingAs($cashier)
            ->post(route('admin.customers.store'), ['name' => 'Ana', 'tax_id' => str_repeat('X', 21)])
            ->assertSessionHasErrors('tax_id');
    }

    public function test_cashier_can_update_a_customer(): void
    {
        $cashier = $this->userWithRole('cashier');
        $customer = Customer::factory()->create(['name' => 'Ana', 'email' => 'ana@example.com']);

        $this->actingAs($cashier)
            ->put(route('admin.customers.update', $customer), ['name' => 'Ana López', 'email' => 'ana.lopez@example.com'])
            ->assertRedirect(route('admin.customers.index'));

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'name' => 'Ana López',
            'email' => 'ana.lopez@example.com',
        ]);
    }

    public function test_cashier_can_soft_delete_a_customer(): void
    {
        $cashier = $this->userWithRole('cashier');
        $customer = Customer::factory()->create();

        $this->actingAs($cashier)
            ->delete(route('admin.customers.destroy', $customer))
            ->assertRedirect(route('admin.customers.index'));

        $this->assertSoftDeleted($customer);
    }
}
