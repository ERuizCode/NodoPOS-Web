<?php

namespace Tests\Feature\Admin;

use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StoreTest extends TestCase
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

    private function saleFor(Store $store): Sale
    {
        $user = User::factory()->create();
        $register = Register::factory()->for($store)->create();
        $opening = RegisterOpening::create([
            'store_id' => $store->id,
            'register_id' => $register->id,
            'user_id' => $user->id,
            'opening_float_cents' => 10000,
            'opened_at' => now(),
            'status' => 'open',
        ]);

        return Sale::create([
            'store_id' => $store->id,
            'register_id' => $register->id,
            'user_id' => $user->id,
            'register_opening_id' => $opening->id,
            'receipt_number' => "{$store->code}-{$register->code}-000001",
            'sequence' => 1,
            'sold_at' => now(),
            'subtotal_cents' => 100,
            'total_cents' => 100,
            'status' => 'completed',
        ]);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('admin.stores.index'))->assertRedirect(route('login'));
    }

    public function test_cashier_cannot_manage_stores(): void
    {
        $cashier = $this->userWithRole('cashier');
        $store = Store::factory()->create();

        $this->actingAs($cashier)->get(route('admin.stores.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('admin.stores.create'))->assertForbidden();
        $this->actingAs($cashier)->get(route('admin.stores.edit', $store))->assertForbidden();
        $this->actingAs($cashier)->post(route('admin.stores.store'), ['name' => 'New'])->assertForbidden();
        $this->actingAs($cashier)->put(route('admin.stores.update', $store), ['name' => 'Changed'])->assertForbidden();
        $this->actingAs($cashier)->delete(route('admin.stores.destroy', $store))->assertForbidden();
    }

    public function test_the_stores_entry_opens_the_first_tab_the_user_may_see(): void
    {
        $this->actingAs($this->userWithPermission('manage registers'))
            ->get(route('admin.stores.index'))->assertRedirect(route('admin.registers.index'));
        $this->actingAs($this->userWithPermission('pair devices'))
            ->get(route('admin.stores.index'))->assertRedirect(route('admin.devices.index'));
    }

    public function test_cashier_is_forbidden_before_validation(): void
    {
        $cashier = $this->userWithRole('cashier');

        $this->actingAs($cashier)
            ->post(route('admin.stores.store'), ['name' => ''])
            ->assertForbidden()
            ->assertSessionHasNoErrors();
    }

    public function test_admin_can_list_stores(): void
    {
        $admin = $this->userWithRole('admin');
        $central = Store::factory()->create(['code' => 'T01', 'name' => 'Central', 'phone' => '5551111111']);
        Register::factory()->for($central)->create();
        Store::factory()->create(['code' => 'T02', 'name' => 'Norte', 'phone' => null]);

        $this->actingAs($admin)
            ->get(route('admin.stores.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/stores/Index')
                ->has('stores.data', 2)
                ->where('stores.data.0.code', 'T01')
                ->where('stores.data.0.name', 'Central')
                ->where('stores.data.0.phone', '5551111111')
                ->where('stores.data.0.registers_count', fn ($count) => (int) $count === 1)
                ->where('stores.data.1.code', 'T02')
                ->where('stores.data.1.name', 'Norte')
                ->where('filters.search', '')
            );
    }

    public function test_search_filters_stores_by_code_or_name(): void
    {
        $user = $this->userWithPermission('manage stores');
        Store::factory()->create(['code' => 'T01', 'name' => 'Central']);
        Store::factory()->create(['code' => 'T02', 'name' => 'Norte']);

        $this->actingAs($user)
            ->get(route('admin.stores.index', ['search' => 'Norte']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('stores.data', 1)
                ->where('stores.data.0.name', 'Norte')
                ->where('filters.search', 'Norte')
            );

        $this->actingAs($user)
            ->get(route('admin.stores.index', ['search' => 'T01']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('stores.data', 1)
                ->where('stores.data.0.code', 'T01')
                ->where('filters.search', 'T01')
            );
    }

    public function test_user_with_the_permission_can_create_a_store(): void
    {
        $user = $this->userWithPermission('manage stores');

        $this->actingAs($user)
            ->post(route('admin.stores.store'), [
                'code' => 't02',
                'name' => 'Norte',
                'address' => 'Calle 1',
                'phone' => '5551111111',
                'tax_id' => 'AAAA010101AAA',
                'locale' => 'en',
                'active' => '1',
            ])
            ->assertRedirect(route('admin.stores.index'));

        $this->assertDatabaseHas('stores', [
            'code' => 'T02',
            'name' => 'Norte',
            'address' => 'Calle 1',
            'phone' => '5551111111',
            'tax_id' => 'AAAA010101AAA',
            'locale' => 'en',
            'active' => 1,
            'deleted_at' => null,
        ]);
    }

    public function test_store_is_validated(): void
    {
        $user = $this->userWithPermission('manage stores');
        Store::factory()->create(['code' => 'T01']);

        $valid = [
            'code' => 'T02',
            'name' => 'Norte',
            'locale' => 'es',
            'active' => '1',
        ];

        $this->actingAs($user)
            ->post(route('admin.stores.store'), [...$valid, 'name' => ''])
            ->assertSessionHasErrors('name');

        $this->actingAs($user)
            ->post(route('admin.stores.store'), [...$valid, 'locale' => 'xx'])
            ->assertSessionHasErrors('locale');

        $this->actingAs($user)
            ->post(route('admin.stores.store'), [...$valid, 'code' => 't01'])
            ->assertSessionHasErrors('code');
    }

    public function test_duplicate_code_of_a_soft_deleted_store_is_rejected(): void
    {
        $user = $this->userWithPermission('manage stores');
        Store::factory()->create(['code' => 'T99'])->delete();

        $this->actingAs($user)
            ->post(route('admin.stores.store'), [
                'code' => 'T99',
                'name' => 'Reused',
                'locale' => 'es',
                'active' => '1',
            ])
            ->assertSessionHasErrors('code');

        $this->assertDatabaseCount('stores', 1);
    }

    public function test_user_with_the_permission_can_update_a_store(): void
    {
        $user = $this->userWithPermission('manage stores');
        $store = Store::factory()->create(['code' => 'T01', 'name' => 'Central']);

        $this->actingAs($user)
            ->put(route('admin.stores.update', $store), [
                'code' => 'T01',
                'name' => 'Central SA',
                'locale' => 'en',
                'active' => '0',
            ])
            ->assertRedirect(route('admin.stores.index'));

        $this->assertDatabaseHas('stores', [
            'id' => $store->id,
            'name' => 'Central SA',
            'locale' => 'en',
            'active' => 0,
        ]);
    }

    public function test_user_with_the_permission_can_update_a_store_keeping_its_own_code(): void
    {
        $user = $this->userWithPermission('manage stores');
        $store = Store::factory()->create(['code' => 'T01', 'name' => 'Central']);

        $this->actingAs($user)
            ->put(route('admin.stores.update', $store), [
                'code' => 't01',
                'name' => 'Central SA',
                'locale' => 'es',
                'active' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.stores.index'));

        $this->assertDatabaseHas('stores', [
            'id' => $store->id,
            'code' => 'T01',
            'name' => 'Central SA',
        ]);
    }

    public function test_store_code_cannot_change_once_it_has_sales(): void
    {
        $user = $this->userWithPermission('manage stores');
        $store = Store::factory()->create(['code' => 'T01', 'name' => 'Central']);
        $this->saleFor($store);

        $this->actingAs($user)
            ->put(route('admin.stores.update', $store), [
                'code' => 'T02',
                'name' => 'Central',
                'locale' => 'es',
                'active' => '1',
            ])
            ->assertSessionHasErrors('code');

        $this->assertDatabaseHas('stores', ['id' => $store->id, 'code' => 'T01']);
    }

    public function test_store_code_can_be_kept_once_it_has_sales(): void
    {
        $user = $this->userWithPermission('manage stores');
        $store = Store::factory()->create(['code' => 'T01', 'name' => 'Central']);
        $this->saleFor($store);

        $this->actingAs($user)
            ->put(route('admin.stores.update', $store), [
                'code' => 't01',
                'name' => 'Central SA',
                'locale' => 'es',
                'active' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.stores.index'));

        $this->assertDatabaseHas('stores', ['id' => $store->id, 'code' => 'T01', 'name' => 'Central SA']);
    }

    public function test_store_code_can_change_without_sales(): void
    {
        $user = $this->userWithPermission('manage stores');
        $store = Store::factory()->create(['code' => 'T01', 'name' => 'Central']);

        $this->actingAs($user)
            ->put(route('admin.stores.update', $store), [
                'code' => 'T02',
                'name' => 'Central',
                'locale' => 'es',
                'active' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.stores.index'));

        $this->assertDatabaseHas('stores', ['id' => $store->id, 'code' => 'T02']);
    }

    public function test_create_page_lists_codes_taken_by_soft_deleted_stores(): void
    {
        $user = $this->userWithPermission('manage stores');
        Store::factory()->create(['code' => 'T01']);
        Store::factory()->create(['code' => 'T02'])->delete();

        $this->actingAs($user)
            ->get(route('admin.stores.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/stores/Form')
                ->where('takenCodes', fn ($codes) => collect($codes)->sort()->values()->all() === ['T01', 'T02'])
            );
    }

    public function test_user_with_the_permission_can_soft_delete_a_store(): void
    {
        $user = $this->userWithPermission('manage stores');
        $store = Store::factory()->create();

        $this->actingAs($user)
            ->delete(route('admin.stores.destroy', $store))
            ->assertRedirect(route('admin.stores.index'));

        $this->assertSoftDeleted($store);
    }

    public function test_store_with_registers_cannot_be_deleted(): void
    {
        $user = $this->userWithPermission('manage stores');
        $store = Store::factory()->create();
        Register::factory()->for($store)->create();

        $this->actingAs($user)
            ->from(route('admin.stores.index'))
            ->delete(route('admin.stores.destroy', $store))
            ->assertRedirect(route('admin.stores.index'));

        $this->assertNotSoftDeleted($store);
    }

    public function test_store_can_be_deleted_when_its_registers_are_soft_deleted(): void
    {
        $user = $this->userWithPermission('manage stores');
        $store = Store::factory()->create();
        Register::factory()->for($store)->create()->delete();

        $this->actingAs($user)
            ->delete(route('admin.stores.destroy', $store))
            ->assertRedirect(route('admin.stores.index'));

        $this->assertSoftDeleted($store);
    }
}
