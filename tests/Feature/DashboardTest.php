<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductStore;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use App\Services\RegisterService;
use App\Services\SaleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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

        // Outside the 30-day window: never counted.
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
                ->where('stats.today.total_cents', 16600)
                ->where('stats.today.tickets', 2)
                ->where('stats.today.average_cents', 8300)
                ->where('stats.today.cancelled_count', 1)
                ->where('stats.today.cancelled_cents', 11600)
                ->where('stats.open_registers', 1)
                ->where('stats.low_stock', null)
                ->has('stats.chart', 30)
                ->where('stats.chart.0.date', '2026-11-17')
                ->where('stats.chart.29.date', '2026-12-16')
                ->where('stats.chart.29.total_cents', 16600)
                ->where('stats.chart.29.tickets', 2)
                ->where('stats.chart.23.date', '2026-12-10')
                ->where('stats.chart.23.total_cents', 23200)
                ->where('stats.chart.24.total_cents', 0)
                ->has('stats.top_products', 2)
                ->where('stats.top_products.0.name', 'Widget')
                ->where('stats.top_products.0.quantity', 3000)
                ->where('stats.top_products.0.unit', 'piece')
                ->where('stats.top_products.0.amount_cents', 34800)
                ->where('stats.top_products.1.name', 'Gadget')
                ->where('stats.top_products.1.amount_cents', 5000)
                ->has('stores', 1)
                ->where('filters.store_id', ''));
    }

    public function test_low_stock_is_only_for_users_who_can_view_inventory(): void
    {
        ProductStore::create(['product_id' => $this->widget->id, 'store_id' => $this->store->id, 'min_stock' => 1000]);
        ProductStore::create(['product_id' => $this->widget->id, 'store_id' => $this->other->id, 'min_stock' => 1000]);

        $this->actingAs($this->user($this->store, ['view reports', 'view inventory']))
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('stats.low_stock', 1));
    }

    public function test_foreign_store_filter_is_ignored(): void
    {
        $viewer = $this->user($this->store, ['view reports']);

        $this->actingAs($viewer)
            ->get(route('dashboard', ['store_id' => $this->other->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.store_id', '')
                ->where('stats.today.total_cents', 16600)
                ->where('stats.open_registers', 1));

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
                ->where('stats.today.total_cents', 26600)
                ->where('stats.today.tickets', 3)
                ->where('stats.open_registers', 2));

        $this->actingAs($manager)
            ->get(route('dashboard', ['store_id' => $this->other->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.store_id', $this->other->id)
                ->where('stats.today.total_cents', 10000)
                ->where('stats.open_registers', 1));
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
                ->where('stats.today.total_cents', 0)
                ->where('stats.open_registers', 0)
                ->where('stats.low_stock', 0)
                ->has('stats.top_products', 0)
                ->has('stores', 0));
    }
}
