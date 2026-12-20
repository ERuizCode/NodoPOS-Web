<?php

namespace App\Http\Controllers;

use App\Models\RegisterOpening;
use App\Models\Store;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(private ReportService $reports, private DashboardService $dashboard) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->can('view reports')) {
            return Inertia::render('Dashboard', ['stats' => null, 'shortcuts' => $this->shortcuts($user)]);
        }

        $stores = $user->accessibleStores()->orderBy('code')->get(['id', 'code', 'name', 'active']);

        // A store the user cannot access is ignored: all accessible stores are used.
        $requested = $request->query('store_id');
        $storeId = is_string($requested) && $stores->contains('id', $requested) ? $requested : '';
        $storeIds = $storeId !== '' ? [$storeId] : $stores->pluck('id')->all();

        $requestedPeriod = $request->query('period');
        $period = is_string($requestedPeriod) && in_array($requestedPeriod, ['today', '7d', '30d', 'month'], true)
            ? $requestedPeriod
            : 'today';

        $today = Carbon::now((string) config('app.display_timezone'))->startOfDay();
        $fromDay = match ($period) {
            '7d' => $today->copy()->subDays(6),
            '30d' => $today->copy()->subDays(29),
            'month' => $today->copy()->startOfMonth(),
            default => $today->copy(),
        };
        $previousDays = match ($period) {
            '7d' => [$today->copy()->subDays(13), $today->copy()->subDays(7)],
            '30d' => [$today->copy()->subDays(59), $today->copy()->subDays(30)],
            'month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()],
            default => [$today->copy()->subDay(), $today->copy()->subDay()],
        };

        [$fromUtc, $toUtc] = $this->reports->rangeFromInput($fromDay->toDateString(), $today->toDateString());
        [$previousFromUtc, $previousToUtc] = $this->reports->rangeFromInput($previousDays[0]->toDateString(), $previousDays[1]->toDateString());

        $totals = $this->reports->salesTotals($storeIds, $fromUtc, $toUtc);
        $previousTotals = $this->reports->salesTotals($storeIds, $previousFromUtc, $previousToUtc);

        $profit = $this->reports->estimatedProfit($storeIds, $fromUtc, $toUtc);
        $previousProfit = $this->reports->estimatedProfit($storeIds, $previousFromUtc, $previousToUtc);

        $average = fn (int $total, int $tickets): int => $tickets > 0 ? (int) round($total / $tickets) : 0;

        $chart = $period === 'today'
            ? ['mode' => 'hour', 'points' => $this->reports->salesByHour($storeIds, $fromUtc, $toUtc)]
            : [
                'mode' => 'day',
                'points' => array_map(
                    fn (array $day) => ['date' => $day['date'], 'total_cents' => (int) $day['total_cents'], 'tickets' => (int) $day['tickets']],
                    $this->reports->salesByDay($storeIds, $fromUtc, $toUtc)['rows'],
                ),
            ];

        return Inertia::render('Dashboard', [
            'stats' => [
                'kpis' => [
                    'total_cents' => (int) $totals['total_cents'],
                    'tickets' => (int) $totals['tickets'],
                    'average_cents' => $average((int) $totals['total_cents'], (int) $totals['tickets']),
                    'profit_cents' => $profit['profit_cents'],
                    'missing_cost_products' => $profit['missing_cost_products'],
                    'cancelled_count' => (int) $totals['cancelled_count'],
                    'cancelled_cents' => (int) $totals['cancelled_cents'],
                ],
                'previous' => [
                    'total_cents' => (int) $previousTotals['total_cents'],
                    'tickets' => (int) $previousTotals['tickets'],
                    'average_cents' => $average((int) $previousTotals['total_cents'], (int) $previousTotals['tickets']),
                    'profit_cents' => $previousProfit['profit_cents'],
                ],
                'chart' => $chart,
                'payment_methods' => $this->reports->salesByPaymentMethod($storeIds, $fromUtc, $toUtc),
                'categories' => array_slice($this->reports->salesByCategory($storeIds, $fromUtc, $toUtc), 0, 6),
                'top_products' => array_map(
                    fn (array $row) => ['name' => $row['name'], 'quantity' => $row['quantity'], 'unit' => $row['unit'], 'amount_cents' => $row['amount_cents']],
                    array_slice($this->reports->salesByProduct($storeIds, $fromUtc, $toUtc)['rows'], 0, 5),
                ),
                'alerts' => $this->dashboard->alerts($user, $stores, $storeIds),
            ],
            'stores' => $stores->map(fn (Store $store) => ['id' => $store->id, 'code' => $store->code, 'name' => $store->name])->all(),
            'filters' => ['store_id' => $storeId, 'period' => $period],
            'shortcuts' => [],
        ]);
    }

    /**
     * Keys of the sections the user can open; the page maps them to links.
     *
     * @return array<int, string>
     */
    private function shortcuts(User $user): array
    {
        return array_values(array_filter([
            $user->can('sell') ? 'pos' : null,
            $this->canUseRegister($user) ? 'register' : null,
            $user->can('sell') || $user->can('cancel sales') || $user->can('reprint receipts') || $user->can('return sales') ? 'sales' : null,
            $user->can('view inventory') ? 'inventory' : null,
            $user->can('record stock entries') ? 'purchases' : null,
        ]));
    }

    /** The register page only works for opening, or for closing the user's own open session. */
    private function canUseRegister(User $user): bool
    {
        if (Gate::forUser($user)->allows('open', RegisterOpening::class)) {
            return true;
        }

        $own = RegisterOpening::query()->openFor($user)->first();

        return $own !== null && Gate::forUser($user)->allows('close', $own);
    }
}
