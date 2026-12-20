<?php

namespace App\Services;

use App\Models\Product;
use App\Support\Dates;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-only reports. Every method returns plain arrays (rows + totals) so the web page and the exports can share them.
 */
class ReportService
{
    public const MAX_DAYS = 366;

    /**
     * Resolves the requested days (display timezone) into a UTC range. Defaults: first day of the month .. today.
     *
     * @return array{0: Carbon, 1: Carbon, 2: string, 3: string} fromUtc, toUtc, fromDate, toDate
     */
    public function rangeFromInput(?string $from, ?string $to): array
    {
        $timezone = (string) config('app.display_timezone');
        $today = Carbon::now($timezone)->startOfDay();

        $fromDay = Dates::parseDay($from, $timezone) ?? $today->copy()->startOfMonth();
        $toDay = Dates::parseDay($to, $timezone) ?? $today;

        if ($toDay->lt($fromDay)) {
            [$fromDay, $toDay] = [$toDay, $fromDay];
        }

        if ($fromDay->diffInDays($toDay) >= self::MAX_DAYS) {
            $fromDay = $toDay->copy()->subDays(self::MAX_DAYS - 1);
        }

        return [
            $fromDay->copy()->startOfDay()->utc(),
            $toDay->copy()->endOfDay()->utc(),
            $fromDay->toDateString(),
            $toDay->toDateString(),
        ];
    }

    /**
     * @param  Collection<int, string>|array<int, string>  $storeIds
     * @return array{rows: array<int, array<string, int|string>>, totals: array<string, int>}
     */
    public function salesByDay(Collection|array $storeIds, CarbonInterface $fromUtc, CarbonInterface $toUtc): array
    {
        $timezone = (string) config('app.display_timezone');
        $blank = [
            'tickets' => 0, 'subtotal_cents' => 0, 'discount_cents' => 0, 'tax_cents' => 0,
            'total_cents' => 0, 'cancelled_count' => 0, 'cancelled_cents' => 0,
            'returns_count' => 0, 'returns_cents' => 0, 'net_cents' => 0,
        ];

        $rows = [];
        $day = Carbon::instance($fromUtc)->timezone($timezone)->startOfDay();
        $last = Carbon::instance($toUtc)->timezone($timezone)->startOfDay();

        while ($day->lte($last)) {
            $rows[$day->toDateString()] = ['date' => $day->toDateString()] + $blank;
            $day = $day->copy()->addDay();
        }

        // shortcut: buckets in PHP, fine for months of data; move to a daily summary table if ranges get large
        $sales = DB::table('sales')
            ->whereIn('store_id', $this->ids($storeIds))
            ->whereBetween('sold_at', [$fromUtc, $toUtc])
            ->whereIn('status', ['completed', 'cancelled'])
            ->get(['sold_at', 'status', 'subtotal_cents', 'discount_cents', 'tax_cents', 'total_cents']);

        foreach ($sales as $sale) {
            $key = Carbon::parse($sale->sold_at, 'UTC')->timezone($timezone)->format('Y-m-d');

            if (! isset($rows[$key])) {
                continue;
            }

            if ($sale->status === 'cancelled') {
                $rows[$key]['cancelled_count']++;
                $rows[$key]['cancelled_cents'] += (int) $sale->total_cents;

                continue;
            }

            $rows[$key]['tickets']++;
            $rows[$key]['subtotal_cents'] += (int) $sale->subtotal_cents;
            $rows[$key]['discount_cents'] += (int) $sale->discount_cents;
            $rows[$key]['tax_cents'] += (int) $sale->tax_cents;
            $rows[$key]['total_cents'] += (int) $sale->total_cents;
        }

        $returns = DB::table('sale_returns')
            ->whereIn('store_id', $this->ids($storeIds))
            ->whereBetween('returned_at', [$fromUtc, $toUtc])
            ->get(['returned_at', 'total_cents']);

        foreach ($returns as $return) {
            $key = Carbon::parse($return->returned_at, 'UTC')->timezone($timezone)->format('Y-m-d');

            if (! isset($rows[$key])) {
                continue;
            }

            $rows[$key]['returns_count']++;
            $rows[$key]['returns_cents'] += (int) $return->total_cents;
        }

        foreach ($rows as $key => $row) {
            $rows[$key]['net_cents'] = $row['total_cents'] - $row['returns_cents'];
        }

        $rows = array_values($rows);

        return ['rows' => $rows, 'totals' => $this->sum($rows, array_keys($blank))];
    }

