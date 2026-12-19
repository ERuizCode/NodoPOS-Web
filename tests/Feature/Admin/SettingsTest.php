<?php

namespace Tests\Feature\Admin;

use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
            'logo_type' => 'nodopos',
            'out_of_stock' => 'warn',
            'receipt_print' => 'always',
            ...$overrides,
        ];
    }

    public function test_admin_sees_the_defaults(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->get(route('business.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Business')
                ->where('settings.default_tax_rate', '16.00')
                ->where('settings.default_locale', 'es')
                ->where('settings.business_name', null));
    }

    public function test_settings_need_the_manage_settings_permission(): void
    {
        $cashier = $this->userWithRole('cashier');

        $this->actingAs($cashier)->get(route('business.edit'))->assertForbidden();
        $this->actingAs($cashier)->put(route('business.update'), $this->payload())->assertForbidden();
        $this->assertDatabaseCount('settings', 0);
    }

    public function test_admin_saves_the_settings(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->put(route('business.update'), $this->payload())
            ->assertRedirect(route('business.edit'))
            ->assertInertiaFlash('toast.type', 'success');

        $this->assertSame([
            'business_name' => 'Abarrotes Lupita',
            'receipt_header' => 'Abierto de 8 a 22',
            'receipt_footer' => null,
            'default_tax_rate' => '1650',
            'default_locale' => 'en',
            'appearance' => null,
            'logo_type' => 'nodopos',
            'logo_path' => null,
            'out_of_stock' => 'warn',
            'receipt_print' => 'always',
        ], Setting::values());
    }

    public function test_invalid_values_are_rejected(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->put(route('business.update'), $this->payload(['default_tax_rate' => '101', 'default_locale' => 'xx', 'out_of_stock' => 'maybe', 'receipt_print' => 'sometimes']))
            ->assertSessionHasErrors(['default_tax_rate', 'default_locale', 'out_of_stock', 'receipt_print']);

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

    public function test_logo_upload_is_stored_under_branding(): void
    {
        Storage::fake('public');

        $this->actingAs($this->userWithRole('admin'))
            ->put(route('business.update'), $this->payload([
                'logo_type' => 'image',
                'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
            ]))
            ->assertRedirect(route('business.edit'));

        $path = Setting::values()['logo_path'];
        $this->assertStringStartsWith('branding/', (string) $path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_image_logo_needs_a_file(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->put(route('business.update'), $this->payload(['logo_type' => 'image']))
            ->assertSessionHasErrors('logo');
    }

    public function test_switching_away_from_image_deletes_the_logo(): void
    {
        Storage::fake('public');
        $admin = $this->userWithRole('admin');
        $this->actingAs($admin)->put(route('business.update'), $this->payload([
            'logo_type' => 'image',
            'logo' => UploadedFile::fake()->image('logo.png'),
        ]));
        $path = (string) Setting::values()['logo_path'];

        $this->actingAs($admin)->put(route('business.update'), $this->payload(['logo_type' => 'initials']))
            ->assertSessionHasNoErrors();

        Storage::disk('public')->assertMissing($path);
        $this->assertNull(Setting::values()['logo_path']);
    }

    public function test_business_form_keeps_the_default_appearance(): void
    {
        Setting::store(['appearance' => '{"accent":"blue"}']);

        $this->actingAs($this->userWithRole('admin'))->put(route('business.update'), $this->payload());

        $this->assertSame('{"accent":"blue"}', Setting::values()['appearance']);
    }

    public function test_brand_icon_renders_initials_and_redirects_for_nodopos(): void
    {
        $this->get(route('brand-icon'))->assertRedirect('/favicon.svg');

        Setting::store(['business_name' => 'Tienda <Lupita>', 'logo_type' => 'initials']);

        $this->get(route('brand-icon'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml')
            ->assertSee('T&lt;', false);
    }
}
