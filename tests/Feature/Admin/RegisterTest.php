<?php

namespace Tests\Feature\Admin;

use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RegisterTest extends TestCase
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

    private function saleFor(Register $register): Sale
    {
        $user = User::factory()->create();
        $opening = RegisterOpening::create([
            'store_id' => $register->store_id,
            'register_id' => $register->id,
            'user_id' => $user->id,
            'opening_float_cents' => 10000,
            'opened_at' => now(),
            'status' => 'open',
        ]);

        return Sale::create([
            'store_id' => $register->store_id,
            'register_id' => $register->id,
            'user_id' => $user->id,
            'register_opening_id' => $opening->id,
            'receipt_number' => "{$register->store->code}-{$register->code}-000001",
            'sequence' => 1,
            'sold_at' => now(),
            'subtotal_cents' => 100,
            'total_cents' => 100,
            'status' => 'completed',
        ]);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('admin.registers.index'))->assertRedirect(route('login'));
    }

    public function test_cashier_cannot_manage_registers(): void
    {
        $cashier = $this->userWithRole('cashier');
        $register = Register::factory()->create();

        $this->actingAs($cashier)->get(route('admin.registers.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('admin.registers.create'))->assertForbidden();
        $this->actingAs($cashier)->get(route('admin.registers.edit', $register))->assertForbidden();
        $this->actingAs($cashier)->post(route('admin.registers.store'), ['name' => 'New'])->assertForbidden();
        $this->actingAs($cashier)->put(route('admin.registers.update', $register), ['name' => 'Changed'])->assertForbidden();
        $this->actingAs($cashier)->delete(route('admin.registers.destroy', $register))->assertForbidden();
    }

    public function test_cashier_is_forbidden_before_validation(): void
    {
        $cashier = $this->userWithRole('cashier');

        $this->actingAs($cashier)
            ->post(route('admin.registers.store'), ['name' => ''])
            ->assertForbidden()
            ->assertSessionHasNoErrors();
    }

    public function test_admin_can_list_registers(): void
    {
        $admin = $this->userWithRole('admin');
        $central = Store::factory()->create(['code' => 'T01', 'name' => 'Central']);
        $north = Store::factory()->create(['code' => 'T02', 'name' => 'Norte']);
        Register::factory()->for($north)->create(['code' => 'C02', 'name' => 'Caja 2']);
        Register::factory()->for($central)->create(['code' => 'C01', 'name' => 'Caja 1']);

        $this->actingAs($admin)
            ->get(route('admin.registers.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/registers/Index')
                ->has('registers.data', 2)
                ->where('registers.data.0.store', 'T01 - Central')
                ->where('registers.data.0.code', 'C01')
                ->where('registers.data.0.name', 'Caja 1')
                ->where('registers.data.1.store', 'T02 - Norte')
                ->where('registers.data.1.code', 'C02')
                ->where('filters.search', '')
            );
    }

    public function test_search_filters_registers_by_code_or_name(): void
    {
        $user = $this->userWithPermission('manage registers');
        $store = Store::factory()->create(['code' => 'T01', 'name' => 'Central']);
        Register::factory()->for($store)->create(['code' => 'C01', 'name' => 'Caja 1']);
        Register::factory()->for($store)->create(['code' => 'C02', 'name' => 'Caja 2']);

        $this->actingAs($user)
            ->get(route('admin.registers.index', ['search' => 'C02']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('registers.data', 1)
                ->where('registers.data.0.code', 'C02')
                ->where('filters.search', 'C02')
            );

        $this->actingAs($user)
            ->get(route('admin.registers.index', ['search' => 'Caja 1']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('registers.data', 1)
                ->where('registers.data.0.name', 'Caja 1')
            );
    }

    public function test_user_with_the_permission_can_create_a_register(): void
    {
        $user = $this->userWithPermission('manage registers');
        $store = Store::factory()->create();

        $this->actingAs($user)
            ->post(route('admin.registers.store'), [
                'store_id' => $store->id,
                'code' => 'c02',
                'name' => 'Caja 2',
                'active' => '1',
            ])
            ->assertRedirect(route('admin.registers.index'));

        $this->assertDatabaseHas('registers', [
            'store_id' => $store->id,
            'code' => 'C02',
            'name' => 'Caja 2',
            'active' => 1,
            'deleted_at' => null,
        ]);
    }

    public function test_register_is_validated(): void
    {
        $user = $this->userWithPermission('manage registers');
        $store = Store::factory()->create();

        $valid = [
            'store_id' => $store->id,
            'code' => 'C01',
            'name' => 'Caja 1',
            'active' => '1',
        ];

        $this->actingAs($user)
            ->post(route('admin.registers.store'), [...$valid, 'name' => ''])
            ->assertSessionHasErrors('name');
    }

    public function test_register_code_is_unique_per_store(): void
    {
        $user = $this->userWithPermission('manage registers');
        $central = Store::factory()->create();
        $north = Store::factory()->create();
        Register::factory()->for($central)->create(['code' => 'C01']);

        $payload = ['code' => 'c01', 'name' => 'Caja 1', 'active' => '1'];

        $this->actingAs($user)
            ->post(route('admin.registers.store'), [...$payload, 'store_id' => $central->id])
            ->assertSessionHasErrors('code');

        $this->actingAs($user)
            ->post(route('admin.registers.store'), [...$payload, 'store_id' => $north->id])
            ->assertRedirect(route('admin.registers.index'));

        $this->assertDatabaseHas('registers', ['store_id' => $north->id, 'code' => 'C01']);
    }

    public function test_duplicate_code_of_a_soft_deleted_register_in_the_same_store_is_rejected(): void
    {
        $user = $this->userWithPermission('manage registers');
        $store = Store::factory()->create();
        Register::factory()->for($store)->create(['code' => 'C05'])->delete();

        $this->actingAs($user)
            ->post(route('admin.registers.store'), [
                'store_id' => $store->id,
                'code' => 'C05',
                'name' => 'Reused',
                'active' => '1',
            ])
            ->assertSessionHasErrors('code');

        $this->assertDatabaseCount('registers', 1);
    }

    public function test_register_store_must_be_a_non_trashed_store(): void
    {
        $user = $this->userWithPermission('manage registers');
        $trashed = Store::factory()->create();
        $trashed->delete();

        $payload = ['code' => 'C01', 'name' => 'Caja 1', 'active' => '1'];

        $this->actingAs($user)
            ->post(route('admin.registers.store'), [...$payload, 'store_id' => Str::uuid7()->toString()])
            ->assertSessionHasErrors('store_id');

        $this->actingAs($user)
            ->post(route('admin.registers.store'), [...$payload, 'store_id' => $trashed->id])
            ->assertSessionHasErrors('store_id');
    }

    public function test_user_with_the_permission_can_update_a_register(): void
    {
        $user = $this->userWithPermission('manage registers');
        $store = Store::factory()->create();
        $register = Register::factory()->for($store)->create(['code' => 'C01', 'name' => 'Caja 1']);

        $this->actingAs($user)
            ->put(route('admin.registers.update', $register), [
                'store_id' => $store->id,
                'code' => 'C01',
                'name' => 'Caja Principal',
                'active' => '0',
            ])
            ->assertRedirect(route('admin.registers.index'));

        $this->assertDatabaseHas('registers', [
            'id' => $register->id,
            'name' => 'Caja Principal',
            'active' => 0,
        ]);
    }

    public function test_user_with_the_permission_can_update_a_register_keeping_its_own_code(): void
    {
        $user = $this->userWithPermission('manage registers');
        $store = Store::factory()->create();
        $register = Register::factory()->for($store)->create(['code' => 'C01', 'name' => 'Caja 1']);

        $this->actingAs($user)
            ->put(route('admin.registers.update', $register), [
                'store_id' => $store->id,
                'code' => 'c01',
                'name' => 'Caja Principal',
                'active' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.registers.index'));

        $this->assertDatabaseHas('registers', [
            'id' => $register->id,
            'code' => 'C01',
            'name' => 'Caja Principal',
        ]);
    }

    public function test_register_code_cannot_change_once_it_has_sales(): void
    {
        $user = $this->userWithPermission('manage registers');
        $store = Store::factory()->create();
        $register = Register::factory()->for($store)->create(['code' => 'C01', 'name' => 'Caja 1']);
        $this->saleFor($register);

        $this->actingAs($user)
            ->put(route('admin.registers.update', $register), [
                'store_id' => $store->id,
                'code' => 'C02',
                'name' => 'Caja 1',
                'active' => '1',
            ])
            ->assertSessionHasErrors('code');

        $this->assertDatabaseHas('registers', ['id' => $register->id, 'code' => 'C01']);
    }

    public function test_register_code_can_be_kept_once_it_has_sales(): void
    {
        $user = $this->userWithPermission('manage registers');
        $store = Store::factory()->create();
        $register = Register::factory()->for($store)->create(['code' => 'C01', 'name' => 'Caja 1']);
        $this->saleFor($register);

        $this->actingAs($user)
            ->put(route('admin.registers.update', $register), [
                'store_id' => $store->id,
                'code' => 'c01',
                'name' => 'Caja Principal',
                'active' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.registers.index'));

        $this->assertDatabaseHas('registers', ['id' => $register->id, 'code' => 'C01', 'name' => 'Caja Principal']);
    }

    public function test_register_code_can_change_without_sales(): void
    {
        $user = $this->userWithPermission('manage registers');
        $store = Store::factory()->create();
        $register = Register::factory()->for($store)->create(['code' => 'C01', 'name' => 'Caja 1']);

        $this->actingAs($user)
            ->put(route('admin.registers.update', $register), [
                'store_id' => $store->id,
                'code' => 'C02',
                'name' => 'Caja 1',
                'active' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.registers.index'));

        $this->assertDatabaseHas('registers', ['id' => $register->id, 'code' => 'C02']);
    }

    public function test_create_page_lists_codes_taken_by_soft_deleted_registers(): void
    {
        $user = $this->userWithPermission('manage registers');
        $store = Store::factory()->create();
        Register::factory()->for($store)->create(['code' => 'C01']);
        Register::factory()->for($store)->create(['code' => 'C02'])->delete();

        $this->actingAs($user)
            ->get(route('admin.registers.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/registers/Form')
                ->where("takenCodes.{$store->id}", fn ($codes) => collect($codes)->sort()->values()->all() === ['C01', 'C02'])
            );
    }

    public function test_user_with_the_permission_can_soft_delete_a_register(): void
    {
        $user = $this->userWithPermission('manage registers');
        $register = Register::factory()->create();

        $this->actingAs($user)
            ->delete(route('admin.registers.destroy', $register))
            ->assertRedirect(route('admin.registers.index'));

        $this->assertSoftDeleted($register);
    }

    public function test_register_with_an_open_session_cannot_be_deleted(): void
    {
        $user = $this->userWithPermission('manage registers');
        $register = Register::factory()->create();
        RegisterOpening::create([
            'store_id' => $register->store_id,
            'register_id' => $register->id,
            'user_id' => $user->id,
            'opening_float_cents' => 0,
            'opened_at' => now(),
            'status' => 'open',
        ]);

        $this->actingAs($user)
            ->from(route('admin.registers.index'))
            ->delete(route('admin.registers.destroy', $register))
            ->assertRedirect(route('admin.registers.index'));

        $this->assertNotSoftDeleted($register);
    }
}
