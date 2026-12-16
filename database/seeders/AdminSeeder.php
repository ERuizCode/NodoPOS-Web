<?php

namespace Database\Seeders;

use App\Models\Tienda;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('ADMIN_EMAIL');
        $password = env('ADMIN_PASSWORD');

        if (! $email || ! $password) {
            throw new RuntimeException('Define ADMIN_EMAIL y ADMIN_PASSWORD en .env para crear el usuario admin.');
        }

        if (app()->isProduction() && $password === 'password') {
            throw new RuntimeException('ADMIN_PASSWORD no puede ser "password" en producción.');
        }

        $admin = User::withTrashed()->firstOrCreate(['email' => $email], [
            'name' => env('ADMIN_NAME', 'Administrador'),
            'password' => $password,
            'idioma' => 'es',
            'email_verified_at' => now(),
        ]);

        if ($admin->trashed()) {
            $admin->restore();
        }

        $tienda = Tienda::where('codigo', 'T01')->first()
            ?? throw new RuntimeException('Corre TiendaSeeder antes de AdminSeeder (falta la tienda T01).');

        $admin->assignRole('admin');

        // Sin quitar tiendas asignadas después; solo marca cambio si de verdad se agregó.
        if ($admin->tiendas()->syncWithoutDetaching([$tienda->id])['attached']) {
            $admin->marcarCambio();
        }
    }
}
