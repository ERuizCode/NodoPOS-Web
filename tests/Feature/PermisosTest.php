<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\TiendaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermisosTest extends TestCase
{
    use RefreshDatabase;

    private function usuarioConRol(string $rol): User
    {
        $this->seed(PermisosSeeder::class);

        return User::factory()->create()->assignRole($rol);
    }

    public function test_admin_puede_todo(): void
    {
        $admin = $this->usuarioConRol('admin');

        foreach (Permission::pluck('name') as $permiso) {
            $this->assertTrue($admin->can($permiso), $permiso);
        }
    }

    public function test_vendedor_vende_pero_no_edita_precios(): void
    {
        $vendedor = $this->usuarioConRol('vendedor');

        $this->assertTrue($vendedor->can('vender'));
        $this->assertFalse($vendedor->can('editar precios'));
    }

    public function test_almacen_no_vende(): void
    {
        $this->assertFalse($this->usuarioConRol('almacen')->can('vender'));
    }

    public function test_seeder_es_idempotente(): void
    {
        $this->seed(PermisosSeeder::class);
        $this->seed(PermisosSeeder::class);

        $this->assertSame(21, Permission::count());
    }

    public function test_admin_seeder_restaura_un_admin_borrado(): void
    {
        config(['app.env' => 'testing']);
        putenv('ADMIN_EMAIL=admin@nodopos.test');
        putenv('ADMIN_PASSWORD=secreto');
        $this->seed(PermisosSeeder::class);
        $this->seed(TiendaSeeder::class);
        $this->seed(AdminSeeder::class);
        User::where('email', 'admin@nodopos.test')->first()->delete();

        $this->seed(TiendaSeeder::class);
        $this->seed(AdminSeeder::class);

        $admin = User::where('email', 'admin@nodopos.test')->first();
        $this->assertNotNull($admin);
        $this->assertTrue($admin->hasRole('admin'));
    }
}
