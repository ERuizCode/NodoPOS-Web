<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use App\Services\CashMovementService;
use App\Services\RegisterService;
use App\Services\ReportService;
use App\Services\SaleReturnService;
use App\Services\SaleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private Store $other;

    private Register $register;

    private Register $otherRegister;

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
        $this->register = Register::factory()->create(['store_id' => $this->store->id, 'code' => 'C01']);
        $this->otherRegister = Register::factory()->create(['store_id' => $this->other->id, 'code' => 'C02']);
        $this->anna = $this->cashier('Anna', $this->store);
        $this->ben = $this->cashier('Ben', $this->other);
        $this->widget = Product::factory()->create(['name' => 'Widget', 'unit' => 'piece', 'price_cents' => 11600, 'tax_rate' => 1600]);
        $this->gadget = Product::factory()->create(['name' => 'Gadget', 'unit' => 'kg', 'price_cents' => 5000, 'tax_rate' => 0]);
    }

    private function cashier(string $name, Store $store): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->givePermissionTo(['sell', 'cancel sales', 'open register', 'close register']);
        $user->assignStores([$store->id]);

        return $user;
    }

    /** @param  array<int, string>  $permissions */
    private function viewer(array $permissions, ?Store $store = null): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);
        $user->assignStores([($store ?? $this->store)->id]);

        return $user;
    }

    /** @param  array<int, array{method: string, amount: int}>  $payments */
    private function sell(User $user, RegisterOpening $opening, Product $product, int $quantity, array $payments, ?int $percent = null): Sale
    {
        return app(SaleService::class)->sell(
            $user,
            $opening,
            [['product_id' => $product->id, 'quantity' => $quantity, 'discount_type' => $percent ? 'percent' : null, 'discount_value' => $percent ?? 0]],
            array_map(fn (array $payment) => $payment + ['tendered' => null, 'reference' => null], $payments),
            null,
        );
    }

    /** Anna sells on 2026-12-10 and 2026-12-12, Ben on 2026-12-10; Anna closes on the 12th. */
    private function scenario(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 18:00:00', 'UTC'));
        $annaOpening = app(RegisterService::class)->open($this->anna, $this->register, 5000);
        $benOpening = app(RegisterService::class)->open($this->ben, $this->otherRegister, 0);

        // 23200 gross - 2320 discount = 20880, tax 2880.
        $this->sell($this->anna, $annaOpening, $this->widget, 2000, [['method' => 'card', 'amount' => 10000], ['method' => 'cash', 'amount' => 10880]], 1000);
        $this->sell($this->anna, $annaOpening, $this->gadget, 1500, [['method' => 'cash', 'amount' => 7500]]);
        $cancelled = $this->sell($this->anna, $annaOpening, $this->widget, 1000, [['method' => 'cash', 'amount' => 11600]]);
        app(SaleService::class)->cancel($this->anna, $cancelled, 'mistake');
        $this->sell($this->ben, $benOpening, $this->gadget, 2000, [['method' => 'cash', 'amount' => 10000]]);

        $this->travelTo(Carbon::parse('2026-12-12 18:00:00', 'UTC'));
        $this->sell($this->anna, $annaOpening, $this->gadget, 1000, [['method' => 'card', 'amount' => 5000]]);
        app(RegisterService::class)->close($this->anna, $annaOpening, 23000, 'short');
    }

    private function range(string $from, string $to): array
    {
        [$fromUtc, $toUtc] = app(ReportService::class)->rangeFromInput($from, $to);

        return [$fromUtc, $toUtc];
    }

    private function stores(): array
    {
        return [$this->store->id, $this->other->id];
    }

    public function test_guest_is_redirected_and_permission_is_required(): void
    {
        $this->get(route('reports.index'))->assertRedirect(route('login'));

        $this->actingAs($this->viewer(['sell']))->get(route('reports.index'))->assertForbidden();

        $this->actingAs($this->viewer(['view reports']))
            ->get(route('reports.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('reports/Index')
                ->where('report', 'sales_by_day')
                ->where('canExport', false));
    }

    public function test_sales_by_day_has_exact_numbers_and_continuous_days(): void
    {
        $this->scenario();

        $report = app(ReportService::class)->salesByDay([$this->store->id], ...$this->range('2026-12-09', '2026-12-12'));

        $this->assertSame(['2026-12-09', '2026-12-10', '2026-12-11', '2026-12-12'], array_column($report['rows'], 'date'));
        $this->assertSame([
            'date' => '2026-12-10', 'tickets' => 2, 'subtotal_cents' => 30700, 'discount_cents' => 2320,
            'tax_cents' => 2880, 'total_cents' => 28380, 'cancelled_count' => 1, 'cancelled_cents' => 11600,
            'returns_count' => 0, 'returns_cents' => 0, 'net_cents' => 28380,
        ], $report['rows'][1]);
        $this->assertSame(0, $report['rows'][0]['tickets']);
        $this->assertSame(0, $report['rows'][2]['total_cents']);
        $this->assertSame(1, $report['rows'][3]['tickets']);
        $this->assertSame(5000, $report['rows'][3]['total_cents']);
        $this->assertSame(3, $report['totals']['tickets']);
        $this->assertSame(33380, $report['totals']['total_cents']);
        $this->assertSame(1, $report['totals']['cancelled_count']);
    }

    public function test_page_lists_only_active_days_newest_first(): void
    {
        $this->scenario();

        $this->actingAs($this->viewer(['view reports']))
            ->get(route('reports.index', ['from' => '2026-12-09', 'to' => '2026-12-12']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('data.rows', 2)
                ->where('data.rows.0.date', '2026-12-12')
                ->where('data.rows.1.date', '2026-12-10')
                ->where('data.totals.tickets', 3));

        $this->actingAs($this->viewer(['view reports']))
            ->get(route('reports.index', ['from' => '2026-12-01', 'to' => '2026-12-02']))
            ->assertInertia(fn (Assert $page) => $page->has('data.rows', 0));
    }

    public function test_sales_are_bucketed_by_display_timezone_day(): void
    {
        // 00:40 UTC on the 17th is 18:40 on the 16th in America/Mexico_City.
        $this->travelTo(Carbon::parse('2026-12-17 00:40:00', 'UTC'));
        $opening = app(RegisterService::class)->open($this->anna, $this->register, 0);
        $this->sell($this->anna, $opening, $this->gadget, 1000, [['method' => 'cash', 'amount' => 5000]]);

        $report = app(ReportService::class)->salesByDay([$this->store->id], ...$this->range('2026-12-16', '2026-12-17'));

        $this->assertSame(1, $report['rows'][0]['tickets']);
        $this->assertSame('2026-12-16', $report['rows'][0]['date']);
        $this->assertSame(0, $report['rows'][1]['tickets']);
    }

    public function test_by_store_cashier_splits_payments_and_respects_store_scope(): void
    {
        $this->scenario();

        $report = app(ReportService::class)->salesByStoreAndCashier($this->stores(), ...$this->range('2026-12-01', '2026-12-31'));

        $this->assertCount(2, $report['rows']);
        $this->assertSame([
            'store_code' => 'T01', 'store_name' => 'Main', 'cashier' => 'Anna', 'tickets' => 3, 'total_cents' => 33380,
            'average_cents' => 11127, 'cash_cents' => 18380, 'card_cents' => 15000, 'transfer_cents' => 0, 'credit_cents' => 0, 'returns_cents' => 0,
        ], $report['rows'][0]);
        $this->assertSame('Ben', $report['rows'][1]['cashier']);
        $this->assertSame(10000, $report['rows'][1]['cash_cents']);
        $this->assertSame(43380, $report['totals']['total_cents']);
        $this->assertSame(4, $report['totals']['tickets']);

        $viewer = $this->viewer(['view reports'], $this->store);
        $query = ['report' => 'by_store_cashier', 'from' => '2026-12-01', 'to' => '2026-12-31'];

        foreach ([$this->store->id, $this->other->id] as $storeId) {
            $this->actingAs($viewer)
                ->get(route('reports.index', $query + ['store_id' => $storeId]))
                ->assertInertia(fn (Assert $page) => $page
                    ->where('filters.store_id', $storeId === $this->store->id ? $storeId : '')
                    ->has('stores', 1)
                    ->has('data.rows', 1)
                    ->where('data.rows.0.cashier', 'Anna'));
        }
    }

    public function test_by_product_orders_by_amount_and_shares_add_up(): void
    {
        $this->scenario();

        $report = app(ReportService::class)->salesByProduct($this->stores(), ...$this->range('2026-12-01', '2026-12-31'));

        // Gadget: 7500 + 10000 + 5000 = 22500; Widget: 20880.
        $this->assertSame(['Gadget', 'Widget'], array_column($report['rows'], 'name'));
        $this->assertSame(4500, $report['rows'][0]['quantity']);
        $this->assertSame('kg', $report['rows'][0]['unit']);
        $this->assertSame(22500, $report['rows'][0]['amount_cents']);
        $this->assertSame(2000, $report['rows'][1]['quantity']);
        $this->assertSame(20880, $report['rows'][1]['amount_cents']);
        $this->assertSame(5187, $report['rows'][0]['share_bp']);
        $this->assertSame(4813, $report['rows'][1]['share_bp']);
        $this->assertEqualsWithDelta(10000, $report['totals']['share_bp'], 2);
        $this->assertSame(43380, $report['totals']['amount_cents']);
    }

    public function test_closings_report_shows_expected_counted_and_difference(): void
    {
        $this->scenario();

        $report = app(ReportService::class)->registerClosings($this->stores(), ...$this->range('2026-12-01', '2026-12-31'));

        $this->assertCount(1, $report['rows']);
        $row = $report['rows'][0];
        $this->assertSame('T01', $row['store_code']);
        $this->assertSame('C01', $row['register_code']);
        $this->assertSame('Anna', $row['cashier']);
        $this->assertSame(5000, $row['opening_float_cents']);
        $this->assertSame(23380, $row['expected_cash_cents']);
        $this->assertSame(23000, $row['counted_cash_cents']);
        $this->assertSame(-380, $row['difference_cents']);
        $this->assertSame(33380, $row['sales_total_cents']);
        $this->assertSame(18380, $row['cash_total_cents']);
        $this->assertSame(15000, $row['card_total_cents']);
        $this->assertSame(0, $row['cash_in_cents']);
        $this->assertSame(0, $row['cash_out_cents']);
        $this->assertSame(0, $row['refunds_cents']);
        $this->assertSame('short', $row['notes']);
        $this->assertSame(-380, $report['totals']['difference_cents']);

        $empty = app(ReportService::class)->registerClosings($this->stores(), ...$this->range('2026-12-01', '2026-12-11'));
        $this->assertSame([], $empty['rows']);
    }

    public function test_returns_are_subtracted_from_net_product_cashier_and_closings_reports(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 18:00:00', 'UTC'));
        $opening = app(RegisterService::class)->open($this->anna, $this->register, 0);
        // 23200 total, widget tax included.
        $sale = $this->sell($this->anna, $opening, $this->widget, 2000, [['method' => 'cash', 'amount' => 23200]]);

        $this->travelTo(Carbon::parse('2026-12-11 18:00:00', 'UTC'));
        app(SaleReturnService::class)->return($this->anna, $sale, [
            ['sale_item_id' => $sale->items->firstOrFail()->id, 'quantity' => 1000],
        ], 'damaged');
        foreach ([['in', 5000], ['out', 2000]] as [$type, $amount]) {
            app(CashMovementService::class)->record($this->anna, $opening, $type, $amount, 'test');
        }
        app(RegisterService::class)->close($this->anna, $opening, 14600, 'ok');

        $byDay = app(ReportService::class)->salesByDay([$this->store->id], ...$this->range('2026-12-10', '2026-12-11'));
        $this->assertSame(23200, $byDay['rows'][0]['net_cents']);
        $this->assertSame(0, $byDay['rows'][0]['returns_count']);
        $this->assertSame(0, $byDay['rows'][1]['tickets']);
        $this->assertSame(1, $byDay['rows'][1]['returns_count']);
        $this->assertSame(11600, $byDay['rows'][1]['returns_cents']);
        $this->assertSame(-11600, $byDay['rows'][1]['net_cents']);
        $this->assertSame(1, $byDay['totals']['returns_count']);
        $this->assertSame(11600, $byDay['totals']['returns_cents']);
        $this->assertSame(11600, $byDay['totals']['net_cents']);

        $byProduct = app(ReportService::class)->salesByProduct([$this->store->id], ...$this->range('2026-12-10', '2026-12-11'));
        $this->assertSame(1000, $byProduct['rows'][0]['quantity']);
        $this->assertSame(11600, $byProduct['rows'][0]['amount_cents']);
        $this->assertSame(10000, $byProduct['rows'][0]['share_bp']);
        $this->assertSame(11600, $byProduct['totals']['amount_cents']);

        $byCashier = app(ReportService::class)->salesByStoreAndCashier([$this->store->id], ...$this->range('2026-12-10', '2026-12-11'));
        $this->assertSame(11600, $byCashier['rows'][0]['returns_cents']);
        $this->assertSame(11600, $byCashier['totals']['returns_cents']);

        $closings = app(ReportService::class)->registerClosings([$this->store->id], ...$this->range('2026-12-10', '2026-12-11'));
        $this->assertSame(5000, $closings['rows'][0]['cash_in_cents']);
        $this->assertSame(2000, $closings['rows'][0]['cash_out_cents']);
        $this->assertSame(11600, $closings['rows'][0]['refunds_cents']);
        $this->assertSame(14600, $closings['rows'][0]['expected_cash_cents']);

        // The page keeps a day that only has returns.
        $this->actingAs($this->viewer(['view reports']))
            ->get(route('reports.index', ['from' => '2026-12-10', 'to' => '2026-12-11']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('data.rows', 2)
                ->where('data.rows.0.date', '2026-12-11')
                ->where('data.rows.0.returns_count', 1));
    }

    public function test_range_defaults_swaps_and_caps(): void
    {
        $service = app(ReportService::class);
        $this->travelTo(Carbon::parse('2026-12-16 18:00:00', 'UTC'));

        $defaults = $service->rangeFromInput(null, null);
        $this->assertSame(['2026-12-01', '2026-12-16'], [$defaults[2], $defaults[3]]);
        $this->assertSame('2026-12-01 06:00:00', $defaults[0]->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-17 05:59:59', $defaults[1]->format('Y-m-d H:i:s'));

        $invalid = $service->rangeFromInput('abc', '2026-02-30');
        $this->assertSame(['2026-12-01', '2026-12-16'], [$invalid[2], $invalid[3]]);

        $swapped = $service->rangeFromInput('2026-12-10', '2026-12-05');
        $this->assertSame(['2026-12-05', '2026-12-10'], [$swapped[2], $swapped[3]]);

        $capped = $service->rangeFromInput('2024-01-01', '2026-12-16');
        $this->assertSame(['2025-12-16', '2026-12-16'], [$capped[2], $capped[3]]);

        $exact = $service->rangeFromInput('2025-12-16', '2026-12-16');
        $this->assertSame('2025-12-16', $exact[2]);
    }
}
