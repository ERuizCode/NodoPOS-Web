<?php

namespace App\Http\Controllers;

use App\Exports\ReportExport;
use App\Models\Store;
use App\Models\User;
use App\Services\ReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ReportController extends Controller
{
    private const REPORTS = ['sales_by_day', 'by_store_cashier', 'by_product', 'closings'];

    public function __construct(private ReportService $reports) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->can('view reports'), 403);

        $report = $request->query('report');
        $report = is_string($report) && in_array($report, self::REPORTS, true) ? $report : self::REPORTS[0];

        $scope = $this->scope($request, $report);

        return Inertia::render('reports/Index', [
            'report' => $report,
            'filters' => ['report' => $report, 'from' => $scope['fromDate'], 'to' => $scope['toDate'], 'store_id' => $scope['storeId']],
            'stores' => $scope['stores']->map(fn (Store $store) => ['id' => $store->id, 'code' => $store->code, 'name' => $store->name])->all(),
            'data' => $scope['data'],
            'canExport' => $user->can('export reports'),
        ]);
    }

    public function export(Request $request, string $report): SymfonyResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->can('view reports') && $user->can('export reports'), 403);
        abort_unless(in_array($report, self::REPORTS, true), 404);

        $format = $request->query('format');
        abort_unless(in_array($format, ['xlsx', 'pdf'], true), 404);

        $scope = $this->scope($request, $report);
        $name = "{$report}-{$scope['fromDate']}_{$scope['toDate']}.{$format}";

        if ($format === 'xlsx') {
            [$headings, $rows] = $this->spreadsheet($report, $scope['data']);

            return Excel::download(new ReportExport($headings, $rows), $name);
        }

        $store = $scope['stores']->firstWhere('id', $scope['storeId']);

        return Pdf::loadView("reports.{$report}", [
            'title' => __("reports.{$report}"),
            'data' => $scope['data'],
            'storeLabel' => $store ? $store->label : __('reports.all_stores'),
            'from' => $scope['fromDate'],
            'to' => $scope['toDate'],
            'generatedAt' => Carbon::now((string) config('app.display_timezone'))->format('Y-m-d H:i'),
            'userName' => $user->name,
        ])
            ->setPaper('letter', in_array($report, ['by_store_cashier', 'closings'], true) ? 'landscape' : 'portrait')
            ->download($name);
    }

    /**
     * Filters and store scope shared by the page and the exports so they can never diverge.
     *
     * @return array{stores: Collection<int, Store>, storeId: string, fromDate: string, toDate: string, data: array{rows: array<int, array<string, int|string|null>>, totals: array<string, int>}}
     */
    private function scope(Request $request, string $report): array
    {
        /** @var User $user */
        $user = $request->user();

        $stores = $user->accessibleStores()->orderBy('code')->get(['id', 'code', 'name']);

        $from = $request->query('from');
        $to = $request->query('to');
        [$fromUtc, $toUtc, $fromDate, $toDate] = $this->reports->rangeFromInput(
            is_string($from) ? $from : null,
            is_string($to) ? $to : null,
        );

        // A store the user cannot access is ignored: all accessible stores are used.
        $requested = $request->query('store_id');
        $storeId = is_string($requested) && $stores->contains('id', $requested) ? $requested : '';
        $storeIds = $storeId !== '' ? [$storeId] : $stores->pluck('id')->all();

        $data = match ($report) {
            'by_store_cashier' => $this->reports->salesByStoreAndCashier($storeIds, $fromUtc, $toUtc),
            'by_product' => $this->reports->salesByProduct($storeIds, $fromUtc, $toUtc),
            'closings' => $this->reports->registerClosings($storeIds, $fromUtc, $toUtc),
            default => $this->activeDays($this->reports->salesByDay($storeIds, $fromUtc, $toUtc)),
        };

        return compact('stores', 'storeId', 'fromDate', 'toDate', 'data');
    }

    /**
     * Headings and plain rows (money and quantities as decimals so Excel can sum them); the last row is the totals.
     *
     * @param  array{rows: array<int, array<string, int|string|null>>, totals: array<string, int>}  $data
     * @return array{0: array<int, string>, 1: array<int, array<int, int|float|string|null>>}
     */
    private function spreadsheet(string $report, array $data): array
    {
        $t = $data['totals'];
        $label = __('reports.totals');
        $m = fn (int|string|null $cents): float => (int) $cents / 100;
        $zone = (string) config('app.display_timezone');

        [$keys, $map, $totals] = match ($report) {
            'by_store_cashier' => [
                ['store', 'cashier', 'tickets', 'total', 'average', 'cash', 'card', 'transfer', 'credit', 'returns_amount'],
                fn (array $r) => ["{$r['store_code']} - {$r['store_name']}", $r['cashier'], $r['tickets'], $m($r['total_cents']), $m($r['average_cents']), $m($r['cash_cents']), $m($r['card_cents']), $m($r['transfer_cents']), $m($r['credit_cents']), $m($r['returns_cents'])],
                [$label, '', $t['tickets'], $m($t['total_cents']), $m($t['average_cents']), $m($t['cash_cents']), $m($t['card_cents']), $m($t['transfer_cents']), $m($t['credit_cents']), $m($t['returns_cents'])],
            ],
            'by_product' => [
                ['product', 'quantity', 'unit', 'amount', 'share'],
                fn (array $r) => [$r['name'], (int) $r['quantity'] / 1000, $r['unit'] ? __('units.'.$r['unit']) : '', $m($r['amount_cents']), (int) $r['share_bp'] / 100],
                [$label, '', '', $m($t['amount_cents']), $t['share_bp'] / 100],
            ],
            'closings' => [
                ['closed_at', 'register', 'cashier', 'opening_float', 'expected', 'counted', 'difference', 'sales_total', 'cash', 'card', 'transfer', 'cash_in', 'cash_out', 'refunds', 'credit_payments', 'notes'],
                fn (array $r) => [Carbon::parse((string) $r['closed_at'])->timezone($zone)->format('Y-m-d H:i'), "{$r['store_code']} / {$r['register_code']}", $r['cashier'], $m($r['opening_float_cents']), $m($r['expected_cash_cents']), $m($r['counted_cash_cents']), $m($r['difference_cents']), $m($r['sales_total_cents']), $m($r['cash_total_cents']), $m($r['card_total_cents']), $m($r['transfer_total_cents']), $m($r['cash_in_cents']), $m($r['cash_out_cents']), $m($r['refunds_cents']), $m($r['credit_payments_cents']), $r['notes']],
                [$label, '', '', $m($t['opening_float_cents']), $m($t['expected_cash_cents']), $m($t['counted_cash_cents']), $m($t['difference_cents']), $m($t['sales_total_cents']), $m($t['cash_total_cents']), $m($t['card_total_cents']), $m($t['transfer_total_cents']), $m($t['cash_in_cents']), $m($t['cash_out_cents']), $m($t['refunds_cents']), $m($t['credit_payments_cents']), ''],
            ],
            default => [
                ['date', 'tickets', 'subtotal', 'discount', 'tax', 'total', 'cancelled', 'cancelled_amount', 'returns_count', 'returns_amount', 'net'],
                fn (array $r) => [$r['date'], $r['tickets'], $m($r['subtotal_cents']), $m($r['discount_cents']), $m($r['tax_cents']), $m($r['total_cents']), $r['cancelled_count'], $m($r['cancelled_cents']), $r['returns_count'], $m($r['returns_cents']), $m($r['net_cents'])],
                [$label, $t['tickets'], $m($t['subtotal_cents']), $m($t['discount_cents']), $m($t['tax_cents']), $m($t['total_cents']), $t['cancelled_count'], $m($t['cancelled_cents']), $t['returns_count'], $m($t['returns_cents']), $m($t['net_cents'])],
            ],
        };

        $rows = array_map($map, $data['rows']);
        $rows[] = $totals;

        // Oldest first for the daily report (the page lists newest first).
        if ($report === 'sales_by_day') {
            $rows = [...array_reverse(array_slice($rows, 0, -1)), $totals];
        }

        $headings = array_map(fn (string $key) => __("reports.{$key}"), $keys);

        if ($report === 'by_product') {
            $headings[2] = __('reports.unit');
        }

        return [$headings, $rows];
    }

    /**
     * The service keeps zero days (continuous series); the page lists only days with activity, newest first.
     *
     * @param  array{rows: array<int, array<string, int|string>>, totals: array<string, int>}  $report
     * @return array{rows: array<int, array<string, int|string>>, totals: array<string, int>}
     */
    private function activeDays(array $report): array
    {
        $rows = array_filter($report['rows'], fn (array $row) => $row['tickets'] > 0 || $row['cancelled_count'] > 0 || $row['returns_count'] > 0);

        return ['rows' => array_reverse(array_values($rows)), 'totals' => $report['totals']];
    }
}
