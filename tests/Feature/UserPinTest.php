<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserPinTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole('admin');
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

    public function test_guest_is_redirected_when_setting_a_pin(): void
    {
        $this->put(route('pin.update'), ['pin' => '1234'])->assertRedirect(route('login'));
    }

    public function test_user_can_set_own_pin_and_it_is_stored_hashed(): void
    {
        $user = User::factory()->create();
        $before = $user->change_number;

        $this->actingAs($user)
            ->put(route('pin.update'), ['current_password' => 'password', 'pin' => '4821', 'pin_confirmation' => '4821'])
            ->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertNotSame('4821', $user->pin_hash);
        $this->assertTrue(Hash::check('4821', $user->pin_hash));
        $this->assertGreaterThan($before, $user->change_number);
    }

    public function test_own_pin_requires_the_current_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('pin.update'), ['current_password' => 'wrong', 'pin' => '4821', 'pin_confirmation' => '4821'])
            ->assertSessionHasErrors('current_password');

        $this->assertNull($user->refresh()->pin_hash);
    }

    public function test_own_pin_rejects_invalid_values(): void
    {
        $user = User::factory()->create();

        foreach (['123', '1234567', 'abcd', '12a4'] as $pin) {
            $this->actingAs($user)
                ->put(route('pin.update'), ['current_password' => 'password', 'pin' => $pin, 'pin_confirmation' => $pin])
                ->assertSessionHasErrors('pin');
        }

        $this->actingAs($user)
            ->put(route('pin.update'), ['current_password' => 'password', 'pin' => '1234', 'pin_confirmation' => '4321'])
            ->assertSessionHasErrors('pin');

        $this->assertNull($user->refresh()->pin_hash);
    }

    public function test_pin_hash_is_never_serialized(): void
    {
        $admin = $this->admin();
        $admin->forceFill(['pin_hash' => Hash::make('1234')])->save();
        $admin->refresh();

        $this->assertArrayNotHasKey('pin_hash', $admin->toArray());
        $this->assertStringNotContainsString('pin_hash', $admin->toJson());

        $this->actingAs($admin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('hasPin', true)
                ->missing('auth.user.pin_hash'));

        $this->actingAs($admin)
            ->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page->missing('auth.user.pin_hash'));

        $this->actingAs($admin)->get(route('admin.users.index'))
            ->assertOk()
            ->assertDontSee('pin_hash');

        $this->actingAs($admin)->get(route('admin.users.edit', $admin))
            ->assertInertia(fn (Assert $page) => $page
                ->where('user.has_pin', true)
                ->missing('user.pin_hash'))
            ->assertDontSee('pin_hash');
    }

    public function test_admin_sets_a_pin_on_create_then_resets_and_clears_it(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.users.store'), $this->payload(['pin' => '1111']))
            ->assertSessionHasNoErrors();

        $user = User::where('email', 'new@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('1111', $user->pin_hash));

        // Empty keeps the current PIN.
        $this->actingAs($admin)
            ->put(route('admin.users.update', $user), $this->payload(['pin' => '']))
            ->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('1111', $user->refresh()->pin_hash));

        $this->actingAs($admin)
            ->put(route('admin.users.update', $user), $this->payload(['pin' => '222222']))
            ->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('222222', $user->refresh()->pin_hash));

        $this->actingAs($admin)
            ->put(route('admin.users.update', $user), $this->payload(['clear_pin' => '1']))
            ->assertSessionHasNoErrors();
        $this->assertNull($user->refresh()->pin_hash);
    }

    public function test_admin_pin_must_be_four_to_six_digits(): void
    {
        $admin = $this->admin();

        foreach (['12', '1234567', 'abcd'] as $pin) {
            $this->actingAs($admin)
                ->post(route('admin.users.store'), $this->payload(['pin' => $pin]))
                ->assertSessionHasErrors('pin');
        }
    }

    public function test_limited_manager_cannot_set_the_pin_of_an_admin(): void
    {
        $admin = $this->admin();
        $actor = User::factory()->create()->givePermissionTo(Permission::where('name', 'manage users')->get());

        $this->actingAs($actor)
            ->put(route('admin.users.update', $admin), $this->payload(['email' => $admin->email, 'pin' => '9999']))
            ->assertForbidden();

        $this->assertNull($admin->refresh()->pin_hash);
    }
}
