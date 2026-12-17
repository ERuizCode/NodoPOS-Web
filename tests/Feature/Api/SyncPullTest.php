<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\Device;
use App\Models\Product;
use App\Models\ProductStore;
use App\Models\Register;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SyncPullTest extends TestCase
{
    use RefreshDatabase;

    private Device $device;

    private Register $register;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->register = Register::factory()->create();
        $this->device = Device::create(['register_id' => $this->register->id, 'name' => 'PC']);
        $this->token = $this->device->createToken('sync', ['sync'])->plainTextToken;
    }

    /** @return array<string, mixed> */
    private function pull(int $since = 0, ?int $limit = null): array
    {
        $query = '?since='.$since.($limit === null ? '' : '&limit='.$limit);

        return $this->withToken($this->token)->getJson('/api/sync/pull'.$query)->assertOk()->json();
    }

    public function test_pull_windows_by_change_number(): void
    {
        $product = Product::factory()->create();

        $first = $this->pull();
        $this->assertSame(0, $first['since']);
        $this->assertFalse($first['has_more']);
        $this->assertSame(1, $first['schema_version']);
        $this->assertContains($product->id, array_column($first['changes']['products'], 'id'));
        foreach ($first['changes'] as $rows) {
            foreach ($rows as $row) {
                $this->assertLessThanOrEqual($first['upto'], $row['change_number']);
            }
        }

        $empty = $this->pull($first['upto']);
        $this->assertSame($first['upto'], $empty['upto']);
        foreach ($empty['changes'] as $rows) {
            $this->assertSame([], $rows);
        }

        $product->update(['name' => 'Edited']);
        $next = $this->pull($first['upto']);
        $this->assertSame([$product->id], array_column($next['changes']['products'], 'id'));
        $this->assertSame('Edited', $next['changes']['products'][0]['name']);
        $this->assertSame(0, count($next['changes']['customers']));
    }

    public function test_paging_delivers_every_row_exactly_once(): void
    {
        $products = Product::factory()->count(5)->create();
        $customers = Customer::factory()->count(4)->create();

        $seen = ['products' => [], 'customers' => []];
        $since = 0;
        $pages = 0;
        do {
            $page = $this->pull($since, 3);
            foreach (['products', 'customers'] as $table) {
                foreach ($page['changes'][$table] as $row) {
                    $seen[$table][] = $row['id'];
                }
            }
            $this->assertGreaterThan($since, $page['upto']);
            $since = $page['upto'];
            $pages++;
        } while ($page['has_more'] && $pages < 50);

        $this->assertFalse($page['has_more']);
        $this->assertEqualsCanonicalizing($products->pluck('id')->all(), $seen['products']);
        $this->assertEqualsCanonicalizing($customers->pluck('id')->all(), $seen['customers']);
    }

    public function test_tie_on_a_single_change_number_still_advances(): void
    {
        $products = Product::factory()->count(4)->create();
        $tie = DB::table('products')->max('change_number') + 1;
        DB::table('change_counters')->where('name', 'global')->update(['value' => $tie]);
        DB::table('products')->whereIn('id', $products->pluck('id'))->update(['change_number' => $tie]);
        Customer::factory()->create();

        $seen = [];
        $biggest = 0;
        $since = 0;
        $pages = 0;
        do {
            $page = $this->pull($since, 2);
            array_push($seen, ...array_column($page['changes']['products'], 'id'));
            $biggest = max($biggest, count($page['changes']['products']));
            $this->assertGreaterThan($since, $page['upto']);
            $since = $page['upto'];
        } while ($page['has_more'] && ++$pages < 50);

        $this->assertFalse($page['has_more']);
        $this->assertSame(4, $biggest, 'the tied change_number is sent whole, beyond the limit');
        $this->assertEqualsCanonicalizing($products->pluck('id')->all(), $seen);
    }

    public function test_tie_at_the_cut_is_not_lost(): void
    {
        $products = Product::factory()->count(4)->create();
        DB::table('products')->whereIn('id', $products->pluck('id'))->update(['change_number' => 1]);
        DB::table('products')->where('id', $products[2]->id)->update(['change_number' => 2]);
        DB::table('products')->where('id', $products[3]->id)->update(['change_number' => 2]);
        DB::table('change_counters')->where('name', 'global')->update(['value' => 2]);

        $seen = [];
        $since = 0;
        do {
            $page = $this->pull($since, 3);
            array_push($seen, ...array_column($page['changes']['products'], 'id'));
            $since = $page['upto'];
        } while ($page['has_more']);

        $this->assertEqualsCanonicalizing($products->pluck('id')->all(), $seen);
    }

    public function test_soft_deleted_product_is_a_tombstone(): void
    {
        $product = Product::factory()->create();
        $since = $this->pull()['upto'];

        $product->delete();

        $row = $this->pull($since)['changes']['products'][0];
        $this->assertSame($product->id, $row['id']);
        $this->assertNotNull($row['deleted_at']);
        $this->assertStringEndsWith('Z', $row['deleted_at']);
    }

    public function test_other_stores_data_is_never_sent(): void
    {
        $product = Product::factory()->create();
        $otherRegister = Register::factory()->create();
        $mine = ProductStore::create(['product_id' => $product->id, 'store_id' => $this->register->store_id, 'price_cents' => 100]);
        $theirs = ProductStore::create(['product_id' => $product->id, 'store_id' => $otherRegister->store_id, 'price_cents' => 200]);

        $changes = $this->pull()['changes'];

        $this->assertSame([$mine->id], array_column($changes['product_store'], 'id'));
        $this->assertNotContains($theirs->id, array_column($changes['product_store'], 'id'));
        $this->assertSame([$this->register->store_id], array_column($changes['stores'], 'id'));
        $this->assertSame([$this->register->id], array_column($changes['registers'], 'id'));
    }

    public function test_users_scope_and_sensitive_fields(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $storeId = $this->register->store_id;

        $cashier = User::factory()->create(['locale' => 'es']);
        $cashier->assignStores([$storeId]);
        $cashier->syncRoles(['cashier']);
        $cashier->markChanged();
        $cashier->forceFill(['pin_hash' => 'pin-hash-value'])->save();
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $admin->markChanged();
        $other = User::factory()->create();
        $other->assignStores([Register::factory()->create()->store_id]);

        $response = $this->withToken($this->token)->getJson('/api/sync/pull')->assertOk();
        $raw = $response->getContent();
        $users = collect($response->json('changes.users'))->keyBy('id');

        $this->assertSame('pin-hash-value', $users[$cashier->id]['pin_hash']);
        $this->assertSame(['cashier'], $users[$cashier->id]['roles']);
        $this->assertSame([$storeId], $users[$cashier->id]['store_ids']);
        $this->assertSame(['admin'], $users[$admin->id]['roles']);
        $this->assertSame([], $users[$admin->id]['store_ids']);
        $this->assertSame(['id', 'change_number', 'removed'], array_keys($users[$other->id]));
        $this->assertTrue($users[$other->id]['removed']);

        foreach (['password', 'remember_token', 'two_factor', 'email_verified_at'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $raw);
        }
        $this->assertStringNotContainsString($other->email, $raw);
    }

    public function test_user_removed_from_the_store_is_a_removal_marker(): void
    {
        $user = User::factory()->create();
        $user->assignStores([$this->register->store_id]);
        $since = $this->pull()['upto'];

        $user->assignStores([]);

        $row = $this->pull($since)['changes']['users'][0];
        $this->assertSame(['id', 'change_number', 'removed'], array_keys($row));
        $this->assertSame($user->id, $row['id']);
        $this->assertTrue($row['removed']);
    }

    public function test_deleted_user_of_the_store_is_a_removal_marker(): void
    {
        $user = User::factory()->create(['pin_hash' => bcrypt('1234')]);
        $user->assignStores([$this->register->store_id]);
        $since = $this->pull()['upto'];

        $user->delete();

        $row = $this->pull($since)['changes']['users'][0];
        $this->assertSame(['id', 'change_number', 'removed'], array_keys($row));
        $this->assertSame($user->id, $row['id']);
    }

    public function test_cursor_ahead_of_the_server_never_moves_back(): void
    {
        $current = $this->pull()['upto'];

        $response = $this->pull($current + 100);
        $this->assertSame($current + 100, $response['upto']);
        $this->assertFalse($response['has_more']);
    }

    public function test_roles_snapshot_has_permission_names(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $roles = $this->pull()['roles'];

        $this->assertContains('sell', $roles['cashier']);
        $this->assertSame([], $roles['admin']);
    }

    public function test_invalid_parameters_are_validation_keys(): void
    {
        $this->withToken($this->token)->getJson('/api/sync/pull?limit=0')
            ->assertStatus(422)->assertExactJson(['errors' => ['limit' => ['sync.validation.min']]]);
        $this->withToken($this->token)->getJson('/api/sync/pull?since=-1')
            ->assertStatus(422)->assertExactJson(['errors' => ['since' => ['sync.validation.min']]]);
        $this->withToken($this->token)->getJson('/api/sync/pull?limit=1001')->assertStatus(422);
    }

    public function test_revoked_device_is_rejected(): void
    {
        $this->device->update(['revoked_at' => now()]);

        $this->withToken($this->token)->getJson('/api/sync/pull')->assertStatus(401)->assertExactJson(['error' => 'sync.device_revoked']);
    }
}
