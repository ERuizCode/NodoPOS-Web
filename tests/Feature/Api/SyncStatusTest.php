<?php

namespace Tests\Feature\Api;

use App\Models\Device;
use App\Models\Register;
use App\Models\User;
use App\Services\DeviceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SyncStatusTest extends TestCase
{
    use RefreshDatabase;

    private function device(?Register $register = null): Device
    {
        return Device::create(['register_id' => ($register ?? Register::factory()->create())->id, 'name' => 'PC']);
    }

    public function test_status_returns_context_and_touches_last_sync(): void
    {
        $device = $this->device();
        $token = $device->createToken('sync', ['sync'])->plainTextToken;

        $this->withToken($token)->getJson('/api/sync/status')
            ->assertOk()
            ->assertJsonPath('device.id', $device->id)
            ->assertJsonPath('register.id', $device->register_id)
            ->assertJsonPath('schema_version', 1)
            ->assertJsonStructure(['change_number', 'server_time', 'store' => ['id']]);

        $this->assertNotNull($device->fresh()->last_synced_at);
    }

    public function test_missing_or_invalid_token_is_401_key(): void
    {
        $this->getJson('/api/sync/status')->assertStatus(401)->assertExactJson(['error' => 'sync.unauthenticated']);
        $this->withToken('nope')->getJson('/api/sync/status')->assertStatus(401)->assertExactJson(['error' => 'sync.unauthenticated']);
    }

    public function test_revoking_deletes_tokens(): void
    {
        $device = $this->device();
        $token = $device->createToken('sync', ['sync'])->plainTextToken;
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        app(DeviceService::class)->revoke($admin, $device);

        $this->withToken($token)->getJson('/api/sync/status')->assertStatus(401);
    }

    public function test_revoked_device_with_surviving_token_is_rejected(): void
    {
        $device = $this->device();
        $token = $device->createToken('sync', ['sync'])->plainTextToken;
        $device->update(['revoked_at' => now()]);

        $this->withToken($token)->getJson('/api/sync/status')->assertStatus(401)->assertExactJson(['error' => 'sync.device_revoked']);
    }

    public function test_token_without_sync_ability_is_forbidden(): void
    {
        $token = $this->device()->createToken('other', ['read'])->plainTextToken;

        $this->withToken($token)->getJson('/api/sync/status')->assertStatus(403)->assertExactJson(['error' => 'sync.forbidden']);
    }

    public function test_inactive_register_is_forbidden(): void
    {
        $device = $this->device(Register::factory()->create(['active' => false]));
        $token = $device->createToken('sync', ['sync'])->plainTextToken;

        $this->withToken($token)->getJson('/api/sync/status')->assertStatus(403)->assertExactJson(['error' => 'sync.register_unavailable']);
    }

    public function test_web_session_cannot_reach_the_api(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/sync/status')->assertStatus(401);
    }

    public function test_soft_deleted_store_is_forbidden(): void
    {
        $device = $this->device();
        $token = $device->createToken('sync', ['sync'])->plainTextToken;
        $device->register->store->delete();

        $this->withToken($token)->getJson('/api/sync/status')->assertStatus(403)->assertExactJson(['error' => 'sync.register_unavailable']);
    }
}
