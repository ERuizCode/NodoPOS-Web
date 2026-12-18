<?php

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole($role);
    }

    /**
     * A non-admin holding every permission, so only the escalation rules limit it.
     */
    private function userWithPermission(string $permission): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->givePermissionTo(Permission::all());
    }

    private function limitedManager(string ...$permissions): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->givePermissionTo(['manage users', ...$permissions]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'New User',
            'email' => 'new@example.com',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
            'locale' => 'es',
            'active' => '1',
            'stores' => [],
            'roles' => [],
            ...$overrides,
        ];
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('admin.users.index'))->assertRedirect(route('login'));
    }

    public function test_cashier_cannot_manage_users(): void
    {
        $cashier = $this->userWithRole('cashier');
        $target = User::factory()->create();

        $this->actingAs($cashier)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('admin.users.create'))->assertForbidden();
        $this->actingAs($cashier)->get(route('admin.users.edit', $target))->assertForbidden();
        $this->actingAs($cashier)->post(route('admin.users.store'), $this->payload())->assertForbidden();
        $this->actingAs($cashier)->put(route('admin.users.update', $target), $this->payload())->assertForbidden();
        $this->actingAs($cashier)->delete(route('admin.users.destroy', $target))->assertForbidden();
    }

    public function test_cashier_is_forbidden_before_validation(): void
    {
        $cashier = $this->userWithRole('cashier');

        $this->actingAs($cashier)
            ->post(route('admin.users.store'), ['name' => '', 'stores' => ['not-a-uuid']])
            ->assertForbidden()
            ->assertSessionHasNoErrors();
    }

    public function test_manager_can_list_users(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $manager = User::factory()->create(['name' => 'Ana']);
        $manager->givePermissionTo(Permission::all());
        $store = Store::factory()->create(['code' => 'T01', 'name' => 'Central']);
        $cashier = User::factory()->create(['name' => 'Beto', 'email' => 'beto@example.com', 'active' => true]);
        $cashier->assignRole('cashier');
        $cashier->stores()->attach($store->id);
        User::factory()->create(['name' => 'Carla', 'email' => 'carla@example.com'])->assignRole('admin');

        $this->actingAs($manager)
            ->get(route('admin.users.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/users/Index')
                ->has('users.data', 3)
                ->where('users.data.0.name', 'Ana')
                ->where('users.data.0.can_edit', true)
                ->where('users.data.0.can_delete', false)
                ->where('users.data.1.name', 'Beto')
                ->where('users.data.1.email', 'beto@example.com')
                ->where('users.data.1.roles.0', __('roles.cashier'))
                ->where('users.data.1.stores.0', 'T01')
                ->where('users.data.1.can_edit', true)
                ->where('users.data.1.can_delete', true)
                ->where('users.data.2.name', 'Carla')
                ->where('users.data.2.can_edit', false)
                ->where('users.data.2.can_delete', false)
                ->where('filters.search', '')
            );
    }

    public function test_search_filters_users_by_name_or_email(): void
    {
        $manager = $this->userWithPermission('manage users');
        User::factory()->create(['name' => 'Beto', 'email' => 'beto@example.com']);
        User::factory()->create(['name' => 'Carla', 'email' => 'carla@example.com']);

        $this->actingAs($manager)
            ->get(route('admin.users.index', ['search' => 'Carla']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('users.data', 1)
                ->where('users.data.0.name', 'Carla')
                ->where('filters.search', 'Carla')
            );

        $this->actingAs($manager)
            ->get(route('admin.users.index', ['search' => 'beto@']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('users.data', 1)
                ->where('users.data.0.email', 'beto@example.com')
            );
    }

    public function test_manager_can_create_a_cashier_with_stores(): void
    {
        $manager = $this->userWithPermission('manage users');
        $store = Store::factory()->create();

        $this->actingAs($manager)
            ->post(route('admin.users.store'), $this->payload([
                'email' => 'New@Example.com',
                'stores' => [$store->id],
                'roles' => ['cashier'],
            ]))
            ->assertRedirect(route('admin.users.index'));

        $user = User::query()->where('email', 'new@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('secret-password', $user->password));
        $this->assertTrue($user->active);
        $this->assertSame('es', $user->locale);
        $this->assertTrue($user->hasRole('cashier'));
        $this->assertDatabaseHas('store_user', ['user_id' => $user->id, 'store_id' => $store->id]);
    }

    public function test_updating_without_password_keeps_the_current_password(): void
    {
        $manager = $this->userWithPermission('manage users');
        $target = User::factory()->create(['email' => 'target@example.com']);
        $store = Store::factory()->create();
        $payload = $this->payload([
            'name' => 'Updated Name',
            'email' => 'target@example.com',
            'locale' => '',
            'stores' => [$store->id],
            'roles' => ['cashier'],
        ]);
        unset($payload['password'], $payload['password_confirmation']);

        $this->actingAs($manager)
            ->put(route('admin.users.update', $target), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.users.index'));

        $target->refresh();
        $this->assertSame('Updated Name', $target->name);
        $this->assertNull($target->locale);
        $this->assertTrue(Hash::check('password', $target->password));
        $this->assertTrue($target->hasRole('cashier'));
        $this->assertDatabaseHas('store_user', ['user_id' => $target->id, 'store_id' => $store->id]);
    }

    public function test_manager_cannot_edit_or_delete_an_admin(): void
    {
        $manager = $this->userWithPermission('manage users');
        $admin = User::factory()->create()->assignRole('admin');

        $this->actingAs($manager)->get(route('admin.users.edit', $admin))->assertForbidden();
        $this->actingAs($manager)
            ->put(route('admin.users.update', $admin), $this->payload(['email' => $admin->email]))
            ->assertForbidden();
        $this->actingAs($manager)->delete(route('admin.users.destroy', $admin))->assertForbidden();
        $this->assertNotSoftDeleted($admin);
    }

    public function test_manager_cannot_grant_admin_role(): void
    {
        $manager = $this->userWithPermission('manage users');
        $target = User::factory()->create();

        $this->actingAs($manager)
            ->post(route('admin.users.store'), $this->payload(['roles' => ['admin']]))
            ->assertSessionHasErrors(['roles' => __('users.only_admin_grants_admin')]);

        $this->actingAs($manager)
            ->put(route('admin.users.update', $target), $this->payload([
                'email' => $target->email,
                'roles' => ['admin'],
            ]))
            ->assertSessionHasErrors(['roles' => __('users.only_admin_grants_admin')]);

        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
        $this->assertFalse($target->fresh()->hasRole('admin'));
    }

    public function test_admin_can_grant_admin_role(): void
    {
        $admin = $this->userWithRole('admin');
        $target = User::factory()->create();

        $payload = $this->payload(['email' => $target->email, 'roles' => ['admin']]);
        unset($payload['password'], $payload['password_confirmation']);

        $this->actingAs($admin)
            ->put(route('admin.users.update', $target), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.users.index'));

        $this->assertTrue($target->fresh()->hasRole('admin'));
    }

    public function test_nobody_can_deactivate_themselves(): void
    {
        $manager = $this->userWithPermission('manage users');

        $this->actingAs($manager)
            ->put(route('admin.users.update', $manager), $this->payload([
                'name' => $manager->name,
                'email' => $manager->email,
                'active' => '0',
            ]))
            ->assertSessionHasErrors(['active' => __('users.cannot_deactivate_self')]);

        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->put(route('admin.users.update', $admin), $this->payload([
                'name' => $admin->name,
                'email' => $admin->email,
                'active' => '0',
                'roles' => ['admin'],
            ]))
            ->assertSessionHasErrors('active');

        $this->assertTrue($manager->fresh()->active);
        $this->assertTrue($admin->fresh()->active);
    }

    public function test_nobody_can_change_their_own_roles(): void
    {
        $manager = $this->userWithPermission('manage users');

        $this->actingAs($manager)
            ->put(route('admin.users.update', $manager), $this->payload([
                'name' => $manager->name,
                'email' => $manager->email,
                'roles' => ['cashier'],
            ]))
            ->assertSessionHasErrors(['roles' => __('users.cannot_change_own_roles')]);

        $this->assertFalse($manager->fresh()->hasRole('cashier'));
    }

    public function test_nobody_can_delete_themselves(): void
    {
        $manager = $this->userWithPermission('manage users');

        $this->actingAs($manager)
            ->delete(route('admin.users.destroy', $manager))
            ->assertForbidden();

        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $admin))
            ->assertForbidden();

        $this->assertNotSoftDeleted($manager);
        $this->assertNotSoftDeleted($admin);
    }

    public function test_last_active_admin_cannot_lose_admin_or_be_deactivated(): void
    {
        $admin = $this->userWithRole('admin');
        $payload = [
            'name' => $admin->name,
            'email' => $admin->email,
            'locale' => null,
            'active' => '1',
            'stores' => [],
            'roles' => ['admin'],
        ];

        $this->actingAs($admin)
            ->put(route('admin.users.update', $admin), [...$payload, 'roles' => []])
            ->assertSessionHasErrors('roles');
        $this->assertContains(__('users.last_admin'), session('errors')->get('roles'));

        $this->actingAs($admin)
            ->put(route('admin.users.update', $admin), [...$payload, 'active' => '0'])
            ->assertSessionHasErrors('active');
        $this->assertContains(__('users.last_admin'), session('errors')->get('active'));

        $this->assertTrue($admin->fresh()->hasRole('admin'));
        $this->assertTrue($admin->fresh()->active);

        $secondAdmin = User::factory()->create()->assignRole('admin');

        $this->actingAs($admin)
            ->put(route('admin.users.update', $secondAdmin), [
                'name' => $secondAdmin->name,
                'email' => $secondAdmin->email,
                'locale' => null,
                'active' => '0',
                'stores' => [],
                'roles' => ['cashier'],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.users.index'));

        $this->assertFalse($secondAdmin->fresh()->hasRole('admin'));
        $this->assertFalse($secondAdmin->fresh()->active);
    }

    public function test_duplicate_email_including_soft_deleted_users_is_rejected(): void
    {
        $manager = $this->userWithPermission('manage users');
        User::factory()->create(['email' => 'taken@example.com']);
        User::factory()->create(['email' => 'gone@example.com'])->delete();

        $this->actingAs($manager)
            ->post(route('admin.users.store'), $this->payload(['email' => 'Taken@Example.com']))
            ->assertSessionHasErrors('email');

        $this->actingAs($manager)
            ->post(route('admin.users.store'), $this->payload(['email' => 'GONE@example.com']))
            ->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
    }

    public function test_deactivating_a_user_deletes_their_session_rows(): void
    {
        $manager = $this->userWithPermission('manage users');
        $target = User::factory()->create(['active' => true]);

        DB::table('sessions')->insert([
            'id' => 'target-session',
            'user_id' => $target->id,
            'ip_address' => null,
            'user_agent' => null,
            'payload' => '',
            'last_activity' => now()->timestamp,
        ]);

        $payload = $this->payload([
            'name' => $target->name,
            'email' => $target->email,
            'active' => '0',
        ]);
        unset($payload['password'], $payload['password_confirmation']);

        $this->actingAs($manager)
            ->put(route('admin.users.update', $target), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.users.index'));

        $this->assertFalse($target->fresh()->active);
        $this->assertDatabaseMissing('sessions', ['user_id' => $target->id]);
    }

    public function test_roles_and_stores_can_be_cleared_with_empty_values(): void
    {
        $manager = $this->userWithPermission('manage users');
        $store = Store::factory()->create();
        $target = User::factory()->create();
        $target->assignRole('cashier');
        $target->stores()->attach($store->id);
        $payload = $this->payload([
            'name' => $target->name,
            'email' => $target->email,
            'stores' => '',
            'roles' => '',
        ]);
        unset($payload['password'], $payload['password_confirmation']);

        $this->actingAs($manager)
            ->put(route('admin.users.update', $target), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.users.index'));

        $this->assertFalse($target->fresh()->hasRole('cashier'));
        $this->assertDatabaseMissing('store_user', ['user_id' => $target->id]);
    }

    public function test_manager_can_soft_delete_a_user(): void
    {
        $manager = $this->userWithPermission('manage users');
        $target = User::factory()->create();

        $this->actingAs($manager)
            ->delete(route('admin.users.destroy', $target))
            ->assertRedirect(route('admin.users.index'));

        $this->assertSoftDeleted($target);
    }

    public function test_non_admin_cannot_assign_a_role_above_them(): void
    {
        $actor = $this->limitedManager('sell');

        // The cashier role has permissions the actor lacks (open register, etc.).
        $this->actingAs($actor)
            ->post(route('admin.users.store'), $this->payload(['roles' => ['cashier']]))
            ->assertSessionHasErrors('roles');

        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
    }

    public function test_non_admin_can_assign_a_role_within_their_permissions(): void
    {
        $actor = $this->limitedManager('sell');
        Role::create(['name' => 'Seller', 'guard_name' => 'web'])->givePermissionTo('sell');

        $this->actingAs($actor)
            ->post(route('admin.users.store'), $this->payload(['roles' => ['Seller']]))
            ->assertSessionHasNoErrors();

        $this->assertTrue(User::where('email', 'new@example.com')->firstOrFail()->hasRole('Seller'));
    }

    public function test_non_admin_cannot_edit_or_delete_a_user_above_them(): void
    {
        $actor = $this->limitedManager('sell');
        $target = User::factory()->create()->assignRole('cashier');

        $this->actingAs($actor)->get(route('admin.users.edit', $target))->assertForbidden();
        $this->actingAs($actor)
            ->put(route('admin.users.update', $target), $this->payload(['email' => $target->email]))
            ->assertForbidden();
        $this->actingAs($actor)->delete(route('admin.users.destroy', $target))->assertForbidden();

        $this->actingAs($actor)
            ->get(route('admin.users.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('users.data', fn ($users) => collect($users)->firstWhere('id', $target->id)['can_edit'] === false
                    && collect($users)->firstWhere('id', $target->id)['can_delete'] === false));
    }

    public function test_non_admin_can_manage_a_user_with_equal_or_fewer_permissions(): void
    {
        $actor = $this->limitedManager('sell');
        $target = User::factory()->create()->givePermissionTo('sell');

        $this->actingAs($actor)->get(route('admin.users.edit', $target))->assertOk();
        $this->actingAs($actor)->delete(route('admin.users.destroy', $target))->assertRedirect(route('admin.users.index'));
    }

    public function test_admin_can_assign_any_role(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->post(route('admin.users.store'), $this->payload(['roles' => ['cashier', 'warehouse']]))
            ->assertSessionHasNoErrors();
    }

    public function test_non_admin_cannot_obtain_admin_role_with_different_case(): void
    {
        $actor = $this->limitedManager('sell');

        $this->actingAs($actor)
            ->post(route('admin.users.store'), $this->payload(['roles' => ['ADMIN']]))
            ->assertSessionHasErrors();

        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
    }

    public function test_malformed_roles_payload_is_a_validation_error(): void
    {
        $actor = $this->limitedManager('sell');

        $this->actingAs($actor)
            ->post(route('admin.users.store'), $this->payload(['roles' => [['x']]]))
            ->assertRedirect()
            ->assertSessionHasErrors();
    }

    public function test_a_user_with_an_open_register_cannot_be_deactivated_or_deleted_until_it_is_closed(): void
    {
        $admin = $this->userWithRole(User::ADMIN_ROLE);
        $store = Store::create(['code' => 'T09', 'name' => 'Store', 'active' => true]);
        $register = Register::create(['store_id' => $store->id, 'code' => 'C09', 'name' => 'Caja 9', 'active' => true]);
        $cashier = User::factory()->create(['active' => true])->assignRole('cashier');
        $cashier->assignStores([$store->id]);
        $opening = RegisterOpening::create([
            'store_id' => $store->id, 'register_id' => $register->id, 'user_id' => $cashier->id,
            'opening_float_cents' => 10000, 'opened_at' => now(), 'status' => 'open',
        ]);

        $payload = $this->payload(['name' => $cashier->name, 'email' => $cashier->email, 'active' => '0', 'stores' => [$store->id], 'roles' => ['cashier']]);
        unset($payload['password'], $payload['password_confirmation']);

        $this->actingAs($admin)->get(route('admin.users.edit', $cashier))
            ->assertInertia(fn (Assert $page) => $page
                ->where('openRegister.id', $opening->id)
                ->where('openRegister.name', 'Caja 9')
                ->where('openRegister.can_close', true));

        $this->actingAs($admin)->put(route('admin.users.update', $cashier), $payload)
            ->assertSessionHasErrors(['active' => __('users.has_open_register', ['register' => 'Caja 9'])]);
        $this->assertTrue($cashier->fresh()->active);

        $this->actingAs($admin)->delete(route('admin.users.destroy', $cashier));
        $this->assertNotSoftDeleted($cashier);

        // The admin closes it with a real cash count, then deactivating works.
        $this->actingAs($admin)->get(route('register.close.form', $opening))->assertOk();
        $this->actingAs($admin)->post(route('register.close', $opening), ['counted_cash' => '100.00'])->assertSessionHasNoErrors();

        $this->actingAs($admin)->put(route('admin.users.update', $cashier), $payload)->assertSessionHasNoErrors();
        $this->assertFalse($cashier->fresh()->active);
    }
}
