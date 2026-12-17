<?php

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SharedPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole($role);
    }

    public function test_cashier_receives_exactly_their_permissions(): void
    {
        $cashier = $this->userWithRole('cashier');
        $expected = collect(RolesAndPermissionsSeeder::ROLES['cashier'])->sort()->values()->all();

        $this->actingAs($cashier)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where(
                'auth.can',
                fn ($can) => collect($can)->sort()->values()->all() === $expected,
            ));
    }

    public function test_admin_receives_all_permissions(): void
    {
        $admin = $this->userWithRole('admin');
        $expected = Permission::pluck('name')->sort()->values()->all();
        $this->assertCount(25, $expected);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where(
                'auth.can',
                fn ($can) => collect($can)->sort()->values()->all() === $expected,
            ));
    }

    public function test_users_cannot_delete_their_account(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->delete('/settings/profile', ['password' => 'password']);

        $this->assertContains($response->status(), [404, 405]);
        $this->assertNotNull($user->fresh());
    }
}
