<?php

namespace App\Http\Controllers;

use App\Http\Requests\Pos\StoreSaleRequest;
use App\Models\Customer;
use App\Models\Product;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\User;
use App\Services\SaleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class PosController extends Controller
{
    public function __construct(private SaleService $service) {}

    public function index(Request $request): Response|RedirectResponse
    {
        Gate::authorize('create', Sale::class);

        $opening = $this->openingFor($request);

        if ($opening === null) {
            return $this->noSession();
        }

        $storeId = $opening->store_id;
        $search = trim((string) $request->query('search'));
        $customerSearch = trim((string) $request->query('customer_search'));

        return Inertia::render('pos/Index', [
            'session' => [
                'register' => "{$opening->register->code} - {$opening->register->name}",
                'store' => "{$opening->store->code} - {$opening->store->name}",
            ],
            'results' => Inertia::optional(fn () => $this->searchProducts($search, $storeId)),
            'customers' => Inertia::optional(fn () => Customer::query()
                ->whereRaw("name like ? escape '!'", [$this->like($customerSearch)])
                ->orderBy('name')
                ->limit(10)
                ->get(['id', 'name'])),
            'canDiscount' => $request->user()->can('apply discounts'),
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
            is_string($customerId) && $customerId !== '' ? $customerId : null,
        );

        $change = (int) $sale->payments->sum('change_cents');

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('pos.sale_completed', ['receipt' => $sale->receipt_number]),
        ]);

        $request->session()->flash('lastSale', [
            'id' => $sale->id,
            'receipt_number' => $sale->receipt_number,
            'total_cents' => $sale->total_cents,
            'change_cents' => $change,
        ]);

        return to_route('pos.index');
    }

    private function openingFor(Request $request): ?RegisterOpening
    {
        return RegisterOpening::query()
            ->where('user_id', $request->user()?->id)
            ->where('status', 'open')
            ->with(['register:id,code,name', 'store:id,code,name'])
            ->first();
    }

    /** Contains-pattern with %, _ and the escape character matched literally. */
    private function like(string $value): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value).'%';
    }

    private function noSession(): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => __('pos.no_open_session')]);

        return to_route('register.show');
    }

    /**
     * Exact barcode or SKU matches first, then name matches.
     *
     * @return array<int, array<string, mixed>>
     */
    private function searchProducts(string $search, string $storeId): array
    {
        if ($search === '') {
            return [];
        }

        return Product::query()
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
                'price_cents' => $product->priceAt($storeId),
                'tax_rate' => $product->tax_rate,
                'stock' => $product->stockAt($storeId),
                'image_url' => $product->image_path ? Storage::disk('public')->url($product->image_path) : null,
            ])
            ->all();
    }
}
