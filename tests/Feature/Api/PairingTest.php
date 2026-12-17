<?php

namespace Tests\Feature\Api;

use App\Models\Device;
use App\Models\PairingCode;
use App\Models\Register;
use App\Models\Store;
use App\Models\User;
use App\Services\DeviceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class PairingTest extends TestCase
{
    use RefreshDatabase;

    private function code(Register $register, string $code = 'ABCD2345', array $attributes = []): PairingCode
    {
        return PairingCode::create($attributes + [
            'register_id' => $register->id,
            'code_hash' => DeviceService::hashCode($code),
            'expires_at' => now()->addMinutes(15),
            'user_id' => User::factory()->create()->id,
        ]);
    }

    public function test_pairing_returns_token_and_context(): void
    {
        $register = Register::factory()->create();
        $pairing = $this->code($register);

        $response = $this->postJson('/api/devices/pair', ['code' => 'ABCD2345', 'device_name' => 'Front desk'])
            ->assertOk()
            ->assertJsonPath('register.id', $register->id)
            ->assertJsonPath('store.id', $register->store_id)
            ->assertJsonPath('device.name', 'Front desk')
            ->assertJsonPath('schema_version', 1)
            ->assertJsonStructure(['token', 'device' => ['id', 'name'], 'store' => ['id', 'code', 'name', 'locale', 'address', 'phone', 'tax_id'], 'register' => ['id', 'code', 'name'], 'server_time']);

        $device = Device::firstOrFail();
        $this->assertSame($device->id, $pairing->fresh()->device_id);
        $this->assertNotNull($pairing->fresh()->used_at);
        $this->assertSame(['sync'], $device->tokens()->firstOrFail()->abilities);

        $this->withToken($response->json('token'))->getJson('/api/sync/status')->assertOk();
    }

    public function test_code_is_normalised(): void
    {
        $this->code(Register::factory()->create());

        $this->postJson('/api/devices/pair', ['code' => '  abcd2345 ', 'device_name' => 'PC'])->assertOk();
    }

    public function test_code_errors(): void
    {
        $register = Register::factory()->create();
        $this->code($register, 'USED2345', ['used_at' => now()]);
        $this->code($register, 'OLD23456', ['expires_at' => now()->subMinute()]);

        $this->postJson('/api/devices/pair', ['code' => 'USED2345', 'device_name' => 'PC'])->assertStatus(422)->assertExactJson(['error' => 'sync.code_used']);
        $this->postJson('/api/devices/pair', ['code' => 'OLD23456', 'device_name' => 'PC'])->assertStatus(422)->assertExactJson(['error' => 'sync.code_expired']);
        $this->postJson('/api/devices/pair', ['code' => 'WRONG234', 'device_name' => 'PC'])->assertStatus(422)->assertExactJson(['error' => 'sync.invalid_code']);
    }

    public function test_unavailable_register_or_store(): void
    {
        $inactiveRegister = Register::factory()->create(['active' => false]);
        $inactiveStore = Register::factory()->for(Store::factory()->create(['active' => false]))->create();
        $this->code($inactiveRegister, 'REG23456');
        $this->code($inactiveStore, 'STO23456');

        $this->postJson('/api/devices/pair', ['code' => 'REG23456', 'device_name' => 'PC'])->assertStatus(422)->assertExactJson(['error' => 'sync.register_unavailable']);
        $this->postJson('/api/devices/pair', ['code' => 'STO23456', 'device_name' => 'PC'])->assertStatus(422)->assertExactJson(['error' => 'sync.register_unavailable']);
        $this->assertDatabaseCount('devices', 0);
    }

    public function test_validation_errors_are_keys(): void
    {
        $response = $this->postJson('/api/devices/pair', ['code' => 'ABC'])->assertStatus(422);

        $response->assertExactJson(['errors' => ['code' => ['sync.validation.size'], 'device_name' => ['sync.validation.required']]]);
        $this->assertDoesNotMatchRegularExpression('/\s/', json_encode($response->json()));
    }

    public function test_repairing_reuses_device_and_clears_old_tokens(): void
    {
        $register = Register::factory()->create();
        $old = Device::create(['register_id' => $register->id, 'name' => 'Old', 'revoked_at' => now()]);
        $oldToken = $old->createToken('sync', ['sync'])->plainTextToken;
        $this->code($register);

        $this->postJson('/api/devices/pair', ['code' => 'ABCD2345', 'device_name' => 'New'])->assertOk()->assertJsonPath('device.id', $old->id);

        $this->assertDatabaseCount('devices', 1);
        $this->assertNull($old->fresh()->revoked_at);
        $this->assertSame('New', $old->fresh()->name);
        $this->assertSame(1, $old->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($oldToken)->getJson('/api/sync/status')->assertStatus(401);
    }

    public function test_pairing_is_throttled(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/devices/pair', ['code' => 'WRONG234', 'device_name' => 'PC'])->assertStatus(422);
        }

        $this->postJson('/api/devices/pair', ['code' => 'WRONG234', 'device_name' => 'PC'])->assertStatus(429)->assertJsonPath('error', 'sync.too_many_requests');
    }

    public function test_repairing_an_active_device_invalidates_its_live_token(): void
    {
        $register = Register::factory()->create();
        $device = Device::create(['register_id' => $register->id, 'name' => 'Old']);
        $oldToken = $device->createToken('sync', ['sync'])->plainTextToken;
        $this->code($register);

        $this->postJson('/api/devices/pair', ['code' => 'ABCD2345', 'device_name' => 'New'])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($oldToken)->getJson('/api/sync/status')->assertStatus(401);
    }

    public function test_deleted_store_or_register_is_unavailable(): void
    {
        $register = Register::factory()->create();
        $other = Register::factory()->create();
        $this->code($register, 'REG23456');
        $this->code($other, 'STO23456');
        $register->delete();
        $other->store->delete();

        $this->postJson('/api/devices/pair', ['code' => 'REG23456', 'device_name' => 'PC'])->assertStatus(422)->assertExactJson(['error' => 'sync.register_unavailable']);
        $this->postJson('/api/devices/pair', ['code' => 'STO23456', 'device_name' => 'PC'])->assertStatus(422)->assertExactJson(['error' => 'sync.register_unavailable']);
    }

    public function test_pairing_deletes_other_unused_codes(): void
    {
        $register = Register::factory()->create();
        $this->code($register);
        $this->code($register, 'OTHER234');

        $this->postJson('/api/devices/pair', ['code' => 'ABCD2345', 'device_name' => 'PC'])->assertOk();

        $this->assertDatabaseCount('pairing_codes', 1);
    }

    public function test_code_as_array_is_a_validation_key(): void
    {
        $this->postJson('/api/devices/pair', ['code' => ['x'], 'device_name' => 'PC'])->assertStatus(422)->assertJsonPath('errors.code.0', 'sync.validation.string');
    }

    public function test_unknown_route_and_server_errors_are_keys(): void
    {
        $this->getJson('/api/nope')->assertStatus(404)->assertExactJson(['error' => 'sync.not_found']);
        $this->getJson('/api/devices/pair')->assertStatus(405)->assertExactJson(['error' => 'sync.method_not_allowed']);

        Route::get('api/boom', fn () => throw new RuntimeException('secret detail'));
        $this->getJson('/api/boom')->assertStatus(500)->assertExactJson(['error' => 'sync.server_error']);
    }
}
