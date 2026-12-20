<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductStore;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Models\User;
use App\Services\PurchaseService;
use App\Services\RegisterService;
use App\Services\SaleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private Store $other;

    private User $anna;

    private User $ben;

    private Product $widget;

    private Product $gadget;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->store = Store::factory()->create(['code' => 'T01', 'name' => 'Main']);
        $this->other = Store::factory()->create(['code' => 'T02', 'name' => 'Branch']);
        $register = Register::factory()->create(['store_id' => $this->store->id, 'code' => 'C01']);
        $otherRegister = Register::factory()->create(['store_id' => $this->other->id, 'code' => 'C02']);
        $this->anna = $this->user($this->store, ['sell', 'cancel sales', 'open register', 'close register']);
        $this->ben = $this->user($this->other, ['sell', 'open register', 'close register']);
        $this->widget = Product::factory()->create(['name' => 'Widget', 'unit' => 'piece', 'price_cents' => 11600, 'tax_rate' => 1600]);
        $this->gadget = Product::factory()->create(['name' => 'Gadget', 'unit' => 'kg', 'price_cents' => 5000, 'tax_rate' => 0]);

        $this->travelTo(Carbon::parse('2026-11-10 18:00:00', 'UTC'));
        $annaOpening = app(RegisterService::class)->open($this->anna, $register, 0);
        $benOpening = app(RegisterService::class)->open($this->ben, $otherRegister, 0);

        // Outside the 30-day window: never counted in daily ranges from today.
        $this->sell($this->anna, $annaOpening, $this->gadget, 10000);

        $this->travelTo(Carbon::parse('2026-12-10 18:00:00', 'UTC'));
        $this->sell($this->anna, $annaOpening, $this->widget, 2000);

        // Today (2026-12-16 in Mexico City): 5000 + 11600 sold, 11600 cancelled, plus a foreign sale.
        $this->travelTo(Carbon::parse('2026-12-16 18:00:00', 'UTC'));
        $this->sell($this->anna, $annaOpening, $this->gadget, 1000);
        $this->sell($this->anna, $annaOpening, $this->widget, 1000);
        app(SaleService::class)->cancel($this->anna, $this->sell($this->anna, $annaOpening, $this->widget, 1000), 'mistake');
        $this->sell($this->ben, $benOpening, $this->gadget, 2000);
    }

    /** @param  array<int, string>  $permissions */
    private function user(Store $store, array $permissions): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);
        $user->assignStores([$store->id]);

        return $user;
    }

    private function sell(User $user, RegisterOpening $opening, Product $product, int $quantity): Sale
    {
        return app(SaleService::class)->sell(
            $user,
            $opening,
            [['product_id' => $product->id, 'quantity' => $quantity, 'discount_type' => null, 'discount_value' => 0]],
            [['method' => 'cash', 'amount' => intdiv($product->price_cents * $quantity, 1000), 'tendered' => null, 'reference' => null]],
            null,
        );
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_users_without_reports_get_only_shortcuts_for_their_permissions(): void
    {
        $this->actingAs($this->anna)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('stats', null)
                ->where('shortcuts', ['pos', 'register', 'sales'])
                ->missing('stores'));

        $this->actingAs($this->user($this->store, ['view inventory', 'record stock entries']))
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('stats', null)->where('shortcuts', ['inventory', 'purchases']));

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('stats', null)->where('shortcuts', []));
    }

    public function test_reports_viewers_get_exact_numbers_for_their_stores(): void
    {
        $this->actingAs($this->user($this->store, ['view reports']))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.kpis.total_cents', 16600)
                ->where('stats.kpis.tickets', 2)
                ->where('stats.kpis.average_cents', 8300)
                ->where('stats.kpis.profit_cents', 0)
                ->where('stats.kpis.missing_cost_products', 2)
                ->where('stats.kpis.cancelled_count', 1)
                ->where('stats.kpis.cancelled_cents', 11600)
                ->where('stats.previous.total_cents', 0)
                ->where('stats.previous.tickets', 0)
                ->where('stats.previous.average_cents', 0)
                ->where('stats.previous.profit_cents', 0)
                ->where('stats.chart.mode', 'hour')
                ->has('stats.chart.points', 24)
                ->where('stats.chart.points.0.hour', 0)
                ->where('stats.chart.points.0.total_cents', 0)
                ->where('stats.chart.points.12.hour', 12)
                ->where('stats.chart.points.12.total_cents', 16600)
                ->where('stats.chart.points.12.tickets', 2)
                ->has('stats.payment_methods', 1)
                ->where('stats.payment_methods.0.method', 'cash')
                ->where('stats.payment_methods.0.amount_cents', 16600)
                ->has('stats.categories', 2)
                ->where('stats.categories.0.amount_cents', 11600)
                ->where('stats.categories.1.amount_cents', 5000)
                ->has('stats.top_products', 2)
                ->where('stats.top_products.0.name', 'Widget')
                ->where('stats.top_products.0.quantity', 1000)
                ->where('stats.top_products.0.unit', 'piece')
                ->where('stats.top_products.0.amount_cents', 11600)
                ->where('stats.top_products.1.name', 'Gadget')
                ->where('stats.top_products.1.amount_cents', 5000)
                ->has('stats.alerts', 1)
                ->where('stats.alerts.0.type', 'register_open_long')
                ->where('stats.alerts.0.register', 'C01')
                ->where('stats.alerts.0.user', $this->anna->name)
                ->where('stats.alerts.0.can_close', false)
                ->has('stores', 1)
                ->where('filters.store_id', '')
                ->where('filters.period', 'today'));
    }

    public function test_low_stock_is_only_for_users_who_can_view_inventory(): void
    {
        ProductStore::create(['product_id' => $this->widget->id, 'store_id' => $this->store->id, 'min_stock' => 1000]);
        ProductStore::create(['product_id' => $this->widget->id, 'store_id' => $this->other->id, 'min_stock' => 1000]);

        $this->actingAs($this->user($this->store, ['view reports']))
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.alerts', fn (Collection $alerts) => $alerts->every(fn (array $alert) => $alert['type'] !== 'low_stock')));

        $this->actingAs($this->user($this->store, ['view reports', 'view inventory']))
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.alerts', function (Collection $alerts): bool {
                    $alert = $alerts->firstWhere('type', 'low_stock');
                    $this->assertNotNull($alert);
                    $this->assertSame(1, $alert['count']);
                    $this->assertSame($this->store->id, $alert['store_id']);

                    return true;
                }));
    }

    public function test_foreign_store_filter_is_ignored(): void
    {
        $viewer = $this->user($this->store, ['view reports']);

        $this->actingAs($viewer)
            ->get(route('dashboard', ['store_id' => $this->other->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.store_id', '')
                ->where('filters.period', 'today')
                ->where('stats.kpis.total_cents', 16600)
                ->has('stats.alerts', 1)
                ->where('stats.alerts.0.type', 'register_open_long'));

        $this->actingAs($viewer)
            ->get(route('dashboard', ['store_id' => $this->store->id]))
            ->assertInertia(fn (Assert $page) => $page->where('filters.store_id', $this->store->id));
    }

    public function test_store_filter_narrows_the_numbers_for_multi_store_users(): void
    {
        $manager = $this->user($this->store, ['view reports']);
        $manager->assignStores([$this->store->id, $this->other->id]);

        $this->actingAs($manager)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.kpis.total_cents', 26600)
                ->where('stats.kpis.tickets', 3)
                ->has('stats.alerts', 2)
                ->where('stats.alerts', fn (Collection $alerts) => $alerts->every(fn (array $alert) => $alert['type'] === 'register_open_long')));

        $this->actingAs($manager)
            ->get(route('dashboard', ['store_id' => $this->other->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.store_id', $this->other->id)
                ->where('stats.kpis.total_cents', 10000)
                ->has('stats.alerts', 1)
                ->where('stats.alerts.0.type', 'register_open_long'));
    }

    public function test_register_shortcut_never_leads_to_a_forbidden_page(): void
    {
        $closeOnly = $this->user($this->store, ['close register']);

        $this->actingAs($closeOnly)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('shortcuts', []));

        // Anna has her own open session and Ben too: both may use the register page.
        $this->actingAs($this->ben)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('shortcuts', ['pos', 'register', 'sales']));
    }

    public function test_reports_viewer_without_stores_sees_zeros(): void
    {
        $this->actingAs(User::factory()->create()->givePermissionTo(['view reports', 'view inventory']))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.kpis.total_cents', 0)
                ->where('stats.kpis.tickets', 0)
                ->where('stats.previous.total_cents', 0)
                ->where('stats.chart.mode', 'hour')
                ->has('stats.chart.points', 24)
                ->has('stats.top_products', 0)
                ->has('stats.alerts', 0)
                ->has('stores', 0));
    }

    public function test_period_30d_uses_daily_chart_and_previous_range(): void
    {
        $this->actingAs($this->user($this->store, ['view reports']))
            ->get(route('dashboard', ['period' => '30d']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.period', '30d')
                ->where('stats.kpis.total_cents', 39800)
                ->where('stats.kpis.tickets', 3)
                ->where('stats.kpis.average_cents', 13267)
                ->where('stats.kpis.cancelled_count', 1)
                ->where('stats.kpis.cancelled_cents', 11600)
                ->where('stats.previous.total_cents', 50000)
                ->where('stats.previous.tickets', 1)
                ->where('stats.previous.average_cents', 50000)
                ->where('stats.previous.profit_cents', 0)
                ->where('stats.chart.mode', 'day')
                ->has('stats.chart.points', 30)
                ->where('stats.chart.points.0.date', '2026-11-17')
                ->where('stats.chart.points.29.date', '2026-12-16')
                ->where('stats.chart.points.29.total_cents', 16600)
                ->where('stats.chart.points.29.tickets', 2)
                ->where('stats.chart.points.23.date', '2026-12-10')
                ->where('stats.chart.points.23.total_cents', 23200)
                ->where('stats.chart.points.24.total_cents', 0)
                ->has('stats.top_products', 2)
                ->where('stats.top_products.0.name', 'Widget')
                ->where('stats.top_products.0.quantity', 3000)
                ->where('stats.top_products.0.unit', 'piece')
                ->where('stats.top_products.0.amount_cents', 34800)
                ->where('stats.top_products.1.name', 'Gadget')
                ->where('stats.top_products.1.amount_cents', 5000));
    }

    public function test_period_month_compares_with_the_same_days_of_last_month(): void
    {
        // Now is 2026-12-16: this month is Dec 1-16, the previous range Nov 1-16.
        $this->actingAs($this->user($this->store, ['view reports']))
            ->get(route('dashboard', ['period' => 'month']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.period', 'month')
                ->where('stats.kpis.total_cents', 39800)
                ->where('stats.previous.total_cents', 50000)
                ->where('stats.chart.mode', 'day')
                ->has('stats.chart.points', 16));
    }

    public function test_invalid_period_falls_back_to_today(): void
    {
        $this->actingAs($this->user($this->store, ['view reports']))
            ->get(route('dashboard', ['period' => 'bogus']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.period', 'today')
                ->where('stats.chart.mode', 'hour')
                ->has('stats.chart.points', 24)
                ->where('stats.kpis.total_cents', 16600));
    }

    public function test_estimated_profit_uses_latest_purchase_cost_and_counts_missing_costs(): void
    {
        $purchases = app(PurchaseService::class);
        $purchases->record($this->anna, $this->store, null, 'F-1', now()->subDays(2), null, [
            ['product_id' => $this->widget->id, 'quantity' => 1000, 'unit_cost_cents' => 9000],
        ]);
        $purchases->record($this->anna, $this->store, null, 'F-2', now()->subHour(), null, [
            ['product_id' => $this->widget->id, 'quantity' => 2000, 'unit_cost_cents' => 5000],
        ]);

        $this->actingAs($this->user($this->store, ['view reports']))
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.kpis.profit_cents', 6600)
                ->where('stats.kpis.missing_cost_products', 1)
                ->where('stats.previous.profit_cents', 0));
    }

    public function test_payment_methods_and_categories_sum_completed_sales(): void
    {
        $category = Category::factory()->create(['name' => 'Drinks']);
        $this->widget->update(['category_id' => $category->id]);
        $this->gadget->update(['category_id' => null]);
        $this->gadget->delete();

        $this->actingAs($this->user($this->store, ['view reports']))
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.payment_methods', [
                    ['method' => 'cash', 'amount_cents' => 16600],
                ])
                ->where('stats.categories', [
                    ['name' => 'Drinks', 'amount_cents' => 11600],
                    ['name' => null, 'amount_cents' => 5000],
                ]));
    }

    public function test_old_register_openings_are_alerted(): void
    {
        $register = Register::factory()->create(['store_id' => $this->store->id, 'code' => 'C03']);
        $long = RegisterOpening::create([
            'store_id' => $this->store->id,
            'register_id' => $register->id,
            'user_id' => $this->anna->id,
            'opening_float_cents' => 0,
            'opened_at' => now()->subHours(13),
            'status' => 'open',
        ]);
        $short = RegisterOpening::create([
            'store_id' => $this->store->id,
            'register_id' => $register->id,
            'user_id' => $this->anna->id,
            'opening_float_cents' => 0,
            'opened_at' => now()->subHours(2),
            'status' => 'open',
        ]);

        $this->actingAs($this->user($this->store, ['view reports']))
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.alerts', function (Collection $alerts) use ($long, $short): bool {
                    $alert = $alerts->first(fn (array $item) => $item['type'] === 'register_open_long' && $item['opening_id'] === $long->id);
                    $this->assertNotNull($alert);
                    $this->assertSame('C03', $alert['register']);
                    $this->assertSame($this->anna->name, $alert['user']);
                    $this->assertSame(13, $alert['hours']);
                    $this->assertFalse($alert['can_close']);
                    $this->assertNull($alerts->first(fn (array $item) => $item['type'] === 'register_open_long' && $item['opening_id'] === $short->id));

                    return true;
                }));

        $this->anna->givePermissionTo('view reports');

        $this->actingAs($this->anna)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.alerts', function (Collection $alerts) use ($long): bool {
                    $alert = $alerts->first(fn (array $item) => $item['type'] === 'register_open_long' && $item['opening_id'] === $long->id);
                    $this->assertNotNull($alert);
                    $this->assertTrue($alert['can_close']);

                    return true;
                }));
    }

    public function test_transfers_alert_is_only_for_users_who_can_transfer_stock(): void
    {
        StockTransfer::create([
            'from_store_id' => $this->other->id,
            'to_store_id' => $this->store->id,
            'user_id' => $this->ben->id,
            'status' => 'sent',
            'sent_at' => now(),
        ]);
        StockTransfer::create([
            'from_store_id' => $this->other->id,
            'to_store_id' => $this->store->id,
            'user_id' => $this->ben->id,
            'status' => 'received',
            'sent_at' => now(),
            'received_by' => $this->anna->id,
            'received_at' => now(),
        ]);

        $this->actingAs($this->user($this->store, ['view reports']))
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.alerts', fn (Collection $alerts) => $alerts->every(fn (array $alert) => $alert['type'] !== 'transfers_to_receive')));

        $this->actingAs($this->user($this->store, ['view reports', 'transfer stock']))
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.alerts', function (Collection $alerts): bool {
                    $this->assertSame(['type' => 'transfers_to_receive', 'count' => 1], $alerts->firstWhere('type', 'transfers_to_receive'));

                    return true;
                }));
    }

    public function test_credit_alert_is_only_for_users_who_manage_credit(): void
    {
        $owing = Customer::factory()->create();
        $owing->creditEntries()->create([
            'store_id' => $this->other->id, 'user_id' => $this->anna->id, 'type' => 'sale',
            'amount_cents' => 1500, 'occurred_at' => now(),
        ]);
        $owing->creditEntries()->create([
            'store_id' => $this->other->id, 'user_id' => $this->anna->id, 'type' => 'payment',
            'amount_cents' => -500, 'occurred_at' => now(),
        ]);
        $settled = Customer::factory()->create();
        $settled->creditEntries()->create([
            'store_id' => $this->store->id, 'user_id' => $this->anna->id, 'type' => 'payment',
            'amount_cents' => -200, 'occurred_at' => now(),
        ]);

        $this->actingAs($this->user($this->store, ['view reports']))
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.alerts', fn (Collection $alerts) => $alerts->every(fn (array $alert) => $alert['type'] !== 'customer_credit')));

        $this->actingAs($this->user($this->store, ['view reports', 'manage credit']))
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('stats.alerts', function (Collection $alerts): bool {
                    $this->assertSame(
                        ['type' => 'customer_credit', 'count' => 1, 'amount_cents' => 1000, 'can_view' => false],
                        $alerts->firstWhere('type', 'customer_credit'),
                    );

                    return true;
                }));
    }
}
