<?php

namespace Database\Seeders;

use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('admin.email');
        $password = config('admin.password');

        if (! $email || ! $password) {
            throw new RuntimeException('Set ADMIN_EMAIL and ADMIN_PASSWORD in .env to create the admin user.');
        }

        if (app()->isProduction() && $password === 'password') {
            throw new RuntimeException('ADMIN_PASSWORD cannot be "password" in production.');
        }

        $admin = User::withTrashed()->firstOrCreate(['email' => $email], [
            'name' => config('admin.name'),
            'password' => $password,
            'locale' => 'es',
            'email_verified_at' => now(),
        ]);

        if ($admin->trashed()) {
            $admin->restore();
        }

        $store = Store::where('code', 'T01')->first()
            ?? throw new RuntimeException('Run StoreSeeder before AdminSeeder (store T01 is missing).');

        $admin->assignRole(User::ADMIN_ROLE);

        // Keeps stores assigned later; only marks a change if one was actually attached.
        if ($admin->stores()->syncWithoutDetaching([$store->id])['attached']) {
            $admin->markChanged();
        }
    }
}
