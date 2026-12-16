<?php

namespace Database\Seeders;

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

        $admin->assignRole('admin');
    }
}
