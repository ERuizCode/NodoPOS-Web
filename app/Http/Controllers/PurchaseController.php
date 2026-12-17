<?php

namespace App\Http\Controllers;

use App\Http\Requests\Purchases\CancelPurchaseRequest;
use App\Http\Requests\Purchases\StorePurchaseRequest;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseController extends Controller
{
    public function __construct(private PurchaseService $service) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Purchase::class);

        /** @var User $user */
        $user = $request->user();

        $stores = $user->accessibleStores()->orderBy('name')->get(['id', 'code', 'name']);
        $suppliers = Supplier::query()->withTrashed()->orderBy('name')->get(['id', 'name']);

        $timezone = (string) config('app.display_timezone');
        $storeId = $this->optional($request->query('store_id'));
        $supplierId = $this->optional($request->query('supplier_id'));
        $status = $this->optional($request->query('status'));
        $from = $this->parseDate($request->query('date_from'), $timezone);
        $to = $this->parseDate($request->query('date_to'), $timezone);
        $search = trim((string) $request->query('search'));

        $purchases = Purchase::query()
            ->with(['store:id,code', 'supplier' => fn ($query) => $query->withTrashed()->select('id', 'name')])
            ->withCount('items')
            ->whereIn('store_id', $stores->pluck('id'))
            ->when($storeId !== null, fn ($query) => $query->where('store_id', $storeId))
            ->when($supplierId !== null, fn ($query) => $query->where('supplier_id', $supplierId))
            ->when(in_array($status, Purchase::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->when($from !== null, fn ($query) => $query->where('purchased_at', '>=', $from->copy()->startOfDay()->utc()))
            ->when($to !== null, fn ($query) => $query->where('purchased_at', '<=', $to->copy()->endOfDay()->utc()))
            ->when($search !== '', fn ($query) => $query->whereRaw("supplier_invoice like ? escape '!'", [$this->like($search)]))
            ->orderByDesc('purchased_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Purchase $purchase) => [
                'id' => $purchase->id,
                'purchased_at' => $purchase->purchased_at->toIso8601String(),
                'store' => $purchase->store->code,
                'supplier' => $purchase->supplier?->name,
                'invoice' => $purchase->supplier_invoice,
                'items_count' => $purchase->items_count,
                'total_cents' => $purchase->total_cents,
                'status' => $purchase->status,
            ]);

        return Inertia::render('purchases/Index', [
            'purchases' => $purchases,
            'filters' => [
                'store_id' => $storeId ?? '',
                'supplier_id' => $supplierId ?? '',
                'status' => $status ?? '',
                'date_from' => $from?->toDateString() ?? '',
                'date_to' => $to?->toDateString() ?? '',
                'search' => $search,
            ],
            'stores' => $stores->map(fn (Store $store) => ['id' => $store->id, 'label' => "{$store->code} - {$store->name}"])->all(),
            'suppliers' => $suppliers->map(fn (Supplier $supplier) => ['id' => $supplier->id, 'label' => $supplier->name])->all(),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Purchase::class);

        /** @var User $user */
        $user = $request->user();

        $search = trim((string) $request->query('search'));

        return Inertia::render('purchases/Create', [
            'stores' => $user->accessibleStores()->where('active', true)->orderBy('name')->get(['id', 'code', 'name'])
                ->map(fn (Store $store) => ['id' => $store->id, 'label' => "{$store->code} - {$store->name}"])->all(),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'results' => Inertia::optional(fn () => $this->searchProducts($search)),
        ]);
    }

    public function store(StorePurchaseRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $supplierId = $request->validated('supplier_id');
        $invoice = $request->validated('supplier_invoice');
        $notes = $request->validated('notes');

        $purchase = $this->service->record(
            $user,
            Store::query()->findOrFail((string) $request->validated('store_id')),
            is_string($supplierId) && $supplierId !== '' ? $supplierId : null,
            is_string($invoice) && $invoice !== '' ? $invoice : null,
            $request->purchasedAt(),
            is_string($notes) && $notes !== '' ? $notes : null,
            $request->items(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('purchases.recorded')]);

        return to_route('purchases.show', $purchase);
    }

    public function show(Request $request, Purchase $purchase): Response
    {
        Gate::authorize('view', $purchase);

        $purchase->load([
            'store' => fn ($query) => $query->withTrashed(),
            'supplier' => fn ($query) => $query->withTrashed(),
            'user:id,name',
            'items.product' => fn ($query) => $query->withTrashed()->select('id', 'name', 'unit'),
        ]);

        // Who, when and why a purchase was cancelled is read back from its reversing movements.
        $cancellation = $purchase->status === 'cancelled'
            ? $purchase->movements()->where('type', 'adjustment')->with('user:id,name')->orderBy('occurred_at')->first()
            : null;

        return Inertia::render('purchases/Show', [
            'purchase' => [
                'id' => $purchase->id,
                'purchased_at' => $purchase->purchased_at->toIso8601String(),
                'store' => "{$purchase->store->code} - {$purchase->store->name}",
                'supplier' => $purchase->supplier?->name,
                'invoice' => $purchase->supplier_invoice,
                'user' => $purchase->user->name,
                'status' => $purchase->status,
                'notes' => $purchase->notes,
                'cancelled_by' => $cancellation?->user?->name,
                'cancelled_at' => $cancellation?->occurred_at->toIso8601String(),
                'cancellation_reason' => $cancellation?->notes,
                'subtotal_cents' => $purchase->subtotal_cents,
                'tax_cents' => $purchase->tax_cents,
                'total_cents' => $purchase->total_cents,
                'items' => $purchase->items->map(fn (PurchaseItem $item) => [
                    'id' => $item->id,
                    'name' => $item->product->name,
                    'unit' => $item->product->unit,
                    'quantity' => $item->quantity,
                    'unit_cost_cents' => $item->unit_cost_cents,
                    'line_total_cents' => $item->line_total_cents,
                ])->all(),
            ],
            'canCancel' => $purchase->status === 'recorded' && Gate::allows('cancel', $purchase),
        ]);
    }

    public function cancel(CancelPurchaseRequest $request, Purchase $purchase): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->service->cancel($user, $purchase, (string) $request->validated('reason'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('purchases.cancelled')]);

        return to_route('purchases.show', $purchase);
    }

    /**
     * Exact barcode or SKU matches first, then name matches; with the latest recorded unit cost.
     *
     * @return array<int, array<string, mixed>>
     */
    private function searchProducts(string $search): array
    {
        if ($search === '') {
            return [];
        }

        $lastCost = PurchaseItem::query()
            ->select('purchase_items.unit_cost_cents')
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->whereColumn('purchase_items.product_id', 'products.id')
            ->where('purchases.status', 'recorded')
            ->orderByDesc('purchases.purchased_at')
            ->limit(1);

        return Product::query()
            ->select('products.*')
            ->selectSub($lastCost, 'last_cost_cents')
            ->where('active', true)
            ->where(fn ($query) => $query
                ->where('barcode', $search)
                ->orWhere('sku', $search)
                ->orWhereRaw("name like ? escape '!'", [$this->like($search)]))
            ->orderByRaw('case when barcode = ? or sku = ? then 0 else 1 end', [$search, $search])
            ->orderBy('name')
            ->limit(20)
            ->get()
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'barcode' => $product->barcode,
                'sku' => $product->sku,
                'unit' => $product->unit,
                'tax_rate' => $product->tax_rate,
                'last_cost_cents' => $product->getAttribute('last_cost_cents') === null ? null : (int) $product->getAttribute('last_cost_cents'),
            ])
            ->all();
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
