<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\StoreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RolesAndPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole($role);
    }

    public function test_admin_can_do_everything(): void
    {
        $admin = $this->userWithRole('admin');

        foreach (Permission::pluck('name') as $permission) {
            $this->assertTrue($admin->can($permission), $permission);
        }
    }

    public function test_cashier_sells_but_cannot_edit_prices(): void
    {
        $cashier = $this->userWithRole('cashier');

        $this->assertTrue($cashier->can('sell'));
        $this->assertTrue($cashier->can('manage cash'));
        $this->assertFalse($cashier->can('return sales'));
        $this->assertFalse($cashier->can('edit prices'));
    }

    public function test_warehouse_cannot_sell(): void
    {
        $this->assertFalse($this->userWithRole('warehouse')->can('sell'));
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertSame(24, Permission::count());
    }

    public function test_admin_seeder_restores_a_deleted_admin(): void
    {
        config(['app.env' => 'testing']);
        config(['admin.email' => 'admin@nodopos.test', 'admin.password' => 'secret']);
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(StoreSeeder::class);
        $this->seed(AdminSeeder::class);
        User::where('email', 'admin@nodopos.test')->first()->delete();

        $this->seed(StoreSeeder::class);
        $this->seed(AdminSeeder::class);

        $admin = User::where('email', 'admin@nodopos.test')->first();
        $this->assertNotNull($admin);
        $this->assertTrue($admin->hasRole('admin'));
    }
}
