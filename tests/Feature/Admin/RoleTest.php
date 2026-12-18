<?php

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RoleTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole($role);
    }

    private function manager(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        // A non-admin holding every permission, so only the escalation rules limit it.
        return User::factory()->create()->givePermissionTo(Permission::all());
    }

    private function limitedManager(string ...$permissions): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->givePermissionTo(['manage roles', ...$permissions]);
    }

    private function customRole(string $name = 'Supervisor', array $permissions = []): Role
    {
        return Role::create(['name' => $name, 'guard_name' => 'web'])->syncPermissions($permissions);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('admin.roles.index'))->assertRedirect(route('login'));
    }

    public function test_cashier_cannot_manage_roles(): void
    {
        $cashier = $this->userWithRole('cashier');
        $role = $this->customRole();

        $this->actingAs($cashier)->get(route('admin.roles.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('admin.roles.create'))->assertForbidden();
        $this->actingAs($cashier)->get(route('admin.roles.edit', $role))->assertForbidden();
        $this->actingAs($cashier)->post(route('admin.roles.store'), ['name' => ''])->assertForbidden()->assertSessionHasNoErrors();
        $this->actingAs($cashier)->put(route('admin.roles.update', $role), ['name' => 'Changed'])->assertForbidden();
        $this->actingAs($cashier)->delete(route('admin.roles.destroy', $role))->assertForbidden();

        $this->assertDatabaseHas('roles', ['id' => $role->id, 'name' => 'Supervisor']);
    }

    public function test_manager_can_list_roles(): void
    {
        $manager = $this->manager();
        $this->customRole('support', ['sell', 'view reports']);
        User::factory()->create()->assignRole('admin');

        $this->actingAs($manager)
            ->get(route('admin.roles.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/roles/Index')
                ->has('roles.data', 4)
                ->where('roles.data.0.name', 'admin')
                ->where('roles.data.0.is_base', true)
                ->where('roles.data.0.users_count', 1)
                ->where('roles.data.0.permissions_count', 25)
                ->where('roles.data.0.can_edit', false)
                ->where('roles.data.0.can_delete', false)
                ->where('roles.data.1.label', __('roles.cashier'))
                ->where('roles.data.1.can_edit', true)
                ->where('roles.data.2.name', 'support')
                ->where('roles.data.2.label', 'support')
                ->where('roles.data.2.is_base', false)
                ->where('roles.data.2.permissions_count', 2)
                ->where('roles.data.2.can_delete', true)
            );
    }

    public function test_manager_can_create_a_custom_role_with_permissions(): void
    {
        $manager = $this->manager();

        $this->actingAs($manager)
            ->post(route('admin.roles.store'), ['name' => 'Supervisor', 'permissions' => ['sell', 'view reports']])
            ->assertRedirect(route('admin.roles.index'));

        $role = Role::where('name', 'Supervisor')->firstOrFail();
        $this->assertEqualsCanonicalizing(['sell', 'view reports'], $role->permissions->pluck('name')->all());

        $user = User::factory()->create()->assignRole($role);
        $this->assertTrue($user->can('sell'));
        $this->assertTrue($user->can('view reports'));
        $this->assertFalse($user->can('manage users'));
    }

    public function test_manager_can_update_a_custom_role(): void
    {
        $manager = $this->manager();
        $role = $this->customRole('Supervisor', ['sell']);

        $this->actingAs($manager)
            ->put(route('admin.roles.update', $role), ['name' => 'Lead', 'permissions' => ['view reports']])
            ->assertRedirect(route('admin.roles.index'));

        $role->refresh();
        $this->assertSame('Lead', $role->name);
        $this->assertSame(['view reports'], $role->permissions->pluck('name')->all());
    }

    public function test_empty_selection_clears_permissions(): void
    {
        $manager = $this->manager();
        $role = $this->customRole('Supervisor', ['sell', 'view reports']);

        $this->actingAs($manager)
            ->put(route('admin.roles.update', $role), ['name' => 'Supervisor', 'permissions' => ''])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.roles.index'));

        $this->assertCount(0, $role->fresh()->permissions);
    }

    public function test_base_role_permissions_can_be_edited_but_not_its_name(): void
    {
        $manager = $this->manager();
        $cashier = Role::where('name', 'cashier')->firstOrFail();

        $this->actingAs($manager)
            ->put(route('admin.roles.update', $cashier), ['name' => 'Seller', 'permissions' => ['sell']])
            ->assertSessionHasErrors('name');

        $this->assertSame('cashier', $cashier->fresh()->name);

        $this->actingAs($manager)
            ->put(route('admin.roles.update', $cashier), ['name' => 'cashier', 'permissions' => ['sell', 'view reports']])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.roles.index'));

        $this->assertEqualsCanonicalizing(['sell', 'view reports'], $cashier->fresh()->permissions->pluck('name')->all());
    }

    public function test_manager_can_delete_a_role_without_users(): void
    {
        $manager = $this->manager();
        $role = $this->customRole();

        $this->actingAs($manager)
            ->delete(route('admin.roles.destroy', $role))
            ->assertRedirect(route('admin.roles.index'));

        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
    }

    public function test_role_with_users_cannot_be_deleted(): void
    {
        $manager = $this->manager();
        $role = $this->customRole();
        User::factory()->create()->assignRole($role);

        $this->actingAs($manager)
            ->from(route('admin.roles.index'))
            ->delete(route('admin.roles.destroy', $role))
            ->assertRedirect(route('admin.roles.index'));

        $this->assertDatabaseHas('roles', ['id' => $role->id]);
    }

    public function test_base_roles_cannot_be_deleted(): void
    {
        $admin = $this->userWithRole('admin');
        $manager = $this->manager();
        $cashier = Role::where('name', 'cashier')->firstOrFail();

        foreach ([$admin, $manager] as $actor) {
            $this->actingAs($actor)
                ->delete(route('admin.roles.destroy', $cashier))
                ->assertForbidden();

            $this->actingAs($actor)
                ->get(route('admin.roles.index'))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('roles.data', fn ($roles) => collect($roles)->firstWhere('name', 'cashier')['can_delete'] === false));
        }

        $this->assertDatabaseHas('roles', ['id' => $cashier->id, 'name' => 'cashier']);
    }

    public function test_nobody_can_touch_the_admin_role(): void
    {
        $admin = $this->userWithRole('admin');
        $adminRole = Role::where('name', 'admin')->firstOrFail();

        foreach ([$admin, $this->manager()] as $actor) {
            $this->actingAs($actor)->get(route('admin.roles.edit', $adminRole))->assertForbidden();
            $this->actingAs($actor)
                ->put(route('admin.roles.update', $adminRole), ['name' => 'admin', 'permissions' => ['sell']])
                ->assertForbidden();
            $this->actingAs($actor)->delete(route('admin.roles.destroy', $adminRole))->assertForbidden();
        }

        $this->assertDatabaseHas('roles', ['id' => $adminRole->id, 'name' => 'admin']);
        $this->assertCount(0, $adminRole->fresh()->permissions);
    }

    public function test_role_name_must_be_unique(): void
    {
        $manager = $this->manager();
        $this->customRole('Supervisor');

        $this->actingAs($manager)
            ->post(route('admin.roles.store'), ['name' => 'Supervisor'])
            ->assertSessionHasErrors('name');

        $this->actingAs($manager)
            ->post(route('admin.roles.store'), ['name' => 'cashier'])
            ->assertSessionHasErrors('name');
    }

    public function test_unknown_permission_is_rejected(): void
    {
        $manager = $this->manager();

        $this->actingAs($manager)
            ->post(route('admin.roles.store'), ['name' => 'Supervisor', 'permissions' => ['fly to the moon']])
            ->assertSessionHasErrors('permissions.0');

        $this->assertDatabaseMissing('roles', ['name' => 'Supervisor']);
    }

    public function test_non_admin_cannot_grant_permissions_they_lack(): void
    {
        $actor = $this->limitedManager('sell');

        $this->actingAs($actor)
            ->post(route('admin.roles.store'), ['name' => 'Escalated', 'permissions' => ['sell', 'view reports']])
            ->assertSessionHasErrors('permissions');

        $this->assertDatabaseMissing('roles', ['name' => 'Escalated']);

        $this->actingAs($actor)
            ->post(route('admin.roles.store'), ['name' => 'Equal', 'permissions' => ['sell', 'manage roles']])
            ->assertRedirect(route('admin.roles.index'));

        $this->assertEqualsCanonicalizing(['sell', 'manage roles'], Role::where('name', 'Equal')->firstOrFail()->permissions->pluck('name')->all());
    }

    public function test_non_admin_cannot_raise_an_existing_role_beyond_their_own_permissions(): void
    {
        $actor = $this->limitedManager('sell');
        $role = $this->customRole('Lower', ['sell']);

        $this->actingAs($actor)
            ->put(route('admin.roles.update', $role), ['name' => 'Lower', 'permissions' => ['sell', 'manage users']])
            ->assertSessionHasErrors('permissions');

        $this->actingAs($actor)
            ->put(route('admin.roles.update', $role), ['name' => 'Lower', 'permissions' => []])
            ->assertRedirect(route('admin.roles.index'));
    }

    public function test_non_admin_cannot_edit_or_delete_their_own_role(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $own = $this->customRole('Own', ['manage roles', 'sell']);
        $actor = User::factory()->create()->assignRole($own);

        $this->actingAs($actor)->get(route('admin.roles.edit', $own))->assertForbidden();
        $this->actingAs($actor)->put(route('admin.roles.update', $own), ['name' => 'Own', 'permissions' => ['manage roles', 'sell']])->assertForbidden();
        $this->actingAs($actor)->delete(route('admin.roles.destroy', $own))->assertForbidden();
    }

    public function test_non_admin_cannot_edit_or_delete_a_role_above_them(): void
    {
        $actor = $this->limitedManager('sell');
        $above = $this->customRole('Above', ['sell', 'manage users']);

        $this->actingAs($actor)->get(route('admin.roles.edit', $above))->assertForbidden();
        $this->actingAs($actor)->put(route('admin.roles.update', $above), ['name' => 'Above', 'permissions' => []])->assertForbidden();
        $this->actingAs($actor)->delete(route('admin.roles.destroy', $above))->assertForbidden();

        $this->actingAs($actor)
            ->get(route('admin.roles.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('roles.data', fn ($roles) => collect($roles)->firstWhere('name', 'Above')['can_edit'] === false
                    && collect($roles)->firstWhere('name', 'Above')['can_delete'] === false));
    }

    public function test_admin_can_grant_any_permission(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->post(route('admin.roles.store'), ['name' => 'Everything', 'permissions' => ['sell', 'manage users', 'view reports']])
            ->assertRedirect(route('admin.roles.index'));

        $this->assertCount(3, Role::where('name', 'Everything')->firstOrFail()->permissions);
    }

    public function test_role_names_colliding_case_insensitively_are_rejected(): void
    {
        $manager = $this->manager();
        $custom = $this->customRole('support');

        foreach (['Admin', 'CASHIER'] as $name) {
            $this->actingAs($manager)
                ->post(route('admin.roles.store'), ['name' => $name])
                ->assertSessionHasErrors('name');
        }

        $this->actingAs($manager)
            ->put(route('admin.roles.update', $custom), ['name' => 'CASHIER'])
            ->assertSessionHasErrors('name');

        $this->assertSame('support', $custom->fresh()->name);
    }

    public function test_malformed_permissions_payload_is_a_validation_error(): void
    {
        $manager = $this->limitedManager('sell');

        $this->actingAs($manager)
            ->post(route('admin.roles.store'), ['name' => 'Broken', 'permissions' => [['x']]])
            ->assertRedirect()
            ->assertSessionHasErrors();

        $this->assertDatabaseMissing('roles', ['name' => 'Broken']);
    }
}
