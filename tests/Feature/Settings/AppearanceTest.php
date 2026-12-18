<?php

namespace Tests\Feature\Settings;

use App\Models\Setting;
use App\Models\User;
use App\Services\AppearanceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AppearanceTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole($role);
    }

    public function test_user_inherits_the_business_default_and_overrides_only_what_they_set(): void
    {
        Setting::store(['appearance' => json_encode(['accent' => 'blue', 'radius' => 'round'])]);
        $user = User::factory()->create(['appearance' => ['radius' => 'sharp']]);

        $this->actingAs($user)->get(route('appearance.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('appearance.accent', 'blue')
                ->where('appearance.radius', 'sharp')
                ->where('appearance.density', 'normal'));
    }

    public function test_patch_validates_and_stores_lowercase_hex(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch(route('appearance.update'), ['accent' => '#12345'])->assertSessionHasErrors('accent');
        $this->actingAs($user)->patch(route('appearance.update'), ['radius' => 'huge'])->assertSessionHasErrors('radius');

        $this->actingAs($user)->patch(route('appearance.update'), ['accent' => '#AABBCC'])->assertSessionHasNoErrors();
        $this->assertSame(['accent' => '#aabbcc'], $user->fresh()->appearance);

        $this->actingAs($user)->patch(route('appearance.update'), ['tabs_accent' => 'blue-ish'])->assertSessionHasErrors('tabs_accent');
        $this->actingAs($user)->patch(route('appearance.update'), ['tabs_accent' => '#0F0F0F'])->assertSessionHasNoErrors();
        $this->assertSame('#0f0f0f', $user->fresh()->appearance['tabs_accent']);
    }

    public function test_changing_appearance_does_not_bump_the_change_number(): void
    {
        $user = User::factory()->create();
        $before = $user->fresh()->change_number;

        $this->actingAs($user)->patch(route('appearance.update'), ['theme' => 'dark']);

        $this->assertSame($before, $user->fresh()->change_number);
    }

    public function test_each_reset_only_restores_its_own_section(): void
    {
        Setting::store(['appearance' => json_encode(['accent' => 'green', 'font' => 'dyslexic'])]);
        $user = User::factory()->create(['appearance' => ['accent' => 'red', 'font' => 'legible']]);

        $this->actingAs($user)->delete(route('appearance.destroy'))->assertRedirect();

        $this->assertSame('neutral', $user->fresh()->appearance['accent']);
        $this->assertSame('legible', $user->fresh()->appearance['font']);

        $this->actingAs($user)->delete(route('accessibility.destroy'))->assertRedirect();

        $this->assertSame(AppearanceService::DEFAULTS, array_merge(AppearanceService::DEFAULTS, $user->fresh()->appearance));
        $this->actingAs($user->fresh())->get(route('accessibility.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Accessibility')
                ->where('appearance', AppearanceService::DEFAULTS));
    }

    public function test_accessibility_options_are_validated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch(route('appearance.update'), ['font' => 'comic'])->assertSessionHasErrors('font');
        $this->actingAs($user)->patch(route('appearance.update'), ['font' => 'dyslexic', 'contrast' => 'high'])->assertSessionHasNoErrors();
        $this->assertSame(['font' => 'dyslexic', 'contrast' => 'high'], $user->fresh()->appearance);
    }

    public function test_sections_cover_every_option_once(): void
    {
        $keys = array_merge(...array_values(AppearanceService::SECTIONS));
        sort($keys);
        $options = array_keys(AppearanceService::OPTIONS);
        sort($options);

        $this->assertSame($options, $keys);
    }

    public function test_only_managers_can_set_the_default(): void
    {
        $cashier = $this->userWithRole('cashier');

        $this->actingAs($cashier)->put(route('appearance.default'))->assertForbidden();
        $this->actingAs($cashier)->get(route('appearance.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('canSetDefault', false));
    }

    public function test_admin_look_becomes_the_default_for_others(): void
    {
        $admin = $this->userWithRole('admin');
        $admin->forceFill(['appearance' => ['accent' => 'violet', 'density' => 'compact']])->save();

        $this->actingAs($admin)->put(route('appearance.default'))
            ->assertRedirect()
            ->assertInertiaFlash('toast.type', 'success');

        $other = User::factory()->create();
        $this->actingAs($other)->get(route('appearance.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('appearance.accent', 'violet')
                ->where('appearance.density', 'compact'));
    }
}