    /**
     * @param  Collection<int, string>|array<int, string>  $storeIds
     * @return array{rows: array<int, array<string, int|string>>, totals: array<string, int>}
     */
    public function salesByStoreAndCashier(Collection|array $storeIds, CarbonInterface $fromUtc, CarbonInterface $toUtc): array
    {
        $ids = $this->ids($storeIds);

        $groups = DB::table('sales')
            ->join('stores', 'stores.id', '=', 'sales.store_id')
            ->join('users', 'users.id', '=', 'sales.user_id')
            ->whereIn('sales.store_id', $ids)
            ->where('sales.status', 'completed')
            ->whereBetween('sales.sold_at', [$fromUtc, $toUtc])
            ->groupBy('sales.store_id', 'sales.user_id', 'stores.code', 'stores.name', 'users.name')
            ->orderBy('stores.code')
            ->orderBy('users.name')
            ->get([
                'sales.store_id', 'sales.user_id', 'stores.code as store_code', 'stores.name as store_name',
                'users.name as cashier', DB::raw('COUNT(*) as tickets'), DB::raw('SUM(sales.total_cents) as total_cents'),
            ]);

        $payments = DB::table('sale_payments')
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->whereIn('sales.store_id', $ids)
            ->where('sales.status', 'completed')
            ->whereBetween('sales.sold_at', [$fromUtc, $toUtc])
            ->groupBy('sales.store_id', 'sales.user_id', 'sale_payments.method')
            ->get(['sales.store_id', 'sales.user_id', 'sale_payments.method', DB::raw('SUM(sale_payments.amount_cents) as amount')]);

        $byMethod = [];

        foreach ($payments as $payment) {
            $byMethod["{$payment->store_id}|{$payment->user_id}"][$payment->method] = (int) $payment->amount;
        }

        $returns = DB::table('sale_returns')
            ->join('stores', 'stores.id', '=', 'sale_returns.store_id')
            ->join('users', 'users.id', '=', 'sale_returns.user_id')
            ->whereIn('sale_returns.store_id', $ids)
            ->whereBetween('sale_returns.returned_at', [$fromUtc, $toUtc])
            ->groupBy('sale_returns.store_id', 'sale_returns.user_id', 'stores.code', 'stores.name', 'users.name')
            ->get([
                'sale_returns.store_id', 'sale_returns.user_id', 'stores.code as store_code', 'stores.name as store_name',
                'users.name as cashier', DB::raw('SUM(sale_returns.total_cents) as total_cents'),
            ]);

        $byReturns = [];

        foreach ($returns as $return) {
            $byReturns["{$return->store_id}|{$return->user_id}"] = (int) $return->total_cents;
        }

        // A user who only made returns in the range still needs a row, or their refunds vanish from the totals.
        $soldKeys = $groups->map(fn ($group) => "{$group->store_id}|{$group->user_id}")->all();

        foreach ($returns as $return) {
            if (! in_array("{$return->store_id}|{$return->user_id}", $soldKeys, true)) {
                $groups->push((object) [
                    'store_id' => $return->store_id, 'user_id' => $return->user_id, 'store_code' => $return->store_code,
                    'store_name' => $return->store_name, 'cashier' => $return->cashier, 'tickets' => 0, 'total_cents' => 0,
                ]);
            }
        }

        $groups = $groups->sortBy([['store_code', 'asc'], ['cashier', 'asc']])->values();

        $rows = [];

        foreach ($groups as $group) {
            $methods = $byMethod["{$group->store_id}|{$group->user_id}"] ?? [];
            $tickets = (int) $group->tickets;
            $total = (int) $group->total_cents;

            $rows[] = [
                'store_code' => $group->store_code,
                'store_name' => $group->store_name,
                'cashier' => $group->cashier,
                'tickets' => $tickets,
                'total_cents' => $total,
                'average_cents' => $tickets > 0 ? (int) round($total / $tickets) : 0,
                'cash_cents' => $methods['cash'] ?? 0,
                'card_cents' => $methods['card'] ?? 0,
                'transfer_cents' => $methods['transfer'] ?? 0,
                'credit_cents' => $methods['credit'] ?? 0,
                'returns_cents' => $byReturns["{$group->store_id}|{$group->user_id}"] ?? 0,
            ];
        }

        $totals = $this->sum($rows, ['tickets', 'total_cents', 'cash_cents', 'card_cents', 'transfer_cents', 'credit_cents', 'returns_cents']);
        $totals['average_cents'] = $totals['tickets'] > 0 ? (int) round($totals['total_cents'] / $totals['tickets']) : 0;

        return ['rows' => $rows, 'totals' => $totals];
    }

