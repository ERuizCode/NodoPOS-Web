<?php

namespace App\Http\Controllers;

use App\Http\Requests\Pos\CancelSaleRequest;
use App\Http\Requests\Pos\ReturnSaleRequest;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Store;
use App\Models\User;
use App\Services\ReceiptService;
use App\Services\SaleReturnService;
use App\Services\SaleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class SaleController extends Controller
{
    public function __construct(private SaleService $service, private SaleReturnService $returns, private ReceiptService $receipts) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Sale::class);

        /** @var User $user */
        $user = $request->user();

        $stores = $user->accessibleStores()->orderBy('name')->get(['id', 'code', 'name']);
        $registers = Register::query()
            ->whereIn('store_id', $stores->pluck('id'))
            ->orderBy('code')
            ->get(['id', 'store_id', 'code', 'name']);

        $timezone = (string) config('app.display_timezone');
        $day = $this->parseDate($request->query('date'), $timezone) ?? Carbon::now($timezone)->startOfDay();
        $storeId = $this->optional($request->query('store_id'));
        $registerId = $this->optional($request->query('register_id'));
        $status = $this->optional($request->query('status'));
        $search = trim((string) $request->query('search'));
        $seesAll = $user->can('cancel sales') || $user->can('reprint receipts') || $user->can('return sales');

        $sales = Sale::query()
            ->with(['store:id,code', 'register:id,code', 'user:id,name'])
            ->whereIn('store_id', $stores->pluck('id'))
            ->when(! $seesAll, fn ($query) => $query->where('user_id', $user->id))
            ->whereBetween('sold_at', [$day->copy()->startOfDay()->utc(), $day->copy()->endOfDay()->utc()])
            ->when($storeId !== null, fn ($query) => $query->where('store_id', $storeId))
            ->when($registerId !== null, fn ($query) => $query->where('register_id', $registerId))
            ->when(in_array($status, Sale::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->whereRaw("receipt_number like ? escape '!'", [$this->like($search)]))
            ->orderByDesc('sold_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Sale $sale) => [
                'id' => $sale->id,
                'receipt_number' => $sale->receipt_number,
                'sold_at' => $sale->sold_at->toIso8601String(),
                'store' => $sale->store->code,
                'register' => $sale->register->code,
                'cashier' => $sale->user->name,
                'total_cents' => $sale->total_cents,
                'status' => $sale->status,
            ]);

        return Inertia::render('sales/Index', [
            'sales' => $sales,
            'filters' => [
                'date' => $day->toDateString(),
                'store_id' => $storeId ?? '',
                'register_id' => $registerId ?? '',
                'status' => $status ?? '',
                'search' => $search,
            ],
            'stores' => $stores->map(fn (Store $store) => ['id' => $store->id, 'label' => $store->label])->all(),
            'registers' => $registers->map(fn (Register $register) => [
                'id' => $register->id,
                'store_id' => $register->store_id,
                'label' => "{$register->code} - {$register->name}",
            ])->all(),
            'canCancel' => $user->can('cancel sales'),
        ]);
    }

    public function show(Request $request, Sale $sale): Response
    {
        Gate::authorize('view', $sale);

        $sale->load([
            'items.product:id,unit', 'items.returnItems', 'payments', 'store', 'register', 'user', 'customer', 'cancelledBy',
            'returns.user:id,name', 'returns.items.saleItem',
        ]);

        /** @var User $user */
        $user = $request->user();

        $hasOpenSession = RegisterOpening::query()
            ->where('user_id', $user->id)
            ->where('store_id', $sale->store_id)
            ->where('status', 'open')
            ->exists();

        $items = $sale->items->map(function ($item) {
            $returned = (int) $item->returnItems->sum('quantity');

            return [
                'id' => $item->id,
                'name' => $item->product_name,
                'unit' => $item->product?->unit,
                'quantity' => $item->quantity,
                'returned_quantity' => $returned,
                'returnable_quantity' => max(0, $item->quantity - $returned),
                'returnable_cents' => $item->line_total_cents - (int) $item->returnItems->sum('total_cents'),
                'unit_price_cents' => $item->unit_price_cents,
                'discount_cents' => $item->discount_cents,
                'line_total_cents' => $item->line_total_cents,
            ];
        })->all();

        $returns = $sale->returns
            ->sortBy('returned_at')
            ->map(fn (SaleReturn $return) => [
                'id' => $return->id,
                'returned_at' => $return->returned_at->toIso8601String(),
                'user' => $return->user->name,
                'reason' => $return->reason,
                'total_cents' => $return->total_cents,
                'credit_cents' => $return->credit_cents,
                'items' => $return->items->map(fn ($item) => [
                    'name' => $item->saleItem->product_name,
                    'quantity' => $item->quantity,
                    'total_cents' => $item->total_cents,
                ])->all(),
                'receipt_url' => route('sales.returns.receipt', ['sale' => $sale, 'saleReturn' => $return]),
                'can_print' => $user->can('printReturnReceipt', [$sale, $return]),
            ])
            ->values()
            ->all();

        return Inertia::render('sales/Show', [
            'sale' => [
                'id' => $sale->id,
                'receipt_number' => $sale->receipt_number,
                'sold_at' => $sale->sold_at->toIso8601String(),
                'store' => $sale->store->label,
                'register' => "{$sale->register->code} - {$sale->register->name}",
                'cashier' => $sale->user->name,
                'customer' => $sale->customer?->name,
                'status' => $sale->status,
                'cancelled_by' => $sale->cancelledBy?->name,
                'cancelled_at' => $sale->cancelled_at?->toIso8601String(),
                'cancellation_reason' => $sale->cancellation_reason,
                'subtotal_cents' => $sale->subtotal_cents,
                'discount_cents' => $sale->discount_cents,
                'tax_cents' => $sale->tax_cents,
                'total_cents' => $sale->total_cents,
                'items' => $items,
                'payments' => $sale->payments->map(fn ($payment) => [
                    'id' => $payment->id,
                    'method' => $payment->method,
                    'amount_cents' => $payment->amount_cents,
                    'tendered_cents' => $payment->tendered_cents,
                    'change_cents' => $payment->change_cents,
                    'reference' => $payment->reference,
                ])->all(),
            ],
            'returns' => $returns,
            'canPrint' => $user->can('printReceipt', $sale),
            'canCancel' => $sale->status === 'completed' && $sale->returns->isEmpty() && $user->can('cancel', $sale),
            'canReturn' => $sale->status === 'completed'
                && $hasOpenSession
                && collect($items)->contains(fn (array $item) => $item['returnable_quantity'] > 0)
                && $user->can('return', $sale),
            'hasOpenSession' => $hasOpenSession,
        ]);
    }

    public function cancel(CancelSaleRequest $request, Sale $sale): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->service->cancel($user, $sale, (string) $request->validated('reason'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('sales.cancelled')]);

        return to_route('sales.show', $sale);
    }

    public function receipt(Sale $sale): HttpResponse
    {
        Gate::authorize('printReceipt', $sale);

        return $this->receipts->render($sale)->stream("{$sale->receipt_number}.pdf");
    }

    public function storeReturn(ReturnSaleRequest $request, Sale $sale): RedirectResponse
    {
        $this->returns->return(
            $request->user(),
            $sale,
            $request->items(),
            (string) $request->validated('reason'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('sale_returns.recorded')]);

        return to_route('sales.show', $sale);
    }

    public function returnReceipt(Sale $sale, SaleReturn $saleReturn): HttpResponse
    {
        Gate::authorize('printReturnReceipt', [$sale, $saleReturn]);

        return $this->receipts->returnReceipt($saleReturn)->stream("{$sale->receipt_number}-return.pdf");
    }

    private function optional(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function parseDate(mixed $value, string $timezone): ?Carbon
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            return Carbon::createFromFormat('!Y-m-d', $value, $timezone) ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Contains-pattern with %, _ and the escape character matched literally. */
    private function like(string $value): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value).'%';
    }
}
