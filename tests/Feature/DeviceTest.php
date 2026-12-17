<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\PairingCode;
use App\Models\Register;
use App\Models\Store;
use App\Models\User;
use App\Services\DeviceService;
use App\Services\RegisterService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DeviceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function manager(?Store $store = null): User
    {
        $user = User::factory()->create()->givePermissionTo('pair devices');

        if ($store !== null) {
            $user->assignStores([$store->id]);
        }

        return $user;
    }

    private function device(Register $register): Device
    {
        return Device::create(['register_id' => $register->id, 'name' => 'Desktop '.$register->code]);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('admin.devices.index'))->assertRedirect(route('login'));
    }

    public function test_users_without_permission_are_forbidden(): void
    {
        $cashier = User::factory()->create()->assignRole('cashier');
        $register = Register::factory()->create();
        $device = $this->device($register);

        $this->actingAs($cashier)->get(route('admin.devices.index'))->assertForbidden();
        $this->actingAs($cashier)->post(route('admin.devices.codes.store'), ['register_id' => $register->id])->assertForbidden();
        $this->actingAs($cashier)->post(route('admin.devices.revoke', $device))->assertForbidden();
        $this->assertDatabaseCount('pairing_codes', 0);
    }

    public function test_generating_a_code_flashes_it_once_and_stores_only_its_hash(): void
    {
        $register = Register::factory()->create();
        $user = $this->manager($register->store);

        $response = $this->actingAs($user)->post(route('admin.devices.codes.store'), ['register_id' => $register->id]);

        $response->assertRedirect();
        $flash = $response->baseResponse->getSession()->get('inertia.flash_data')['pairing_code'] ?? null;

        $this->assertIsArray($flash);
        $code = $flash['code'];
        $this->assertMatchesRegularExpression('/^['.DeviceService::CODE_ALPHABET.']{8}$/', $code);

        $stored = PairingCode::query()->sole();
        $this->assertSame(hash('sha256', $code), $stored->code_hash);
        $this->assertNotSame($code, $stored->code_hash);
        $this->assertSame($user->id, $stored->user_id);
        $this->assertEqualsWithDelta(now()->addMinutes(15)->timestamp, $stored->expires_at->timestamp, 5);
        $this->assertSame(DeviceService::hashCode(' '.strtolower($code).' '), $stored->code_hash);
    }

    public function test_new_code_invalidates_previous_unused_codes_of_the_register(): void
    {
        $register = Register::factory()->create();
        $other = Register::factory()->create(['store_id' => $register->store_id]);
        $user = $this->manager($register->store);
        $service = app(DeviceService::class);

        $first = $service->generateCode($user, $register);
        $otherCode = $service->generateCode($user, $other);
        $second = $service->generateCode($user, $register);

        $this->assertSame(2, PairingCode::query()->where('register_id', $register->id)->count() + PairingCode::query()->where('register_id', $other->id)->count());
        $this->assertNull(PairingCode::query()->where('code_hash', DeviceService::hashCode($first))->first());
        $this->assertNotNull(PairingCode::query()->where('code_hash', DeviceService::hashCode($second))->first());
        $this->assertNotNull(PairingCode::query()->where('code_hash', DeviceService::hashCode($otherCode))->first());
    }

    public function test_register_of_an_inaccessible_store_is_rejected(): void
    {
        $mine = Register::factory()->create();
        $foreign = Register::factory()->create();
        $user = $this->manager($mine->store);

        $this->actingAs($user)->post(route('admin.devices.codes.store'), ['register_id' => $foreign->id])
            ->assertSessionHasErrors('register_id');

        $this->assertDatabaseCount('pairing_codes', 0);
    }

    public function test_inactive_register_is_rejected(): void
    {
        $register = Register::factory()->create(['active' => false]);
        $user = $this->manager($register->store);

        $this->actingAs($user)->post(route('admin.devices.codes.store'), ['register_id' => $register->id])
            ->assertSessionHasErrors('register_id');

        $this->expectException(ValidationException::class);
        app(DeviceService::class)->generateCode($user, $register);
    }

    public function test_index_lists_only_accessible_devices_and_never_exposes_code_hashes(): void
    {
        $mine = Register::factory()->create();
        $foreign = Register::factory()->create();
        $user = $this->manager($mine->store);
        $this->device($mine);
        $this->device($foreign);
        $service = app(DeviceService::class);
        $service->generateCode($user, $mine);
        PairingCode::create([
            'register_id' => $foreign->id,
            'code_hash' => str_repeat('a', 64),
            'expires_at' => now()->addMinutes(5),
            'user_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->get(route('admin.devices.index'));
        $response->assertOk();

        $response->assertInertia(fn (Assert $page) => $page
            ->component('admin/devices/Index')
            ->has('devices.data', 1)
            ->where('devices.data.0.revoked', false)
            ->has('pending', 1)
            ->has('registers', 1)
            ->where('registers.0.has_active_device', true));

        $this->assertStringNotContainsString('code_hash', $response->getContent());
        $this->assertStringNotContainsString(PairingCode::query()->where('register_id', $mine->id)->value('code_hash'), $response->getContent());
    }

    public function test_revoke_sets_revoked_at_and_deletes_tokens(): void
    {
        $register = Register::factory()->create();
        $user = $this->manager($register->store);
        $device = $this->device($register);
        $device->createToken('sync', ['sync']);

        $this->actingAs($user)->post(route('admin.devices.revoke', $device))->assertRedirect();

        $this->assertNotNull($device->fresh()->revoked_at);
        $this->assertSame(0, $device->tokens()->count());

        $revokedAt = $device->fresh()->revoked_at;
        $this->actingAs($user)->post(route('admin.devices.revoke', $device))->assertRedirect();
        $this->assertEquals($revokedAt, $device->fresh()->revoked_at);
    }

    public function test_revoking_a_device_of_another_store_is_forbidden(): void
    {
        $mine = Register::factory()->create();
        $device = $this->device(Register::factory()->create());
        $device->createToken('sync', ['sync']);

        $this->actingAs($this->manager($mine->store))->post(route('admin.devices.revoke', $device))->assertForbidden();

        $this->assertNull($device->fresh()->revoked_at);
        $this->assertSame(1, $device->tokens()->count());
    }

    public function test_web_cannot_open_a_register_with_an_active_device_until_revoked(): void
    {
        $register = Register::factory()->create();
        $cashier = User::factory()->create()->assignRole('cashier');
        $cashier->assignStores([$register->store_id]);
        $device = $this->device($register);

        try {
            app(RegisterService::class)->open($cashier, $register, 0);
            $this->fail('Opening a register with an active device must fail.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('register_id', $e->errors());
        }

        $this->actingAs($cashier)->get(route('register.show'))
            ->assertInertia(fn (Assert $page) => $page->has('registers', 0));

        app(DeviceService::class)->revoke($this->manager($register->store), $device);

        $this->assertSame($register->id, app(RegisterService::class)->open($cashier, $register, 0)->register_id);
    }

    public function test_inactive_or_deleted_store_rejects_code_generation(): void
    {
        $inactive = Register::factory()->create();
        $inactive->store->update(['active' => false]);
        $deleted = Register::factory()->create();
        $deleted->store->delete();
        $user = $this->manager();
        $user->assignStores([$inactive->store_id, $deleted->store_id]);

        foreach ([$inactive, $deleted] as $register) {
            $this->actingAs($user)->post(route('admin.devices.codes.store'), ['register_id' => $register->id])
                ->assertSessionHasErrors('register_id');
        }

        $this->assertDatabaseCount('pairing_codes', 0);
    }

    public function test_expired_codes_are_not_listed_as_pending(): void
    {
        $register = Register::factory()->create();
        $user = $this->manager($register->store);
        PairingCode::create([
            'register_id' => $register->id,
            'code_hash' => str_repeat('b', 64),
            'expires_at' => now()->subMinute(),
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)->get(route('admin.devices.index'))
            ->assertInertia(fn (Assert $page) => $page->has('pending', 0));
    }

    public function test_user_without_assigned_stores_gets_a_validation_error(): void
    {
        $register = Register::factory()->create();

        $this->actingAs($this->manager())->post(route('admin.devices.codes.store'), ['register_id' => $register->id])
            ->assertSessionHasErrors('register_id');

        $this->assertDatabaseCount('pairing_codes', 0);
    }
}
