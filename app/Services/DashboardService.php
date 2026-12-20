<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\RegisterOpening;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DashboardService
{
    public function __construct(private InventoryService $inventory) {}

    /**
     * Dashboard alerts the user is allowed to act on.
     *
     * @param  Collection<int, Store>  $stores
     * @param  array<int, string>  $storeIds
     * @return array<int, array<string, mixed>>
     */
    public function alerts(User $user, Collection $stores, array $storeIds): array
    {
        $alerts = [];

        if ($user->can('view inventory')) {
            $activeStoreIds = $stores->whereIn('id', $storeIds)->where('active', true)->pluck('id')->all();
            $count = $this->inventory->lowStockCount($activeStoreIds);

            if ($count > 0) {
                $alerts[] = [
                    'type' => 'low_stock',
                    'count' => $count,
                    'store_id' => count($storeIds) === 1 ? $storeIds[0] : null,
                ];
            }
        }

        $now = now();
        $openings = RegisterOpening::query()
            ->open()
            ->whereIn('store_id', $storeIds)
            ->where('opened_at', '<', $now->copy()->subHours(12))
            // Trashed too: a register or user can be deleted while its session is still open.
            ->with(['register' => fn ($query) => $query->withTrashed(), 'user' => fn ($query) => $query->withTrashed()])
            ->orderBy('opened_at')
            ->get();

        foreach ($openings as $opening) {
            $alerts[] = [
                'type' => 'register_open_long',
                'opening_id' => $opening->id,
                'register' => $opening->register->code,
                'user' => $opening->user->name,
                'hours' => (int) floor(($now->getTimestamp() - $opening->opened_at->getTimestamp()) / 3600),
                'can_close' => Gate::forUser($user)->allows('close', $opening),
            ];
        }

        if ($user->can('transfer stock')) {
            $count = StockTransfer::query()
                ->where('status', 'sent')
                ->whereIn('to_store_id', $storeIds)
                ->count();

            if ($count > 0) {
                $alerts[] = ['type' => 'transfers_to_receive', 'count' => $count];
            }
        }

        if ($user->can('manage credit')) {
            $balances = DB::table('customer_credit_entries')
                ->select('customer_id', DB::raw('SUM(amount_cents) as balance'))
                ->groupBy('customer_id')
                ->havingRaw('SUM(amount_cents) > 0')
                ->get();

            if ($balances->isNotEmpty()) {
                $alerts[] = [
                    'type' => 'customer_credit',
                    'count' => $balances->count(),
                    'amount_cents' => (int) $balances->sum('balance'),
                    'can_view' => Gate::forUser($user)->allows('viewAny', Customer::class),
                ];
            }
        }

        return $alerts;
    }
}
