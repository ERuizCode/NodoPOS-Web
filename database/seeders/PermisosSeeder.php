<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class PermisosSeeder extends Seeder
{
    /** Permisos fijos agrupados por módulo. */
    public const MODULOS = [
        'ventas' => ['vender', 'cancelar ventas', 'reimprimir tickets', 'aplicar descuentos'],
        'caja' => ['abrir caja', 'cerrar caja'],
        'inventario' => ['ver inventario', 'registrar entradas', 'ajustar inventario'],
        'catalogos' => ['gestionar productos', 'editar precios', 'gestionar clientes', 'gestionar proveedores'],
        'reportes' => ['ver reportes', 'exportar reportes'],
        'usuarios' => ['gestionar usuarios', 'gestionar roles'],
        'configuracion' => ['gestionar tiendas', 'gestionar terminales', 'vincular dispositivos', 'configuracion'],
    ];

    /** Roles base y sus permisos (admin lo puede todo vía Gate::before). */
    public const ROLES = [
        'admin' => [],
        'vendedor' => ['vender', 'reimprimir tickets', 'abrir caja', 'cerrar caja', 'gestionar clientes', 'ver inventario'],
        'almacen' => ['gestionar productos', 'ver inventario', 'registrar entradas', 'ajustar inventario'],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::MODULOS as $permisos) {
            foreach ($permisos as $nombre) {
                Permission::firstOrCreate(['name' => $nombre, 'guard_name' => 'web']);
            }
        }

        foreach (self::ROLES as $nombre => $permisos) {
            Role::firstOrCreate(['name' => $nombre, 'guard_name' => 'web'])->syncPermissions($permisos);
        }
    }
}
