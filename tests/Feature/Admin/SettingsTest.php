<?php

namespace Tests\Feature\Admin;

use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole($role);
    }

    /** @return array<string, string|null> */
    private function payload(array $overrides = []): array
    {
        return [
            'business_name' => 'Abarrotes Lupita',
            'receipt_header' => 'Abierto de 8 a 22',
            'receipt_footer' => '',
            'default_tax_rate' => '16.5',
            'default_locale' => 'en',
            ...$overrides,
        ];
    }

    public function test_admin_sees_the_defaults(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/settings/Edit')
                ->where('settings.default_tax_rate', '16.00')
                ->where('settings.default_locale', 'es')
                ->where('settings.business_name', null));
    }

    public function test_settings_need_the_manage_settings_permission(): void
    {
        $cashier = $this->userWithRole('cashier');

        $this->actingAs($cashier)->get(route('admin.settings.edit'))->assertForbidden();
        $this->actingAs($cashier)->put(route('admin.settings.update'), $this->payload())->assertForbidden();
        $this->assertDatabaseCount('settings', 0);
    }

    public function test_admin_saves_the_settings(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->put(route('admin.settings.update'), $this->payload())
            ->assertRedirect(route('admin.settings.edit'))
            ->assertInertiaFlash('toast.type', 'success');

        $this->assertSame([
            'business_name' => 'Abarrotes Lupita',
            'receipt_header' => 'Abierto de 8 a 22',
            'receipt_footer' => null,
            'default_tax_rate' => '1650',
            'default_locale' => 'en',
        ], Setting::values());
    }

    public function test_invalid_values_are_rejected(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->put(route('admin.settings.update'), $this->payload(['default_tax_rate' => '101', 'default_locale' => 'xx']))
            ->assertSessionHasErrors(['default_tax_rate', 'default_locale']);

        $this->assertDatabaseCount('settings', 0);
    }

    public function test_new_products_and_stores_use_the_defaults(): void
    {
        $admin = $this->userWithRole('admin');
        Setting::store(['default_tax_rate' => '800', 'default_locale' => 'en']);

        $this->actingAs($admin)->get(route('admin.products.create'))
            ->assertInertia(fn (Assert $page) => $page->where('defaultTaxRate', '8.00'));
        $this->actingAs($admin)->get(route('admin.stores.create'))
            ->assertInertia(fn (Assert $page) => $page->where('defaultLocale', 'en'));
    }
}
