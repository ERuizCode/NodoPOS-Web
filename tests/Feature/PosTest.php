<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductStore;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Services\SaleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PosTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private Register $register;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->store = Store::factory()->create(['code' => 'T01']);
        $this->register = Register::factory()->create(['store_id' => $this->store->id, 'code' => 'C01']);
    }

    private function user(string $role = 'cashier'): User
    {
        $user = User::factory()->create()->assignRole($role);
        $user->assignStores([$this->store->id]);

        return $user;
    }

    private function open(User $user): RegisterOpening
    {
        return RegisterOpening::create([
            'store_id' => $this->store->id,
            'register_id' => $this->register->id,
            'user_id' => $user->id,
            'opening_float_cents' => 0,
            'opened_at' => now(),
            'status' => 'open',
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function product(array $attributes = []): Product
    {
        return Product::factory()->create(['unit' => 'piece', 'price_cents' => 11600, 'tax_rate' => 1600, ...$attributes]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, array<string, mixed>>  $payments
     * @return array<string, mixed>
     */
    private function payload(array $items, array $payments, ?string $customerId = null): array
    {
        return ['items' => $items, 'payments' => $payments, 'customer_id' => $customerId];
    }

    public function test_guest_is_redirected(): void
    {
        $this->get(route('pos.index'))->assertRedirect(route('login'));
    }

    public function test_user_without_sell_permission_gets_403(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('pos.index'))->assertForbidden();
        $this->actingAs($user)->post(route('pos.sales.store'), [])->assertForbidden();
    }

    public function test_user_without_open_session_is_redirected(): void
    {
        $user = $this->user();
        $product = $this->product();

        $this->actingAs($user)->get(route('pos.index'))->assertRedirect(route('register.show'));
        $this->actingAs($user)->post(route('pos.sales.store'), $this->payload(
            [['product_id' => $product->id, 'quantity' => 1]],
            [['method' => 'cash', 'amount' => 116]],
        ))->assertRedirect(route('register.show'));

        $this->assertSame(0, Sale::count());
    }

    public function test_session_on_a_deleted_register_and_store_still_opens_the_pos(): void
    {
        $user = $this->user();
        $this->open($user);
        $this->register->delete();
        $this->store->delete();

        $this->actingAs($user)
            ->get(route('pos.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('session.register', 'C01 - '.$this->register->name));
    }

    public function test_search_returns_store_price_and_stock(): void
    {
        $user = $this->user();
        $this->open($user);
        $product = $this->product(['name' => 'Searchable thing', 'price_cents' => 1000]);
        ProductStore::create(['product_id' => $product->id, 'store_id' => $this->store->id, 'price_cents' => 2500]);
        $product->movements()->create([
            'store_id' => $this->store->id, 'type' => 'receipt', 'quantity' => 5000, 'occurred_at' => now(),
        ]);

        $this->actingAs($user)->get(route('pos.index', ['search' => 'Searchable']))
            ->assertInertia(fn (Assert $page) => $page->reloadOnly('results', fn (Assert $reloaded) => $reloaded
                ->where('results.0.id', $product->id)
                ->where('results.0.price_cents', 2500)
                ->where('results.0.stock', 5000)));

        $this->actingAs($user)->get(route('pos.index'))
            ->assertInertia(fn (Assert $page) => $page->component('pos/Index')
                ->where('results.0.id', $product->id)
                ->where('canDiscount', false));
    }

    public function test_grid_lists_active_products_by_name_with_store_price_and_stock(): void
    {
        $user = $this->user();
        $this->open($user);
        $otherStore = Store::factory()->create(['code' => 'T02']);

        $product = $this->product(['name' => 'AAA overridden', 'price_cents' => 1000]);
        ProductStore::create(['product_id' => $product->id, 'store_id' => $this->store->id, 'price_cents' => 2500]);
        $product->movements()->create([
            'store_id' => $this->store->id, 'type' => 'receipt', 'quantity' => 5000, 'occurred_at' => now(),
        ]);
        $product->movements()->create([
            'store_id' => $otherStore->id, 'type' => 'receipt', 'quantity' => 7000, 'occurred_at' => now(),
        ]);

        $this->product(['name' => 'Inactive', 'active' => false]);
        $this->product(['name' => 'Trashed'])->delete();
        foreach (range(1, 61) as $i) {
            $this->product(['name' => sprintf('Product %02d', $i)]);
        }

        DB::enableQueryLog();
        $response = $this->actingAs($user)->get(route('pos.index'));
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $response->assertInertia(fn (Assert $page) => $page
            ->component('pos/Index')
            ->count('results', 60)
            ->where('results.0.id', $product->id)
            ->where('results.0.price_cents', 2500)
            ->where('results.0.stock', 5000));

        // One query per kind of data (tiers included), never one per product.
        $this->assertLessThan(20, $queries);
    }

    public function test_grid_lists_exactly_the_active_products_by_name(): void
    {
        $user = $this->user();
        $this->open($user);
        $water = $this->product(['name' => 'Water']);
        $bread = $this->product(['name' => 'Bread']);
        $this->product(['name' => 'Candy', 'active' => false]);
        $this->product(['name' => 'Gone'])->delete();

        $this->actingAs($user)->get(route('pos.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->count('results', 2)
                ->where('results.0.id', $bread->id)
                ->where('results.1.id', $water->id));
    }

    public function test_store_price_override_falls_back_to_base_price(): void
    {
        $user = $this->user();
        $this->open($user);
        $otherStore = Store::factory()->create(['code' => 'T02']);

        $base = $this->product(['name' => 'A base', 'price_cents' => 1000]);
        $nullOverride = $this->product(['name' => 'B null override', 'price_cents' => 2000]);
        ProductStore::create(['product_id' => $nullOverride->id, 'store_id' => $this->store->id]);
        $trashedOverride = $this->product(['name' => 'C trashed override', 'price_cents' => 3000]);
        ProductStore::create([
            'product_id' => $trashedOverride->id, 'store_id' => $this->store->id, 'price_cents' => 9999,
        ])->delete();
        $otherStoreOverride = $this->product(['name' => 'D other store', 'price_cents' => 4000]);
        ProductStore::create([
            'product_id' => $otherStoreOverride->id, 'store_id' => $otherStore->id, 'price_cents' => 9999,
        ]);

        $this->actingAs($user)->get(route('pos.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->count('results', 4)
                ->where('results.0.id', $base->id)
                ->where('results.1.price_cents', 2000)
                ->where('results.2.price_cents', 3000)
                ->where('results.3.price_cents', 4000));
    }

    public function test_array_query_params_do_not_break_the_grid(): void
    {
        $user = $this->user();
        $this->open($user);
        $product = $this->product(['name' => 'Solo']);

        foreach (['category', 'search', 'customer_search'] as $key) {
            $this->actingAs($user)->get(route('pos.index', [$key => ['x']]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->reloadOnly('results', fn (Assert $reloaded) => $reloaded
                    ->count('results', 1)
                    ->where('results.0.id', $product->id)));
        }
    }

    public function test_categories_prop_lists_only_categories_with_active_products_by_name(): void
    {
        $user = $this->user();
        $this->open($user);
        $drinks = Category::factory()->create(['name' => 'Drinks']);
        $bakery = Category::factory()->create(['name' => 'Bakery']);
        $empty = Category::factory()->create(['name' => 'AAA empty']);
        $trashed = Category::factory()->create(['name' => 'AAA trashed']);

        $this->product(['name' => 'Water', 'category_id' => $drinks->id]);
        $this->product(['name' => 'Bread', 'category_id' => $bakery->id]);
        $this->product(['name' => 'Inactive', 'category_id' => $empty->id, 'active' => false]);
        $this->product(['name' => 'Gone', 'category_id' => $trashed->id]);
        $trashed->delete();

        $this->actingAs($user)->get(route('pos.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('pos/Index')
                ->has('categories', 2)
                ->where('categories.0.name', 'Bakery')
                ->where('categories.1.name', 'Drinks'));
    }

    public function test_category_filter_combines_with_search_and_ignores_unknown_ids(): void
    {
        $user = $this->user();
        $this->open($user);
        $drinks = Category::factory()->create(['name' => 'Drinks']);
        $bakery = Category::factory()->create(['name' => 'Bakery']);
        $soda = $this->product(['name' => 'Soda', 'category_id' => $drinks->id]);
        $water = $this->product(['name' => 'Water bottle', 'category_id' => $drinks->id]);
        $this->product(['name' => 'Water bread', 'category_id' => $bakery->id]);

        $this->actingAs($user)->get(route('pos.index', ['category' => $drinks->id]))
            ->assertInertia(fn (Assert $page) => $page->reloadOnly('results', fn (Assert $reloaded) => $reloaded
                ->count('results', 2)
                ->where('results.0.id', $soda->id)
                ->where('results.1.id', $water->id)));

        $this->actingAs($user)->get(route('pos.index', ['category' => $drinks->id, 'search' => 'Water']))
            ->assertInertia(fn (Assert $page) => $page->reloadOnly('results', fn (Assert $reloaded) => $reloaded
                ->count('results', 1)
                ->where('results.0.id', $water->id)));

        $this->actingAs($user)->get(route('pos.index', ['category' => 'not-a-category']))
            ->assertInertia(fn (Assert $page) => $page->reloadOnly('results', fn (Assert $reloaded) => $reloaded
                ->count('results', 3)));
    }

    public function test_top_sellers_rank_by_units_sold_and_variants_count_for_their_parent(): void
    {
        $user = $this->user();
        $this->open($user);
        $once = $this->product(['name' => 'Once']);
        $often = $this->product(['name' => 'Often']);
        $this->product(['name' => 'Never']);
        $shirt = $this->product(['name' => 'Shirt']);
        $small = $this->product(['name' => 'Shirt S', 'parent_id' => $shirt->id]);

        $this->actingAs($user)->get(route('pos.index', ['category' => 'top']))
            ->assertInertia(fn (Assert $page) => $page->reloadOnly('results', fn (Assert $reloaded) => $reloaded->count('results', 0)));

        foreach ([[$often, 3], [$small, 2], [$once, 1]] as [$product, $quantity]) {
            $this->actingAs($user)->post(route('pos.sales.store'), $this->payload(
                [['product_id' => $product->id, 'quantity' => $quantity]],
                [['method' => 'card', 'amount' => 116 * $quantity]],
            ))->assertSessionHasNoErrors();
        }

        $this->actingAs($user)->get(route('pos.index', ['category' => 'top']))
            ->assertInertia(fn (Assert $page) => $page->reloadOnly('results', fn (Assert $reloaded) => $reloaded
                ->count('results', 3)
                ->where('results.0.id', $often->id)
                ->where('results.1.id', $shirt->id)
                ->where('results.2.id', $once->id)));
    }

    public function test_sale_happy_path(): void
    {
        $user = $this->user();
        $opening = $this->open($user);
        $piece = $this->product(['name' => 'Piece item', 'price_cents' => 11600, 'tax_rate' => 1600]);
        $kg = $this->product(['name' => 'Kilo item', 'unit' => 'kg', 'price_cents' => 5000, 'tax_rate' => 0]);
        $customer = Customer::factory()->create();

        $payload = $this->payload(
            [
                ['product_id' => $piece->id, 'quantity' => 1],
                ['product_id' => $kg->id, 'quantity' => 1.5],
            ],
            [['method' => 'cash', 'amount' => 191, 'tendered' => 200]],
            $customer->id,
        );

        $this->actingAs($user)->post(route('pos.sales.store'), $payload)
            ->assertRedirect(route('pos.index'))
            ->assertSessionHas('lastSale.receipt_number', 'T01-C01-000001')
            ->assertSessionHas('lastSale.change_cents', 900);

        // The next screen opens the completed-sale dialog with the business's print choice.
        Setting::store(['receipt_print' => 'always']);
        $this->actingAs($user)->get(route('pos.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('lastSale.receipt_number', 'T01-C01-000001')
                ->where('lastSale.change_cents', 900)
                ->where('receiptPrint', 'always'));

        $sale = Sale::with(['items', 'payments', 'movements'])->firstOrFail();

        $this->assertSame('T01-C01-000001', $sale->receipt_number);
        $this->assertSame(1, $sale->sequence);
        $this->assertSame($opening->id, $sale->register_opening_id);
        $this->assertSame($customer->id, $sale->customer_id);
        $this->assertSame(19100, $sale->subtotal_cents);
        $this->assertSame(0, $sale->discount_cents);
        $this->assertSame(1600, $sale->tax_cents);
        $this->assertSame(19100, $sale->total_cents);
        $this->assertSame('completed', $sale->status);

        $line = $sale->items->firstWhere('product_id', $piece->id);
        $this->assertSame('Piece item', $line->product_name);
        $this->assertSame(11600, $line->unit_price_cents);
        $this->assertSame(1000, $line->quantity);
        $this->assertSame(1600, $line->tax_rate);
        $this->assertSame(1600, $line->tax_cents);

        $kgLine = $sale->items->firstWhere('product_id', $kg->id);
        $this->assertSame(1500, $kgLine->quantity);
        $this->assertSame(7500, $kgLine->line_total_cents);

        $payment = $sale->payments->sole();
        $this->assertSame('cash', $payment->method);
        $this->assertSame(19100, $payment->amount_cents);
        $this->assertSame(20000, $payment->tendered_cents);
        $this->assertSame(900, $payment->change_cents);

        $this->assertCount(2, $sale->movements);
        $this->assertSame('sale', $sale->movements->first()->type);
        $this->assertSame(-1500, $sale->movements->firstWhere('product_id', $kg->id)->quantity);
        $this->assertSame(-1500, $kg->stockAt($this->store));
        $this->assertSame(-1000, $piece->stockAt($this->store));

        $this->actingAs($user)->post(route('pos.sales.store'), $this->payload(
            [['product_id' => $piece->id, 'quantity' => 1]],
            [['method' => 'card', 'amount' => 116, 'reference' => 'AUTH1']],
        ))->assertRedirect(route('pos.index'));

        $this->assertSame(2, Sale::query()->max('sequence'));
        $this->assertDatabaseHas('sales', ['sequence' => 2, 'receipt_number' => 'T01-C01-000002']);
    }

    public function test_discounts_are_computed(): void
    {
        $user = $this->user('admin');
        $this->open($user);
        $product = $this->product(['price_cents' => 10000, 'tax_rate' => 1600]);

        $this->actingAs($user)->post(route('pos.sales.store'), $this->payload(
            [
                ['product_id' => $product->id, 'quantity' => 1, 'discount_type' => 'percent', 'discount_value' => 10],
                ['product_id' => $product->id, 'quantity' => 1, 'discount_type' => 'amount', 'discount_value' => 5.5],
            ],
            [['method' => 'card', 'amount' => 184.5]],
        ))->assertRedirect(route('pos.index'));

        $sale = Sale::with('items')->firstOrFail();
        $this->assertSame(20000, $sale->subtotal_cents);
        $this->assertSame(1550, $sale->discount_cents);
        $this->assertSame(18450, $sale->total_cents);
        $this->assertSame([1000, 550], $sale->items->pluck('discount_cents')->sort()->reverse()->values()->all());
    }

    public function test_discount_requires_permission(): void
    {
        $user = $this->user();
        $this->open($user);
        $product = $this->product();

        $this->actingAs($user)->post(route('pos.sales.store'), $this->payload(
            [['product_id' => $product->id, 'quantity' => 1, 'discount_type' => 'percent', 'discount_value' => 10]],
            [['method' => 'card', 'amount' => 104.4]],
        ))->assertSessionHasErrors('items.0.discount_value');

        $this->assertSame(0, Sale::count());
    }

    public function test_discount_larger_than_line_is_rejected(): void
    {
        $user = $this->user('admin');
        $this->open($user);
        $product = $this->product(['price_cents' => 1000]);

        $this->actingAs($user)->post(route('pos.sales.store'), $this->payload(
            [['product_id' => $product->id, 'quantity' => 1, 'discount_type' => 'amount', 'discount_value' => 10.01]],
            [['method' => 'card', 'amount' => 1]],
        ))->assertSessionHasErrors('items.0.discount_value');

        $this->assertSame(0, Sale::count());
    }

    public function test_payments_must_match_total(): void
    {
        $user = $this->user();
        $this->open($user);
        $product = $this->product();

        $this->actingAs($user)->post(route('pos.sales.store'), $this->payload(
            [['product_id' => $product->id, 'quantity' => 1]],
            [['method' => 'card', 'amount' => 100]],
        ))->assertSessionHasErrors('payments');

        $this->assertSame(0, Sale::count());
    }

    public function test_mixed_cash_and_card_payment(): void
    {
        $user = $this->user();
        $this->open($user);
        $product = $this->product();

        $this->actingAs($user)->post(route('pos.sales.store'), $this->payload(
            [['product_id' => $product->id, 'quantity' => 1]],
            [['method' => 'cash', 'amount' => 16], ['method' => 'card', 'amount' => 100]],
        ))->assertRedirect(route('pos.index'));

        $sale = Sale::with('payments')->firstOrFail();
        $this->assertSame(2, $sale->payments->count());
        $this->assertSame(1600, $sale->payments->firstWhere('method', 'cash')->tendered_cents);
        $this->assertSame(0, $sale->payments->firstWhere('method', 'card')->change_cents);
    }

    public function test_cash_tendered_below_amount_is_rejected(): void
    {
        $user = $this->user();
        $this->open($user);
        $product = $this->product();

        $this->actingAs($user)->post(route('pos.sales.store'), $this->payload(
            [['product_id' => $product->id, 'quantity' => 1]],
            [['method' => 'cash', 'amount' => 116, 'tendered' => 100]],
        ))->assertSessionHasErrors('payments');
    }

    public function test_two_cash_payments_are_rejected(): void
    {
        $user = $this->user();
        $this->open($user);
        $product = $this->product();

        $this->actingAs($user)->post(route('pos.sales.store'), $this->payload(
            [['product_id' => $product->id, 'quantity' => 1]],
            [['method' => 'cash', 'amount' => 100], ['method' => 'cash', 'amount' => 16]],
        ))->assertSessionHasErrors('payments');
    }

    public function test_fractional_quantity_for_piece_is_rejected(): void
    {
        $user = $this->user();
        $this->open($user);
        $product = $this->product();

        $this->actingAs($user)->post(route('pos.sales.store'), $this->payload(
            [['product_id' => $product->id, 'quantity' => 1.5]],
            [['method' => 'card', 'amount' => 174]],
        ))->assertSessionHasErrors('items.0.quantity');
    }

    public function test_inactive_or_trashed_product_is_rejected(): void
    {
        $user = $this->user();
        $this->open($user);
        $inactive = $this->product(['active' => false]);
        $trashed = $this->product();
        $trashed->delete();

        foreach ([$inactive, $trashed] as $product) {
            $this->actingAs($user)->post(route('pos.sales.store'), $this->payload(
                [['product_id' => $product->id, 'quantity' => 1]],
                [['method' => 'card', 'amount' => 116]],
            ))->assertSessionHasErrors('items.0.product_id');
        }

        $this->assertSame(0, Sale::count());
    }

    public function test_closed_session_cannot_be_used(): void
    {
        $user = $this->user();
        $opening = $this->open($user);
        $opening->update(['status' => 'closed']);
        $product = $this->product();

        $this->expectException(ValidationException::class);

        app(SaleService::class)->sell(
            $user,
            $opening,
            [['product_id' => $product->id, 'quantity' => 1000, 'discount_type' => null, 'discount_value' => 0]],
            [['method' => 'card', 'amount' => 11600, 'tendered' => null, 'reference' => null]],
            null,
        );
    }

    public function test_service_rounds_tax_and_discount_to_cents(): void
    {
        $user = $this->user();
        $opening = $this->open($user);
        $product = $this->product(['unit' => 'kg', 'price_cents' => 999, 'tax_rate' => 1600]);

        // gross = round(999 * 0.333) = 333; 15 % = round(49.95) = 50; total 283; tax = round(283 * 1600 / 11600) = 39
        $sale = app(SaleService::class)->sell(
            $user,
            $opening,
            [['product_id' => $product->id, 'quantity' => 333, 'discount_type' => 'percent', 'discount_value' => 1500]],
            [['method' => 'card', 'amount' => 283, 'tendered' => null, 'reference' => null]],
            null,
        );

        $this->assertSame(333, $sale->subtotal_cents);
        $this->assertSame(50, $sale->discount_cents);
        $this->assertSame(283, $sale->total_cents);
        $this->assertSame(39, $sale->tax_cents);
    }

    public function test_another_users_session_cannot_be_used(): void
    {
        $owner = $this->user();
        $other = $this->user();
        $opening = $this->open($owner);
        $product = $this->product();

        $this->expectException(ValidationException::class);

        app(SaleService::class)->sell(
            $other,
            $opening,
            [['product_id' => $product->id, 'quantity' => 1000, 'discount_type' => null, 'discount_value' => 0]],
            [['method' => 'card', 'amount' => 11600, 'tendered' => null, 'reference' => null]],
            null,
        );
    }

    public function test_trashed_customer_is_rejected(): void
    {
        $user = $this->user();
        $this->open($user);
        $product = $this->product();
        $customer = Customer::factory()->create();
        $customer->delete();

        $this->actingAs($user)->post(route('pos.sales.store'), $this->payload(
            [['product_id' => $product->id, 'quantity' => 1]],
            [['method' => 'card', 'amount' => 116]],
            $customer->id,
        ))->assertSessionHasErrors('customer_id');
    }

    public function test_zero_discount_does_not_need_permission(): void
    {
        $user = $this->user();
        $this->open($user);
        $product = $this->product();

        $this->actingAs($user)->post(route('pos.sales.store'), $this->payload(
            [['product_id' => $product->id, 'quantity' => 1, 'discount_type' => 'percent', 'discount_value' => 0]],
            [['method' => 'card', 'amount' => 116]],
        ))->assertRedirect(route('pos.index'));

        $this->assertSame(0, Sale::firstOrFail()->discount_cents);
    }

    public function test_percent_discount_above_100_is_rejected(): void
    {
        $user = $this->user('admin');
        $this->open($user);
        $product = $this->product();

        $this->actingAs($user)->post(route('pos.sales.store'), $this->payload(
            [['product_id' => $product->id, 'quantity' => 1, 'discount_type' => 'percent', 'discount_value' => 101]],
            [['method' => 'card', 'amount' => 1]],
        ))->assertSessionHasErrors('items.0.discount_value');
    }

    public function test_more_than_three_payments_are_rejected(): void
    {
        $user = $this->user();
        $this->open($user);
        $product = $this->product();

        $this->actingAs($user)->post(route('pos.sales.store'), $this->payload(
            [['product_id' => $product->id, 'quantity' => 1]],
            [
                ['method' => 'cash', 'amount' => 29],
                ['method' => 'card', 'amount' => 29],
                ['method' => 'transfer', 'amount' => 29],
                ['method' => 'card', 'amount' => 29],
            ],
        ))->assertSessionHasErrors('payments');
    }

    public function test_product_search_scope_matches_like_wildcards_literally(): void
    {
        $literal = $this->product(['name' => '50%_off', 'barcode' => '1', 'sku' => 'S1']);
        $this->product(['name' => '50 percent off', 'barcode' => '2', 'sku' => 'S2']);

        $this->assertSame([$literal->id], Product::query()->search('50%_')->pluck('id')->all());
    }

    public function test_exact_barcode_match_ranks_first_and_like_is_literal(): void
    {
        $user = $this->user();
        $this->open($user);
        $byName = $this->product(['name' => 'AAA 12345 name', 'barcode' => '999', 'sku' => 'S1']);
        $exact = $this->product(['name' => 'ZZZ other', 'barcode' => '12345', 'sku' => 'S2']);
        $this->product(['name' => 'Plain', 'barcode' => '777', 'sku' => 'S3']);

        $this->actingAs($user)->get(route('pos.index', ['search' => '12345']))
            ->assertInertia(fn (Assert $page) => $page->reloadOnly('results', fn (Assert $reloaded) => $reloaded
                ->where('results.0.id', $exact->id)
                ->where('results.1.id', $byName->id)
                ->count('results', 2)));

        $this->actingAs($user)->get(route('pos.index', ['search' => '%']))
            ->assertInertia(fn (Assert $page) => $page->reloadOnly('results', fn (Assert $reloaded) => $reloaded
                ->count('results', 0)));
    }

    public function test_failed_sale_leaves_nothing_behind(): void
    {
        $user = $this->user();
        $opening = $this->open($user);
        $product = $this->product();

        try {
            app(SaleService::class)->sell(
                $user,
                $opening,
                [['product_id' => $product->id, 'quantity' => 1000, 'discount_type' => null, 'discount_value' => 0]],
                [['method' => 'card', 'amount' => 100, 'tendered' => null, 'reference' => null]],
                null,
            );
            $this->fail('Expected a validation error.');
        } catch (ValidationException) {
            // expected
        }

        foreach (['sales', 'sale_items', 'sale_payments', 'inventory_movements'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_free_sale_needs_no_payments(): void
    {
        $user = $this->user();
        $this->open($user);
        $product = $this->product(['price_cents' => 0, 'tax_rate' => 0]);

        $this->actingAs($user)->post(route('pos.sales.store'), [
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertRedirect(route('pos.index'));

        $sale = Sale::with('payments')->firstOrFail();
        $this->assertSame(0, $sale->total_cents);
        $this->assertCount(0, $sale->payments);

        $this->actingAs($user)->post(route('pos.sales.store'), [
            'items' => [['product_id' => $this->product()->id, 'quantity' => 1]],
        ])->assertSessionHasErrors('payments');
    }

    public function test_user_without_store_access_cannot_sell(): void
    {
        $user = $this->user();
        $this->open($user);
        $product = $this->product();
        $user->assignStores([]);

        $this->actingAs($user)->post(route('pos.sales.store'), $this->payload(
            [['product_id' => $product->id, 'quantity' => 1]],
            [['method' => 'card', 'amount' => 116]],
        ))->assertSessionHasErrors('items');

        $this->assertSame(0, Sale::count());
    }

    public function test_block_mode_rejects_selling_over_stock_counting_kit_components_and_warn_allows_it(): void
    {
        $user = $this->user();
        $this->open($user);
        $bread = $this->product(['name' => 'Bread']);
        $bread->movements()->create(['store_id' => $this->store->id, 'type' => 'receipt', 'quantity' => 3000, 'occurred_at' => now()]);
        $kit = $this->product(['name' => 'Bread pack']);
        $kit->kitItems()->create(['component_id' => $bread->id, 'quantity' => 2000]);

        // 2 loose + 1 pack of 2 = 4 loaves against 3 in stock.
        $payload = $this->payload(
            [['product_id' => $bread->id, 'quantity' => 2], ['product_id' => $kit->id, 'quantity' => 1]],
            [['method' => 'cash', 'amount' => 348]],
        );

        Setting::store(['out_of_stock' => 'block']);
        $this->actingAs($user)->post(route('pos.sales.store'), $payload)
            ->assertSessionHasErrors(['items.0.quantity' => __('pos.out_of_stock', ['name' => 'Bread'])]);
        $this->assertSame(0, Sale::count());

        $this->actingAs($user)->post(route('pos.sales.store'), $this->payload(
            [['product_id' => $bread->id, 'quantity' => 1], ['product_id' => $kit->id, 'quantity' => 1]],
            [['method' => 'cash', 'amount' => 232]],
        ))->assertSessionHasNoErrors();

        Setting::store(['out_of_stock' => 'warn']);
        $this->actingAs($user)->post(route('pos.sales.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame(2, Sale::count());
    }

    public function test_price_check_finds_by_code_with_stock_and_lists_variants_alone(): void
    {
        $user = $this->user();
        $this->open($user);
        $soda = $this->product(['name' => 'Soda', 'barcode' => '7501', 'price_cents' => 1500]);
        $soda->movements()->create(['store_id' => $this->store->id, 'type' => 'receipt', 'quantity' => 4000, 'occurred_at' => now()]);
        $shirt = $this->product(['name' => 'Shirt']);
        $this->product(['name' => 'Shirt M', 'parent_id' => $shirt->id]);

        $this->actingAs($user)->get(route('pos.index', ['price_check' => '7501']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('outOfStock', 'warn')
                ->reloadOnly('priceCheck', fn (Assert $reloaded) => $reloaded
                    ->where('priceCheck.0.id', $soda->id)
                    ->where('priceCheck.0.price_cents', 1500)
                    ->where('priceCheck.0.stock', 4000)));

        $this->actingAs($user)->get(route('pos.index', ['price_check' => 'Shirt']))
            ->assertInertia(fn (Assert $page) => $page->reloadOnly('priceCheck', fn (Assert $reloaded) => $reloaded
                ->has('priceCheck', 1)
                ->where('priceCheck.0.name', 'Shirt M')));
    }
}
