<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /** Fixed permissions grouped by module. */
    public const MODULES = [
        'sales' => ['sell', 'cancel sales', 'return sales', 'reprint receipts', 'apply discounts'],
        'register' => ['open register', 'close register', 'manage cash'],
        'inventory' => ['view inventory', 'record stock entries', 'adjust inventory', 'transfer stock'],
        'catalog' => ['manage products', 'edit prices', 'manage customers', 'manage credit', 'manage suppliers'],
        'reports' => ['view reports', 'export reports'],
        'users' => ['manage users', 'manage roles'],
        'settings' => ['manage stores', 'manage registers', 'pair devices', 'manage settings'],
    ];

    /** Base roles and their permissions (admin can do everything via Gate::before). */
    public const ROLES = [
        User::ADMIN_ROLE => [],
        'cashier' => ['sell', 'reprint receipts', 'open register', 'close register', 'manage cash', 'manage customers', 'view inventory'],
        'warehouse' => ['manage products', 'view inventory', 'record stock entries', 'adjust inventory', 'transfer stock'],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::MODULES as $permissions) {
            foreach ($permissions as $name) {
                Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            }
        }

        foreach (self::ROLES as $name => $permissions) {
            Role::firstOrCreate(['name' => $name, 'guard_name' => 'web'])->syncPermissions($permissions);
        }
    }
}
