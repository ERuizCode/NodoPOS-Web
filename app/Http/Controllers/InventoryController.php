<?php

namespace App\Http\Controllers;

use App\Http\Requests\Inventory\StoreAdjustmentRequest;
use App\Models\Category;
use App\Models\InventoryCount;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductStore;
use App\Models\Purchase;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    public function __construct(private InventoryService $service) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', InventoryMovement::class);

        /** @var User $user */
        $user = $request->user();

        $stores = $user->accessibleStores()->where('active', true)->orderBy('name')->get(['id', 'code', 'name']);
        $store = $this->selectedStore($request, $stores);

        $search = trim((string) $request->query('search'));
        $categoryId = $request->query('category_id');
        $categoryId = is_string($categoryId) && $categoryId !== '' ? $categoryId : null;
        $lowOnly = $request->boolean('low_only');

        $query = $store === null ? Product::query()->whereRaw('0 = 1') : $this->service->stockQuery($store);

        $products = $query
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereRaw("products.name like ? escape '!'", [$this->like($search)])
                ->orWhereRaw("products.barcode like ? escape '!'", [$this->like($search)])
                ->orWhereRaw("products.sku like ? escape '!'", [$this->like($search)])))
            ->when($categoryId !== null, fn ($query) => $query->where('products.category_id', $categoryId))
            ->when($lowOnly, fn ($query) => $query->whereRaw('coalesce(product_store.min_stock, 0) > 0 and coalesce(stock_totals.stock, 0) < product_store.min_stock'))
            ->orderBy('products.name')
            ->paginate(25)
            ->withQueryString()
            ->through(function (Product $product) {
                $stock = (int) $product->getAttribute('stock');
                $minStock = (int) $product->getAttribute('min_stock');

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'barcode' => $product->barcode,
                    'sku' => $product->sku,
                    'unit' => $product->unit,
                    'stock' => $stock,
                    'min_stock' => $minStock,
                    'low' => $minStock > 0 && $stock < $minStock,
                ];
            });

        return Inertia::render('inventory/Index', [
            'products' => $products,
            'filters' => [
                'store_id' => $store->id ?? '',
                'search' => $search,
                'category_id' => $categoryId ?? '',
                'low_only' => $lowOnly,
            ],
            'stores' => $stores->map(fn (Store $store) => ['id' => $store->id, 'label' => $store->label])->all(),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'canAdjust' => $user->can('adjust inventory'),
            'canRecordPurchase' => $user->can('record stock entries'),
        ]);
    }

    public function movements(Request $request, Product $product): Response
    {
        Gate::authorize('viewAny', InventoryMovement::class);

        /** @var User $user */
        $user = $request->user();

        $storeId = $request->query('store_id');
        abort_unless(is_string($storeId) && $user->canAccessStore($storeId), 403);

        $store = Store::query()->findOrFail($storeId);

        $movements = InventoryMovement::query()
            ->where('product_id', $product->id)
            ->where('store_id', $store->id)
            ->with(['user:id,name', 'source'])
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(function (InventoryMovement $movement) use ($user) {
                $source = $movement->source;

                return [
                    'id' => $movement->id,
                    'occurred_at' => $movement->occurred_at->toIso8601String(),
                    'type' => $movement->type,
                    'quantity' => $movement->quantity,
                    'user' => $movement->user?->name,
                    'notes' => $movement->notes,
                    'source' => match (true) {
                        $source instanceof Sale => [
                            'type' => 'sale',
                            'id' => $source->id,
                            'label' => $source->receipt_number,
                            'linkable' => $user->can('view', $source),
                        ],
                        $source instanceof Purchase => [
                            'type' => 'purchase',
                            'id' => $source->id,
                            'label' => __('purchases.title').' '.($source->supplier_invoice
                                ?? $source->purchased_at->setTimezone((string) config('app.display_timezone'))->format('Y-m-d H:i')),
                            'linkable' => $user->can('view', $source),
                        ],
                        $source instanceof InventoryCount => [
                            'type' => 'count',
                            'id' => $source->id,
                            'label' => __('inventory_counts.title'),
                            'linkable' => $user->can('view', $source),
                        ],
                        $source instanceof StockTransfer => [
                            'type' => 'transfer',
                            'id' => $source->id,
                            'label' => __('transfers.title'),
                            'linkable' => $user->can('view', $source),
                        ],
                        default => null,
                    },
                ];
            });

        return Inertia::render('inventory/Movements', [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'barcode' => $product->barcode,
                'sku' => $product->sku,
                'unit' => $product->unit,
                'stock' => $product->stockAt($store),
                'min_stock' => (int) ProductStore::query()
                    ->where('product_id', $product->id)
                    ->where('store_id', $store->id)
                    ->value('min_stock'),
            ],
            'store' => ['id' => $store->id, 'label' => $store->label],
            'movements' => $movements,
            'canAdjust' => $user->can('adjust inventory'),
        ]);
    }

    public function adjust(StoreAdjustmentRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $store = Store::query()->findOrFail((string) $request->validated('store_id'));
        $product = Product::query()->findOrFail((string) $request->validated('product_id'));

        $this->service->adjust($user, $store, $product, $request->thousandths(), (string) $request->validated('notes'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('inventory.adjusted')]);

        // Back to the page the adjustment was made from (list with its filters, or movements).
        return back(fallback: route('inventory.index', ['store_id' => $store->id]));
    }

    /**
     * The requested store when the user can use it; otherwise the store of their open session, then the first one.
     *
     * @param  Collection<int, Store>  $stores
     */
    private function selectedStore(Request $request, $stores): ?Store
    {
        $requested = $request->query('store_id');

        if (is_string($requested) && ($store = $stores->firstWhere('id', $requested)) !== null) {
            return $store;
        }

        $openStoreId = RegisterOpening::query()
            ->where('user_id', $request->user()?->id)
            ->where('status', 'open')
            ->value('store_id');

        return $stores->firstWhere('id', $openStoreId) ?? $stores->first();
    }

    /** Contains-pattern with %, _ and the escape character matched literally. */
    private function like(string $value): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value).'%';
    }
}
