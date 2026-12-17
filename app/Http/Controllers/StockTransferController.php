<?php

namespace App\Http\Controllers;

use App\Http\Requests\Inventory\ReceiveStockTransferRequest;
use App\Http\Requests\Inventory\StoreStockTransferRequest;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\Store;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\StockTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StockTransferController extends Controller
{
    public function __construct(private StockTransferService $transfers, private InventoryService $inventory) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', StockTransfer::class);

        /** @var User $user */
        $user = $request->user();

        $storeIds = $user->accessibleStores()->pluck('stores.id');
        $status = $request->query('status');
        $status = in_array($status, StockTransfer::STATUSES, true) ? $status : null;

        $transfers = StockTransfer::query()
            ->where(fn ($query) => $query->whereIn('from_store_id', $storeIds)->orWhereIn('to_store_id', $storeIds))
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->with(['fromStore:id,code,name', 'toStore:id,code,name', 'user:id,name'])
            ->withCount('items')
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (StockTransfer $transfer) => [
                'id' => $transfer->id,
                'from' => $transfer->fromStore->label,
                'to' => $transfer->toStore->label,
                'status' => $transfer->status,
                'user' => $transfer->user->name,
                'items_count' => $transfer->items_count,
                'sent_at' => $transfer->sent_at->toIso8601String(),
                'received_at' => $transfer->received_at?->toIso8601String(),
            ]);

        return Inertia::render('transfers/Index', [
            'transfers' => $transfers,
            'filters' => ['status' => $status ?? ''],
            'canCreate' => $user->can('create', StockTransfer::class),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', StockTransfer::class);

        /** @var User $user */
        $user = $request->user();

        $from = $user->accessibleStores()->where('active', true)->orderBy('name')->get(['stores.id', 'code', 'name']);
        $fromId = $request->query('from_store_id');
        $fromId = is_string($fromId) && $from->contains('id', $fromId) ? $fromId : $from->first()?->id;
        $search = trim((string) $request->query('search'));

        return Inertia::render('transfers/Create', [
            'fromStores' => $from->map(fn (Store $store) => ['id' => $store->id, 'label' => $store->label])->all(),
            'toStores' => Store::query()->where('active', true)->orderBy('name')->get(['id', 'code', 'name'])
                ->map(fn (Store $store) => ['id' => $store->id, 'label' => $store->label])->all(),
            'results' => Inertia::optional(fn () => $fromId === null || $search === '' ? [] : $this->inventory->stockQuery($fromId)
                ->where(fn ($query) => $query
                    ->where('products.barcode', $search)
                    ->orWhere('products.sku', $search)
                    ->orWhereRaw("products.name like ? escape '!'", [$this->like($search)]))
                ->orderBy('products.name')
                ->limit(20)
                ->get()
                ->map(fn (Product $product) => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'barcode' => $product->barcode,
                    'sku' => $product->sku,
                    'unit' => $product->unit,
                    'stock' => (int) $product->getAttribute('stock'),
                ])
                ->all()),
        ]);
    }

    public function store(StoreStockTransferRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $notes = $request->validated('notes');

        $transfer = $this->transfers->send(
            $user,
            Store::query()->findOrFail((string) $request->validated('from_store_id')),
            Store::query()->findOrFail((string) $request->validated('to_store_id')),
            is_string($notes) && $notes !== '' ? $notes : null,
            $request->items(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('transfers.sent')]);

        return to_route('transfers.show', $transfer);
    }

    public function show(Request $request, StockTransfer $transfer): Response
    {
        Gate::authorize('view', $transfer);

        /** @var User $user */
        $user = $request->user();

        $transfer->load(['fromStore', 'toStore', 'user:id,name', 'receivedBy:id,name', 'items.product:id,name,unit,barcode,sku']);
        $sent = $transfer->status === 'sent';

        return Inertia::render('transfers/Show', [
            'transfer' => [
                'id' => $transfer->id,
                'from' => $transfer->fromStore->label,
                'to' => $transfer->toStore->label,
                'status' => $transfer->status,
                'notes' => $transfer->notes,
                'user' => $transfer->user->name,
                'received_by' => $transfer->receivedBy?->name,
                'sent_at' => $transfer->sent_at->toIso8601String(),
                'received_at' => $transfer->received_at?->toIso8601String(),
                'items' => $transfer->items->sortBy('product.name')->values()->map(fn (StockTransferItem $item) => [
                    'id' => $item->id,
                    'name' => $item->product->name,
                    'code' => $item->product->barcode ?? $item->product->sku,
                    'unit' => $item->product->unit,
                    'sent' => $item->quantity_sent,
                    'received' => $item->quantity_received,
                ])->all(),
            ],
            'canReceive' => $sent && $user->can('receive', $transfer),
            'canCancel' => $sent && $user->can('cancel', $transfer),
        ]);
    }

    public function receive(ReceiveStockTransferRequest $request, StockTransfer $transfer): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->transfers->receive($user, $transfer, $request->received());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('transfers.received_ok')]);

        return to_route('transfers.show', $transfer);
    }

    public function cancel(Request $request, StockTransfer $transfer): RedirectResponse
    {
        Gate::authorize('cancel', $transfer);

        /** @var User $user */
        $user = $request->user();

        $this->transfers->cancel($user, $transfer);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('transfers.cancelled')]);

        return to_route('transfers.show', $transfer);
    }

    /** Contains-pattern with %, _ and the escape character matched literally. */
    private function like(string $value): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value).'%';
    }
}
