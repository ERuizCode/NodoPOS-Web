<?php

namespace App\Http\Controllers;

use App\Http\Requests\Pos\CancelSaleRequest;
use App\Models\Register;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use App\Services\ReceiptService;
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
    public function __construct(private SaleService $service, private ReceiptService $receipts) {}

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
        $seesAll = $user->can('cancel sales') || $user->can('reprint receipts');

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
            'stores' => $stores->map(fn (Store $store) => ['id' => $store->id, 'label' => "{$store->code} - {$store->name}"])->all(),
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

        $sale->load(['items.product:id,unit', 'payments', 'store', 'register', 'user', 'customer', 'cancelledBy']);

        return Inertia::render('sales/Show', [
            'sale' => [
                'id' => $sale->id,
                'receipt_number' => $sale->receipt_number,
                'sold_at' => $sale->sold_at->toIso8601String(),
                'store' => "{$sale->store->code} - {$sale->store->name}",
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
                'items' => $sale->items->map(fn ($item) => [
                    'id' => $item->id,
                    'name' => $item->product_name,
                    'unit' => $item->product?->unit,
                    'quantity' => $item->quantity,
                    'unit_price_cents' => $item->unit_price_cents,
                    'discount_cents' => $item->discount_cents,
                    'line_total_cents' => $item->line_total_cents,
                ])->all(),
                'payments' => $sale->payments->map(fn ($payment) => [
                    'id' => $payment->id,
                    'method' => $payment->method,
                    'amount_cents' => $payment->amount_cents,
                    'tendered_cents' => $payment->tendered_cents,
                    'change_cents' => $payment->change_cents,
                    'reference' => $payment->reference,
                ])->all(),
            ],
            'canPrint' => $request->user()?->can('printReceipt', $sale) ?? false,
            'canCancel' => $sale->status === 'completed' && ($request->user()?->can('cancel', $sale) ?? false),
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
