<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FiltersQueries;
use App\Http\Requests\Pos\AuthorizeDiscountRequest;
use App\Http\Requests\Pos\StoreSaleRequest;
use App\Models\Category;
use App\Models\Customer;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductKitItem;
use App\Models\ProductPriceTier;
use App\Models\ProductStore;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\User;
use App\Services\DiscountAuthorizationService;
use App\Services\SaleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PosController extends Controller
{
    use FiltersQueries;

    /** Pseudo category: the store's best sellers of the last days. */
    public const TOP_SELLERS = 'top';

    public function __construct(private SaleService $service, private DiscountAuthorizationService $authorizations) {}

    public function index(Request $request): Response|RedirectResponse
    {
        Gate::authorize('create', Sale::class);

        $opening = $this->openingFor($request);

        if ($opening === null) {
            return $this->noSession();
        }

        $storeId = $opening->store_id;
        /** @var User $user */
        $user = $request->user();
        $authorizer = $user->can('apply discounts') ? null : $this->authorizations->current($request->session(), $user, $storeId);
        $settings = Setting::values();
        $search = $this->queryString($request, 'search');
        $customerSearch = $this->queryString($request, 'customer_search');

        // Tabs only for categories with something to sell; an unknown id falls back to all.
        $categories = Category::query()
            ->whereHas('products', fn ($query) => $query->where('active', true))
            ->orderBy('name')
            ->get(['id', 'name']);

        $requested = $this->queryString($request, 'category');
        $category = $requested === self::TOP_SELLERS || $categories->contains('id', $requested) ? $requested : '';

        return Inertia::render('pos/Index', [
            'session' => [
                'register' => "{$opening->register->code} - {$opening->register->name}",
                'store' => $opening->store->label,
            ],
            'results' => $this->searchProducts($search, $storeId, $category),
            'categories' => $categories,
            'customers' => Inertia::optional(function () use ($customerSearch) {
                $customers = Customer::query();
                $this->whereSearch($customers, $customerSearch, ['name']);

                return $customers
                    ->withSum('creditEntries as credit_balance_cents', 'amount_cents')
                    ->orderBy('name')
                    ->limit(10)
                    ->get(['id', 'name', 'credit_limit_cents'])
                    ->map(fn (Customer $customer) => [
                        'id' => $customer->id,
                        'name' => $customer->name,
                        'credit_available_cents' => $customer->credit_limit_cents > 0
                            ? $customer->credit_limit_cents - (int) $customer->getAttribute('credit_balance_cents')
                            : null,
                    ]);
            }),
            // Price check (F6): what a code or name costs and how much is left, without touching the cart.
            'priceCheck' => Inertia::optional(fn () => $this->priceCheck($this->queryString($request, 'price_check'), $storeId)),
            'outOfStock' => $settings['out_of_stock'],
            'receiptPrint' => $settings['receipt_print'],
            'canDiscount' => $request->user()->can('apply discounts') || $authorizer !== null,
            'discountAuthorizedBy' => $authorizer?->name,
            // People who can authorize a discount with their PIN, loaded when the cashier asks.
            'supervisors' => Inertia::optional(fn () => $this->authorizations->supervisors($user, $storeId)
                ->map(fn (User $supervisor) => ['id' => $supervisor->id, 'name' => $supervisor->name])
                ->all()),
            'lastSale' => $request->session()->get('lastSale'),
        ]);
    }

    public function store(StoreSaleRequest $request): RedirectResponse
    {
        $opening = $this->openingFor($request);

        if ($opening === null) {
            return $this->noSession();
        }

        /** @var User $user */
        $user = $request->user();

        $customerId = $request->validated('customer_id');

        $sale = $this->service->sell(
            $user,
            $opening,
            $request->items(),
            $request->payments(),
            $this->optional($customerId),
            $request->saleDiscount(),
            $request->discountAuthorizer()?->id,
        );

        // The supervisor's PIN covered this sale only.
        $this->authorizations->forget($request->session());

        $change = (int) $sale->payments->sum('change_cents');

        $request->session()->flash('lastSale', [
            'id' => $sale->id,
            'receipt_number' => $sale->receipt_number,
            'total_cents' => $sale->total_cents,
            'change_cents' => $change,
        ]);

        return to_route('pos.index');
    }

    public function authorizeDiscount(AuthorizeDiscountRequest $request): RedirectResponse
    {
        $opening = $this->openingFor($request);

        if ($opening === null) {
            return $this->noSession();
        }

        /** @var User $user */
        $user = $request->user();

        $supervisor = $this->authorizations->authorize(
            $request->session(),
            $user,
            $opening->store_id,
            (string) $request->validated('supervisor_id'),
            (string) $request->validated('pin'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('pos.discount_authorized', ['name' => $supervisor->name])]);

        return back();
    }

    private function openingFor(Request $request): ?RegisterOpening
    {
        $user = $request->user();

        return $user instanceof User
            ? RegisterOpening::query()
                ->openFor($user)
                ->with(['register:id,code,name', 'store:id,code,name'])
                ->first()
            : null;
    }

    /**
     * Products sold the most in this store over the last 30 days, best first; a variant counts for its parent.
     *
     * @return array<int, string>
     */
    private function topSellerIds(string $storeId): array
    {
        // shortcut: gross units sold (returns not subtracted) and a fixed 30-day window; refine if owners ask.
        return DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->where('sales.store_id', $storeId)
            ->where('sales.status', 'completed')
            ->where('sales.sold_at', '>=', now()->subDays(30))
            ->groupByRaw('coalesce(products.parent_id, products.id)')
            ->orderByRaw('sum(sale_items.quantity) desc')
            ->limit(20)
            ->pluck(DB::raw('coalesce(products.parent_id, products.id) as id'))
            ->map(fn ($id) => (string) $id)
            ->all();
    }

    /** Array query params (?search[]=x) are ignored instead of failing the page. */
    private function queryString(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? trim($value) : '';
    }

    private function noSession(): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => __('pos.no_open_session')]);

        return to_route('register.show');
    }

    /**
     * Active products for the grid: exact barcode or SKU first, then name matches.
     *
     * @return array<int, array<string, mixed>>
     */
    private function searchProducts(string $search, string $storeId, string $category = ''): array
    {
        $top = $category === self::TOP_SELLERS ? $this->topSellerIds($storeId) : null;

        // shortcut: first 60 products only; add paging when the catalog grows
        // Browsing shows parents with their variants nested; a search also finds variants directly (e.g. by barcode).
        $products = Product::query()
            ->with(['priceTiers', 'kitItems'])
            ->where('active', true)
            ->when($search === '', fn ($query) => $query->whereNull('parent_id'))
            ->when($top !== null, fn ($query) => $query->whereIn('id', $top))
            ->when($top === null && $category !== '', fn ($query) => $query->where('category_id', $category))
            ->when($search !== '', fn ($query) => $query->search($search))
            ->orderBy('name')
            ->limit(60)
            ->get();

        if ($top !== null) {
            $products = $products->sortBy(fn (Product $product) => array_search($product->id, $top, true))->values();
        }

        $variants = Product::query()
            ->with(['priceTiers', 'kitItems'])
            ->where('active', true)
            ->whereIn('parent_id', $products->pluck('id'))
            ->orderBy('name')
            ->get();

        $all = $products->concat($variants);
        $ids = $all->pluck('id')->concat($all->flatMap(fn (Product $product) => $product->kitItems->pluck('component_id')))->unique()->values();

        // Store overrides and stock in two queries instead of two per product.
        $prices = ProductStore::query()
            ->where('store_id', $storeId)
            ->whereIn('product_id', $ids)
            ->pluck('price_cents', 'product_id');

        $stock = InventoryMovement::query()
            ->where('store_id', $storeId)
            ->whereIn('product_id', $ids)
            ->groupBy('product_id')
            ->selectRaw('product_id, sum(quantity) as total')
            ->get()
            ->pluck('total', 'product_id');

        $map = fn (Product $product) => [
            'id' => $product->id,
            'name' => $product->name,
            'barcode' => $product->barcode,
            'sku' => $product->sku,
            'unit' => $product->unit,
            'price_cents' => (int) ($prices[$product->id] ?? $product->price_cents),
            'price_tiers' => $product->priceTiers->map(fn (ProductPriceTier $tier) => $tier->only(['min_quantity', 'price_cents']))->all(),
            'tax_rate' => $product->tax_rate,
            // A kit has no stock of its own: as many kits as its scarcest component allows.
            'stock' => $product->kitItems->isEmpty()
                ? (int) ($stock[$product->id] ?? 0)
                : (int) $product->kitItems->min(fn (ProductKitItem $item) => intdiv(max(0, (int) ($stock[$item->component_id] ?? 0)), $item->quantity)) * 1000,
            'image_url' => $product->imageUrl(),
        ];

        $byParent = $variants->groupBy('parent_id');

        return $products
            ->map(fn (Product $product) => [...$map($product), 'variants' => $byParent->get($product->id, collect())->map($map)->values()->all()])
            ->all();
    }

    /**
     * Sellable products for a price check: exact code matches first, variants listed on their own, at most 5.
     *
     * @return array<int, array<string, mixed>>
     */
    private function priceCheck(string $term, string $storeId): array
    {
        if ($term === '') {
            return [];
        }

        // A product with variants is not sold itself: its variants stand in for it.
        $found = [];

        foreach ($this->searchProducts($term, $storeId, '') as $product) {
            $variants = $product['variants'];

            foreach (is_array($variants) && $variants !== [] ? $variants : [$product] as $item) {
                $found[] = $item;
            }
        }

        return collect($found)
            ->unique('id')
            ->sortByDesc(fn (array $product) => $product['barcode'] === $term || $product['sku'] === $term)
            ->take(5)
            ->values()
            ->all();
    }
}
