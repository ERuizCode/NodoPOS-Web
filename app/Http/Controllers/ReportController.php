<?php

namespace App\Http\Controllers;

use App\Models\Store;
use App\Models\User;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    private const REPORTS = ['sales_by_day', 'by_store_cashier', 'by_product', 'closings'];

    public function __construct(private ReportService $reports) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->can('view reports'), 403);

        $stores = $user->accessibleStores()->orderBy('code')->get(['id', 'code', 'name']);

        $report = $request->query('report');
        $report = is_string($report) && in_array($report, self::REPORTS, true) ? $report : self::REPORTS[0];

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

        return Inertia::render('reports/Index', [
            'report' => $report,
            'filters' => ['report' => $report, 'from' => $fromDate, 'to' => $toDate, 'store_id' => $storeId],
            'stores' => $stores->map(fn (Store $store) => ['id' => $store->id, 'code' => $store->code, 'name' => $store->name])->all(),
            'data' => $data,
            'canExport' => $user->can('export reports'),
        ]);
    }

    /**
     * The service keeps zero days (continuous series); the page lists only days with activity, newest first.
     *
     * @param  array{rows: array<int, array<string, int|string>>, totals: array<string, int>}  $report
     * @return array{rows: array<int, array<string, int|string>>, totals: array<string, int>}
     */
    private function activeDays(array $report): array
    {
        $rows = array_filter($report['rows'], fn (array $row) => $row['tickets'] > 0 || $row['cancelled_count'] > 0);

        return ['rows' => array_reverse(array_values($rows)), 'totals' => $report['totals']];
    }
}