    /**
     * @param  Collection<int, string>|array<int, string>  $storeIds
     * @return array{rows: array<int, array<string, int|string|null>>, totals: array<string, int>}
     */
    public function salesByProduct(Collection|array $storeIds, CarbonInterface $fromUtc, CarbonInterface $toUtc): array
    {
        $items = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->whereIn('sales.store_id', $this->ids($storeIds))
            ->where('sales.status', 'completed')
            ->whereBetween('sales.sold_at', [$fromUtc, $toUtc])
            ->groupBy('sale_items.product_id')
            ->orderByDesc('amount_cents')
            ->orderBy('name')
            ->get([
                'sale_items.product_id', DB::raw('MAX(sale_items.product_name) as name'),
                DB::raw('SUM(sale_items.quantity) as quantity'), DB::raw('SUM(sale_items.line_total_cents) as amount_cents'),
            ]);

        $returned = DB::table('sale_return_items')
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
            ->join('sale_items', 'sale_items.id', '=', 'sale_return_items.sale_item_id')
            ->whereIn('sale_returns.store_id', $this->ids($storeIds))
            ->whereBetween('sale_returns.returned_at', [$fromUtc, $toUtc])
            ->groupBy('sale_items.product_id')
            ->get([
                'sale_items.product_id', DB::raw('MAX(sale_items.product_name) as name'),
                DB::raw('SUM(sale_return_items.quantity) as quantity'),
                DB::raw('SUM(sale_return_items.total_cents) as amount_cents'),
            ])
            ->keyBy('product_id');

        // Products returned in the range but sold before it appear with negative values, so totals match the daily net.
        $sold = $items->keyBy('product_id');
        $productIds = $sold->keys()->merge($returned->keys())->unique();
        $units = Product::query()->withTrashed()->whereIn('id', $productIds)->pluck('unit', 'id');

        $rows = $productIds->map(function ($productId) use ($units, $sold, $returned) {
            $item = $sold->get($productId);
            $return = $returned->get($productId);

            return [
                'product_id' => $productId,
                'name' => $item->name ?? $return->name,
                'unit' => $units[$productId] ?? null,
                'quantity' => (int) ($item->quantity ?? 0) - (int) ($return->quantity ?? 0),
                'amount_cents' => (int) ($item->amount_cents ?? 0) - (int) ($return->amount_cents ?? 0),
            ];
        })->sortBy([['amount_cents', 'desc'], ['name', 'asc']])->values()->all();

        $grand = (int) array_sum(array_column($rows, 'amount_cents'));

        foreach ($rows as $index => $row) {
            $rows[$index]['share_bp'] = $grand > 0 ? (int) round($row['amount_cents'] * 10000 / $grand) : 0;
        }

        return ['rows' => $rows, 'totals' => $this->sum($rows, ['amount_cents', 'share_bp'])];
    }

