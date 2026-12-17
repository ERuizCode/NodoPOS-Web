<?php

namespace Tests\Feature\Admin;

use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SupplierTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole($role);
    }

    private function userWithPermission(string $permission): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->givePermissionTo($permission);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('admin.suppliers.index'))->assertRedirect(route('login'));
    }

    public function test_cashier_cannot_manage_suppliers(): void
    {
        $cashier = $this->userWithRole('cashier');
        $supplier = Supplier::factory()->create();

        $this->actingAs($cashier)->get(route('admin.suppliers.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('admin.suppliers.create'))->assertForbidden();
        $this->actingAs($cashier)->get(route('admin.suppliers.edit', $supplier))->assertForbidden();
        $this->actingAs($cashier)->post(route('admin.suppliers.store'), ['name' => 'New'])->assertForbidden();
        $this->actingAs($cashier)->put(route('admin.suppliers.update', $supplier), ['name' => 'Changed'])->assertForbidden();
        $this->actingAs($cashier)->delete(route('admin.suppliers.destroy', $supplier))->assertForbidden();
    }

    public function test_cashier_is_forbidden_before_validation(): void
    {
        $cashier = $this->userWithRole('cashier');

        $this->actingAs($cashier)
            ->post(route('admin.suppliers.store'), ['name' => ''])
            ->assertForbidden()
            ->assertSessionHasNoErrors();
    }

    public function test_user_with_the_permission_can_list_suppliers(): void
    {
        $user = $this->userWithPermission('manage suppliers');
        Supplier::factory()->create([
            'name' => 'Acme',
            'contact_name' => 'Ana',
            'email' => 'ana@acme.com',
            'phone' => '5551111111',
        ]);
        Supplier::factory()->create([
            'name' => 'Globex',
            'contact_name' => null,
            'email' => null,
            'phone' => null,
        ]);

        $this->actingAs($user)
            ->get(route('admin.suppliers.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/suppliers/Index')
                ->has('suppliers.data', 2)
                ->where('suppliers.data.0.name', 'Acme')
                ->where('suppliers.data.0.contact_name', 'Ana')
                ->where('suppliers.data.0.email', 'ana@acme.com')
                ->where('suppliers.data.1.name', 'Globex')
                ->where('filters.search', '')
            );
    }

    public function test_search_filters_suppliers_by_tax_id_or_phone(): void
    {
        $user = $this->userWithPermission('manage suppliers');
        Supplier::factory()->create([
            'name' => 'Acme',
            'tax_id' => 'AAAA010101AAA',
            'email' => 'ana@acme.com',
            'phone' => '5551111111',
        ]);
        Supplier::factory()->create([
            'name' => 'Globex',
            'tax_id' => 'BBBB010101BBB',
            'email' => 'beto@globex.com',
            'phone' => '5552222222',
        ]);

        $this->actingAs($user)
            ->get(route('admin.suppliers.index', ['search' => 'AAAA']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('suppliers.data', 1)
                ->where('suppliers.data.0.name', 'Acme')
                ->where('filters.search', 'AAAA')
            );

        $this->actingAs($user)
            ->get(route('admin.suppliers.index', ['search' => '2222']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('suppliers.data', 1)
                ->where('suppliers.data.0.name', 'Globex')
            );
    }

    public function test_user_with_the_permission_can_create_a_supplier(): void
    {
        $user = $this->userWithPermission('manage suppliers');

        $this->actingAs($user)
            ->post(route('admin.suppliers.store'), [
                'name' => 'Acme',
                'tax_id' => 'AAAA010101AAA',
                'contact_name' => 'Ana',
                'email' => 'ana@acme.com',
                'phone' => '5551111111',
                'address' => 'Calle 1',
            ])
            ->assertRedirect(route('admin.suppliers.index'));

        $this->assertDatabaseHas('suppliers', [
            'name' => 'Acme',
            'tax_id' => 'AAAA010101AAA',
            'contact_name' => 'Ana',
            'email' => 'ana@acme.com',
            'phone' => '5551111111',
            'address' => 'Calle 1',
            'deleted_at' => null,
        ]);
    }

    public function test_name_email_and_tax_id_are_validated(): void
    {
        $user = $this->userWithPermission('manage suppliers');

        $this->actingAs($user)
            ->post(route('admin.suppliers.store'), ['name' => ''])
            ->assertSessionHasErrors('name');

        $this->actingAs($user)
            ->post(route('admin.suppliers.store'), ['name' => 'Acme', 'email' => 'not-an-email'])
            ->assertSessionHasErrors('email');

        $this->actingAs($user)
            ->post(route('admin.suppliers.store'), ['name' => 'Acme', 'tax_id' => str_repeat('X', 21)])
            ->assertSessionHasErrors('tax_id');
    }

    public function test_user_with_the_permission_can_update_a_supplier(): void
    {
        $user = $this->userWithPermission('manage suppliers');
        $supplier = Supplier::factory()->create(['name' => 'Acme', 'contact_name' => 'Ana']);

        $this->actingAs($user)
            ->put(route('admin.suppliers.update', $supplier), ['name' => 'Acme SA', 'contact_name' => 'Beto'])
            ->assertRedirect(route('admin.suppliers.index'));

        $this->assertDatabaseHas('suppliers', [
            'id' => $supplier->id,
            'name' => 'Acme SA',
            'contact_name' => 'Beto',
        ]);
    }

    public function test_user_with_the_permission_can_soft_delete_a_supplier(): void
    {
        $user = $this->userWithPermission('manage suppliers');
        $supplier = Supplier::factory()->create();

        $this->actingAs($user)
            ->delete(route('admin.suppliers.destroy', $supplier))
            ->assertRedirect(route('admin.suppliers.index'));

        $this->assertSoftDeleted($supplier);
    }
}
