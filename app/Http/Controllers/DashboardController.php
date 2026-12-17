<?php

namespace App\Http\Controllers;

use App\Models\RegisterOpening;
use App\Models\Store;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    private const DAYS = 30;

    public function __construct(private ReportService $reports, private InventoryService $inventory) {}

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

        $today = Carbon::now((string) config('app.display_timezone'))->startOfDay();
        [$fromUtc, $toUtc] = $this->reports->rangeFromInput($today->copy()->subDays(self::DAYS - 1)->toDateString(), $today->toDateString());

        $days = $this->reports->salesByDay($storeIds, $fromUtc, $toUtc)['rows'];
        $last = end($days);
        assert(is_array($last)); // the range always holds at least today
        $tickets = (int) $last['tickets'];

        $lowStock = $user->can('view inventory')
            ? $this->inventory->lowStockCount($stores->whereIn('id', $storeIds)->where('active', true)->pluck('id')->all())
            : null;

        return Inertia::render('Dashboard', [
            'stats' => [
                'today' => [
                    'total_cents' => (int) $last['total_cents'],
                    'tickets' => $tickets,
                    'average_cents' => $tickets > 0 ? (int) round((int) $last['total_cents'] / $tickets) : 0,
                    'cancelled_count' => (int) $last['cancelled_count'],
                    'cancelled_cents' => (int) $last['cancelled_cents'],
                ],
                'open_registers' => RegisterOpening::query()->where('status', 'open')->whereIn('store_id', $storeIds)->count(),
                'low_stock' => $lowStock,
                'chart' => array_map(fn (array $day) => ['date' => $day['date'], 'total_cents' => (int) $day['total_cents'], 'tickets' => (int) $day['tickets']], $days),
                'top_products' => array_map(
                    fn (array $row) => ['name' => $row['name'], 'quantity' => $row['quantity'], 'unit' => $row['unit'], 'amount_cents' => $row['amount_cents']],
                    array_slice($this->reports->salesByProduct($storeIds, $fromUtc, $toUtc)['rows'], 0, 5),
                ),
            ],
            'stores' => $stores->map(fn (Store $store) => ['id' => $store->id, 'code' => $store->code, 'name' => $store->name])->all(),
            'filters' => ['store_id' => $storeId],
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

        $own = RegisterOpening::query()->where('user_id', $user->id)->where('status', 'open')->first();

        return $own !== null && Gate::forUser($user)->allows('close', $own);
    }
}