    /**
     * @param  Collection<int, string>|array<int, string>  $storeIds
     * @return array{rows: array<int, array<string, int|string|null>>, totals: array<string, int>}
     */
    public function registerClosings(Collection|array $storeIds, CarbonInterface $fromUtc, CarbonInterface $toUtc): array
    {
        $rows = DB::table('register_closings as rc')
            ->join('register_openings as ro', 'ro.id', '=', 'rc.register_opening_id')
            ->join('stores', 'stores.id', '=', 'rc.store_id')
            ->join('registers', 'registers.id', '=', 'rc.register_id')
            ->join('users', 'users.id', '=', 'rc.user_id')
            ->whereIn('rc.store_id', $this->ids($storeIds))
            ->whereBetween('rc.closed_at', [$fromUtc, $toUtc])
            ->orderByDesc('rc.closed_at')
            ->get([
                'rc.id', 'rc.closed_at', 'stores.code as store_code', 'registers.code as register_code',
                'users.name as cashier', 'ro.opening_float_cents', 'rc.expected_cash_cents', 'rc.counted_cash_cents',
                'rc.difference_cents', 'rc.sales_total_cents', 'rc.cash_total_cents', 'rc.card_total_cents',
                'rc.transfer_total_cents', 'rc.cash_in_cents', 'rc.cash_out_cents', 'rc.refunds_cents', 'rc.credit_payments_cents', 'rc.notes',
            ])
            ->map(fn ($row) => [
                'id' => $row->id,
                'closed_at' => Carbon::parse($row->closed_at, 'UTC')->toIso8601String(),
                'store_code' => $row->store_code,
                'register_code' => $row->register_code,
                'cashier' => $row->cashier,
                'opening_float_cents' => (int) $row->opening_float_cents,
                'expected_cash_cents' => (int) $row->expected_cash_cents,
                'counted_cash_cents' => (int) $row->counted_cash_cents,
                'difference_cents' => (int) $row->difference_cents,
                'sales_total_cents' => (int) $row->sales_total_cents,
                'cash_total_cents' => (int) $row->cash_total_cents,
                'card_total_cents' => (int) $row->card_total_cents,
                'transfer_total_cents' => (int) $row->transfer_total_cents,
                'cash_in_cents' => (int) $row->cash_in_cents,
                'cash_out_cents' => (int) $row->cash_out_cents,
                'refunds_cents' => (int) $row->refunds_cents,
                'credit_payments_cents' => (int) $row->credit_payments_cents,
                'notes' => $row->notes,
            ])
            ->all();

        return ['rows' => $rows, 'totals' => $this->sum($rows, [
            'opening_float_cents', 'expected_cash_cents', 'counted_cash_cents', 'difference_cents',
            'sales_total_cents', 'cash_total_cents', 'card_total_cents', 'transfer_total_cents',
            'cash_in_cents', 'cash_out_cents', 'refunds_cents', 'credit_payments_cents',
        ])];
    }

    /**
     * @param  Collection<int, string>|array<int, string>  $storeIds
     * @return array<int, array{hour: int, total_cents: int, tickets: int}>
     */
    public function salesByHour(Collection|array $storeIds, CarbonInterface $fromUtc, CarbonInterface $toUtc): array
    {
        $timezone = (string) config('app.display_timezone');
        $totals = array_fill(0, 24, 0);
        $tickets = array_fill(0, 24, 0);

        $sales = DB::table('sales')
            ->whereIn('store_id', $this->ids($storeIds))
            ->whereBetween('sold_at', [$fromUtc, $toUtc])
            ->where('status', 'completed')
            ->get(['sold_at', 'total_cents']);

        foreach ($sales as $sale) {
            $hour = (int) Carbon::parse($sale->sold_at, 'UTC')->timezone($timezone)->format('G');
            $totals[$hour] += (int) $sale->total_cents;
            $tickets[$hour]++;
        }

        $rows = [];

        for ($hour = 0; $hour < 24; $hour++) {
            $rows[] = ['hour' => $hour, 'total_cents' => $totals[$hour], 'tickets' => $tickets[$hour]];
        }

        return $rows;
    }

    /**
     * @param  Collection<int, string>|array<int, string>  $storeIds
     * @return array<int, array{method: string, amount_cents: int}>
     */
    public function salesByPaymentMethod(Collection|array $storeIds, CarbonInterface $fromUtc, CarbonInterface $toUtc): array
    {
        return DB::table('sale_payments')
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->whereIn('sales.store_id', $this->ids($storeIds))
            ->where('sales.status', 'completed')
            ->whereBetween('sales.sold_at', [$fromUtc, $toUtc])
            ->groupBy('sale_payments.method')
            ->havingRaw('SUM(sale_payments.amount_cents) > 0')
            ->orderByDesc('amount_cents')
            ->get(['sale_payments.method', DB::raw('SUM(sale_payments.amount_cents) as amount_cents')])
            ->map(fn ($row) => ['method' => $row->method, 'amount_cents' => (int) $row->amount_cents])
            ->all();
    }

