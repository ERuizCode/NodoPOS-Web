<?php

namespace Tests\Feature;

use App\Exports\ReportExport;
use App\Models\Product;
use App\Models\Register;
use App\Models\Store;
use App\Models\User;
use App\Services\RegisterService;
use App\Services\SaleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private Store $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->store = Store::factory()->create(['code' => 'T01', 'name' => 'Main']);
        $this->other = Store::factory()->create(['code' => 'T02', 'name' => 'Branch']);
        $widget = Product::factory()->create(['name' => 'Widget', 'unit' => 'piece', 'price_cents' => 11600, 'tax_rate' => 1600]);

        // The foreign store sells double so any leak changes the numbers.
        foreach ([[$this->store, 'C01', 'Anna', 1500, 17400], [$this->other, 'C02', 'Ben', 3000, 34800]] as [$store, $code, $name, $quantity, $amount]) {
            $register = Register::factory()->create(['store_id' => $store->id, 'code' => $code]);
            $cashier = User::factory()->create(['name' => $name]);
            $cashier->givePermissionTo(['sell', 'open register', 'close register']);
            $cashier->assignStores([$store->id]);

            $this->travelTo(Carbon::parse('2026-12-10 18:00:00', 'UTC'));
            $opening = app(RegisterService::class)->open($cashier, $register, 1000);
            app(SaleService::class)->sell(
                $cashier,
                $opening,
                [['product_id' => $widget->id, 'quantity' => $quantity, 'discount_type' => null, 'discount_value' => 0]],
                [['method' => 'cash', 'amount' => $amount, 'tendered' => null, 'reference' => null]],
                null,
            );
            app(RegisterService::class)->close($cashier, $opening, 1000 + $amount, 'ok');
        }
    }

    /** @param  array<int, string>  $permissions */
    private function user(array $permissions, ?Store $store = null): User
    {
        $user = User::factory()->create(['name' => 'Viewer']);
        $user->givePermissionTo($permissions);
        $user->assignStores([($store ?? $this->store)->id]);

        return $user;
    }

    private function exporter(): User
    {
        return $this->user(['view reports', 'export reports']);
    }

    private function url(string $report, array $query = []): string
    {
        return route('reports.export', array_merge(['format' => 'xlsx', 'from' => '2026-12-01', 'to' => '2026-12-31'], $query, ['report' => $report]));
    }

    public function test_access_and_validation(): void
    {
        $this->get($this->url('sales_by_day'))->assertRedirect(route('login'));

        $this->actingAs($this->user(['view reports']))->get($this->url('sales_by_day'))->assertForbidden();
        $this->actingAs($this->user(['export reports']))->get($this->url('sales_by_day'))->assertForbidden();

        $this->actingAs($this->exporter())->get($this->url('nope'))->assertNotFound();
        $this->actingAs($this->exporter())->get($this->url('sales_by_day', ['format' => 'csv']))->assertNotFound();
    }

    /** @param  array<int, array<int, mixed>>  $expected */
    private function assertRows(string $report, array $expected, User $user, array $query = []): void
    {
        Excel::fake();

        $this->actingAs($user)->get($this->url($report, $query))->assertOk();

        Excel::assertDownloaded("{$report}-2026-12-01_2026-12-31.xlsx", fn (ReportExport $export) => $export->array() == json_decode(str_replace('@totals', __('reports.totals'), (string) json_encode($expected)), true));
    }

    private function both(): User
    {
        $user = $this->exporter();
        $user->assignStores([$this->store->id, $this->other->id]);

        return $user;
    }

    public function test_xlsx_rows_are_decimals_with_totals_and_scoped_to_accessible_stores(): void
    {
        $totals = '@totals';
        $own = [['2026-12-10', 1, 174, 0, 24, 174, 0, 0, 0, 0, 174], [$totals, 1, 174, 0, 24, 174, 0, 0, 0, 0, 174]];
        $foreign = [['2026-12-10', 1, 348, 0, 48, 348, 0, 0, 0, 0, 348], [$totals, 1, 348, 0, 48, 348, 0, 0, 0, 0, 348]];
        $all = [['2026-12-10', 2, 522, 0, 72, 522, 0, 0, 0, 0, 522], [$totals, 2, 522, 0, 72, 522, 0, 0, 0, 0, 522]];

        // A foreign store id is ignored: only the user's store is exported.
        $this->assertRows('sales_by_day', $own, $this->exporter(), ['store_id' => $this->other->id]);
        $this->assertRows('sales_by_day', $own, $this->exporter());
        // A user with both stores: filter by one, or all.
        $this->assertRows('sales_by_day', $foreign, $this->both(), ['store_id' => $this->other->id]);
        $this->assertRows('sales_by_day', $own, $this->both(), ['store_id' => $this->store->id]);
        $this->assertRows('sales_by_day', $all, $this->both());
    }

    public function test_sales_by_day_skips_zero_days_and_goes_oldest_first(): void
    {
        $cashier = User::factory()->create();
        $cashier->givePermissionTo(['sell', 'open register', 'close register']);
        $cashier->assignStores([$this->store->id]);
        $widget = Product::query()->where('name', 'Widget')->firstOrFail();

        $this->travelTo(Carbon::parse('2026-12-12 18:00:00', 'UTC'));
        $opening = app(RegisterService::class)->open($cashier, Register::factory()->create(['store_id' => $this->store->id, 'code' => 'C09']), 0);
        app(SaleService::class)->sell($cashier, $opening, [['product_id' => $widget->id, 'quantity' => 1000, 'discount_type' => null, 'discount_value' => 0]], [['method' => 'cash', 'amount' => 11600, 'tendered' => null, 'reference' => null]], null);

        $this->assertRows('sales_by_day', [
            ['2026-12-10', 1, 174, 0, 24, 174, 0, 0, 0, 0, 174],
            ['2026-12-12', 1, 116, 0, 16, 116, 0, 0, 0, 0, 116],
            ['@totals', 2, 290, 0, 40, 290, 0, 0, 0, 0, 290],
        ], $this->exporter());
    }

    public function test_closings_and_store_cashier_xlsx(): void
    {
        $totals = '@totals';

        // 18:00 UTC is 12:00 in the display timezone.
        $this->assertRows('closings', [
            ['2026-12-10 12:00', 'T01 / C01', 'Anna', 10, 184, 184, 0, 174, 174, 0, 0, 0, 0, 0, 0, 'ok'],
            [$totals, '', '', 10, 184, 184, 0, 174, 174, 0, 0, 0, 0, 0, 0, ''],
        ], $this->exporter());

        $this->assertRows('by_store_cashier', [
            ['T01 - Main', 'Anna', 1, 174, 174, 174, 0, 0, 0, 0],
            [$totals, '', 1, 174, 174, 174, 0, 0, 0, 0],
        ], $this->exporter());
    }

    public function test_formulas_are_written_as_text_and_headings_follow_the_locale(): void
    {
        $cell = (new Spreadsheet)->getActiveSheet()->getCell('A1');
        (new ReportExport([], []))->bindValue($cell, '=1+1');
        $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());

        $user = $this->exporter();
        $user->update(['locale' => 'es']);
        Excel::fake();

        $this->actingAs($user)->get($this->url('sales_by_day'))->assertOk();

        Excel::assertDownloaded('sales_by_day-2026-12-01_2026-12-31.xlsx', fn (ReportExport $export) => $export->headings()[0] === 'Fecha');
    }

    public function test_by_product_xlsx_has_unit_column_and_decimal_quantity(): void
    {
        Excel::fake();

        $this->actingAs($this->exporter())->get($this->url('by_product'))->assertOk();

        Excel::assertDownloaded('by_product-2026-12-01_2026-12-31.xlsx', function (ReportExport $export) {
            $rows = $export->array();

            return $export->headings()[2] === __('reports.unit')
                && $rows[0] == ['Widget', 1.5, __('units.piece'), 174.0, 100.0]
                && $rows[1] == [__('reports.totals'), '', '', 174.0, 100.0];
        });
    }

    public function test_pdf_returns_application_pdf(): void
    {
        foreach (['sales_by_day', 'by_store_cashier', 'by_product', 'closings'] as $report) {
            $response = $this->actingAs($this->exporter())->get($this->url($report, ['format' => 'pdf']));

            $response->assertOk();
            $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
            $this->assertStringContainsString("{$report}-2026-12-01_2026-12-31.pdf", (string) $response->headers->get('Content-Disposition'));
        }
    }

    public function test_pdf_views_render_totals_and_store_label_in_the_locale(): void
    {
        app()->setLocale('en');

        $data = [
            'rows' => [['date' => '2026-12-10', 'tickets' => 1, 'subtotal_cents' => 12345, 'discount_cents' => 0, 'tax_cents' => 0, 'total_cents' => 12345, 'cancelled_count' => 0, 'cancelled_cents' => 0, 'returns_count' => 0, 'returns_cents' => 0, 'net_cents' => 12345]],
            'totals' => ['tickets' => 1, 'subtotal_cents' => 12345, 'discount_cents' => 0, 'tax_cents' => 0, 'total_cents' => 12345, 'cancelled_count' => 0, 'cancelled_cents' => 0, 'returns_count' => 0, 'returns_cents' => 0, 'net_cents' => 12345],
        ];
        $base = ['title' => 'T', 'from' => '2026-12-01', 'to' => '2026-12-31', 'generatedAt' => '2026-12-31 10:00', 'userName' => 'Viewer'];

        $html = view('reports.sales_by_day', $base + ['data' => $data, 'storeLabel' => __('reports.all_stores')])->render();
        $this->assertStringContainsString('$123.45', $html);
        $this->assertStringContainsString('Totals', $html);
        $this->assertStringContainsString('All stores', $html);

        $html = view('reports.sales_by_day', $base + ['data' => $data, 'storeLabel' => 'T01 - <b>Main</b>'])->render();
        $this->assertStringContainsString('T01 - &lt;b&gt;Main&lt;/b&gt;', $html);

        $html = view('reports.by_product', $base + ['storeLabel' => 'X', 'data' => [
            'rows' => [['name' => 'Widget', 'unit' => 'kg', 'quantity' => 1500, 'amount_cents' => 5000, 'share_bp' => 10000]],
            'totals' => ['amount_cents' => 5000, 'share_bp' => 10000],
        ]])->render();
        $this->assertStringContainsString('1.5 Kilogram', $html);
        $this->assertStringContainsString('100.00%', $html);
    }
}