    /**
     * @param  Collection<int, string>|array<int, string>  $storeIds
     * @return array<int, array{name: string|null, amount_cents: int}>
     */
    public function salesByCategory(Collection|array $storeIds, CarbonInterface $fromUtc, CarbonInterface $toUtc): array
    {
        return DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->whereIn('sales.store_id', $this->ids($storeIds))
            ->where('sales.status', 'completed')
            ->whereBetween('sales.sold_at', [$fromUtc, $toUtc])
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('amount_cents')
            ->get(['categories.name', DB::raw('SUM(sale_items.line_total_cents) as amount_cents')])
            ->map(fn ($row) => ['name' => $row->name, 'amount_cents' => (int) $row->amount_cents])
            ->all();
    }

    /**
     * @param  Collection<int, string>|array<int, string>  $storeIds
     * @return array{profit_cents: int, missing_cost_products: int}
     */
    public function estimatedProfit(Collection|array $storeIds, CarbonInterface $fromUtc, CarbonInterface $toUtc): array
    {
        $sold = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->whereIn('sales.store_id', $this->ids($storeIds))
            ->where('sales.status', 'completed')
            ->whereBetween('sales.sold_at', [$fromUtc, $toUtc])
            ->groupBy('sale_items.product_id')
            ->get([
                'sale_items.product_id',
                DB::raw('SUM(sale_items.quantity) as quantity'),
                DB::raw('SUM(sale_items.line_total_cents) as amount_cents'),
            ]);

        // shortcut: uses the last purchase cost and ignores returns, tax-included on both sides; move to a stored cost per sale line if margins must be exact
        $costs = $sold->isEmpty() ? collect() : DB::table('purchase_items')
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->where('purchases.status', 'recorded')
            ->whereIn('purchase_items.product_id', $sold->pluck('product_id')->all())
            // Only each product's latest purchase, not its whole history.
            ->where('purchases.purchased_at', '=', fn ($query) => $query
                ->selectRaw('MAX(latest.purchased_at)')
                ->from('purchases as latest')
                ->join('purchase_items as latest_items', 'latest_items.purchase_id', '=', 'latest.id')
                ->where('latest.status', 'recorded')
                ->whereColumn('latest_items.product_id', 'purchase_items.product_id'))
            ->pluck('purchase_items.unit_cost_cents', 'purchase_items.product_id');

        $profit = 0;
        $missing = 0;

        foreach ($sold as $row) {
            if (! $costs->has($row->product_id)) {
                $missing++;

                continue;
            }

            $profit += (int) $row->amount_cents - (int) round((int) $row->quantity * (int) $costs[$row->product_id] / 1000);
        }

        return ['profit_cents' => $profit, 'missing_cost_products' => $missing];
    }

    /**
     * Completed and cancelled sale totals for a range, summed in SQL (no rows loaded).
     *
     * @param  Collection<int, string>|array<int, string>  $storeIds
     * @return array{tickets: int, total_cents: int, cancelled_count: int, cancelled_cents: int}
     */
    public function salesTotals(Collection|array $storeIds, CarbonInterface $fromUtc, CarbonInterface $toUtc): array
    {
        $byStatus = DB::table('sales')
            ->whereIn('store_id', $this->ids($storeIds))
            ->whereBetween('sold_at', [$fromUtc, $toUtc])
            ->whereIn('status', ['completed', 'cancelled'])
            ->groupBy('status')
            ->get(['status', DB::raw('COUNT(*) as count'), DB::raw('SUM(total_cents) as total_cents')])
            ->keyBy('status');

        return [
            'tickets' => (int) ($byStatus['completed']->count ?? 0),
            'total_cents' => (int) ($byStatus['completed']->total_cents ?? 0),
            'cancelled_count' => (int) ($byStatus['cancelled']->count ?? 0),
            'cancelled_cents' => (int) ($byStatus['cancelled']->total_cents ?? 0),
        ];
    }

    /**
     * @param  Collection<int, string>|array<int, string>  $storeIds
     * @return array<int, string>
     */
    private function ids(Collection|array $storeIds): array
    {
        return array_values(collect($storeIds)->all());
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, string>  $keys
     * @return array<string, int>
     */
    private function sum(array $rows, array $keys): array
    {
        $totals = [];

        foreach ($keys as $key) {
            $totals[$key] = (int) array_sum(array_column($rows, $key));
        }

        return $totals;
    }
}
