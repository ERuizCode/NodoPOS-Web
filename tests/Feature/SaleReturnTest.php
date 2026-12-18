<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Store;
use App\Models\User;
use App\Services\ReportService;
use App\Services\SaleReturnService;
use App\Services\SaleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SaleReturnTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private Register $register;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->store = Store::factory()->create(['code' => 'T01', 'locale' => 'en']);
        $this->register = Register::factory()->create(['store_id' => $this->store->id, 'code' => 'C01']);
        $this->product = Product::factory()->create([
            'name' => 'Widget', 'unit' => 'piece', 'price_cents' => 11600, 'tax_rate' => 1600,
        ]);
        $this->product->movements()->create([
            'store_id' => $this->store->id, 'type' => 'receipt', 'quantity' => 10000, 'occurred_at' => now(),
        ]);
    }

    /** @param  array<int, string>  $permissions */
    private function user(array $permissions, ?Store $store = null): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);
        $user->assignStores([($store ?? $this->store)->id]);

        return $user;
    }

    /** Opens a session for $user and sells two Widgets (23200 total, tax included). */
    private function sellTwo(User $user, string $registerCode = 'C01', int $paidCents = 23200): Sale
    {
        $register = $registerCode === 'C01'
            ? $this->register
            : Register::factory()->create(['store_id' => $this->store->id, 'code' => $registerCode]);

        $opening = RegisterOpening::create([
            'store_id' => $this->store->id,
            'register_id' => $register->id,
            'user_id' => $user->id,
            'opening_float_cents' => 0,
            'opened_at' => now(),
            'status' => 'open',
        ]);

        return app(SaleService::class)->sell(
            $user,
            $opening,
            [['product_id' => $this->product->id, 'quantity' => 2000, 'discount_type' => null, 'discount_value' => 0]],
            [['method' => 'cash', 'amount' => $paidCents, 'tendered' => null, 'reference' => null]],
            null,
        );
    }

    private function openFor(User $user, string $registerCode): RegisterOpening
    {
        $register = Register::factory()->create(['store_id' => $this->store->id, 'code' => $registerCode]);

        return RegisterOpening::create([
            'store_id' => $this->store->id,
            'register_id' => $register->id,
            'user_id' => $user->id,
            'opening_float_cents' => 0,
            'opened_at' => now(),
            'status' => 'open',
        ]);
    }

    public function test_partial_return_and_then_the_rest_refund_the_exact_line_total(): void
    {
        $seller = $this->user(['sell']);
        $manager = $this->user(['return sales', 'reprint receipts']);
        $sale = $this->sellTwo($seller);
        $opening = $this->openFor($manager, 'C02');
        $item = $sale->items()->firstOrFail();

        $this->assertSame(8000, $this->product->stockAt($this->store));

        $this->actingAs($manager)->post(route('sales.returns.store', $sale), [
            'reason' => 'Damaged item',
            'items' => [['sale_item_id' => $item->id, 'quantity' => '1']],
        ])->assertRedirect(route('sales.show', $sale));

        $first = SaleReturn::query()->sole();
        $this->assertSame(11600, $first->total_cents);
        $this->assertSame(1600, $first->tax_cents);
        $this->assertSame($this->store->id, $first->store_id);
        $this->assertSame($opening->register_id, $first->register_id);
        $this->assertSame($opening->id, $first->register_opening_id);
        $this->assertSame($manager->id, $first->user_id);
        $this->assertSame('Damaged item', $first->reason);

        $returnItem = $first->items()->sole();
        $this->assertSame(1000, $returnItem->quantity);
        $this->assertSame(11600, $returnItem->total_cents);
        $this->assertSame(1600, $returnItem->tax_cents);

        $movement = InventoryMovement::query()->where('type', 'return')->where('source_type', 'sale_return')->sole();
        $this->assertSame(1000, $movement->quantity);
        $this->assertSame($first->id, $movement->source_id);
        $this->assertSame($this->product->id, $movement->product_id);
        $this->assertSame('Damaged item', $movement->notes);
        $this->assertSame(9000, $this->product->stockAt($this->store));

        $this->actingAs($manager)->get(route('sales.show', $sale))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('sales/Show')
                ->where('sale.items.0.returned_quantity', 1000)
                ->where('sale.items.0.returnable_quantity', 1000)
                ->where('returns.0.id', $first->id)
                ->where('returns.0.total_cents', 11600)
                ->where('returns.0.reason', 'Damaged item')
                ->where('returns.0.user', $manager->name)
                ->where('returns.0.items.0.quantity', 1000)
                ->where('returns.0.items.0.total_cents', 11600)
                ->where('returns.0.receipt_url', route('sales.returns.receipt', ['sale' => $sale, 'saleReturn' => $first]))
                ->where('canReturn', true)
                ->where('hasOpenSession', true));

        // Returning the remaining unit refunds the exact remainder of the line.
        $this->actingAs($manager)->post(route('sales.returns.store', $sale), [
            'reason' => 'Second thoughts',
            'items' => [['sale_item_id' => $item->id, 'quantity' => '1']],
        ])->assertRedirect(route('sales.show', $sale));

        $this->assertSame(23200, (int) SaleReturn::query()->sum('total_cents'));
        $this->assertSame(10000, $this->product->stockAt($this->store));

        $this->actingAs($manager)->get(route('sales.show', $sale))
            ->assertInertia(fn (Assert $page) => $page
                ->has('returns', 2)
                ->where('sale.items.0.returned_quantity', 2000)
                ->where('sale.items.0.returnable_quantity', 0)
                ->where('canReturn', false));
    }

    public function test_invalid_returns_are_rejected(): void
    {
        $seller = $this->user(['sell']);
        $manager = $this->user(['return sales']);
        $sale = $this->sellTwo($seller);
        $item = $sale->items()->firstOrFail();

        // No open session of the returning user at the sale's store.
        $this->actingAs($manager)->post(route('sales.returns.store', $sale), [
            'reason' => 'Damaged item',
            'items' => [['sale_item_id' => $item->id, 'quantity' => '1']],
        ])->assertSessionHasErrors(['items' => __('sale_returns.no_open_session')]);

        $this->openFor($manager, 'C02');

        $this->actingAs($manager)->post(route('sales.returns.store', $sale), [
            'reason' => 'Damaged item',
            'items' => [['sale_item_id' => $item->id, 'quantity' => '3']],
        ])->assertSessionHasErrors(['items.0.quantity' => __('sale_returns.too_many')]);

        $this->actingAs($manager)->post(route('sales.returns.store', $sale), [
            'reason' => 'Damaged item',
            'items' => [['sale_item_id' => $item->id, 'quantity' => '0']],
        ])->assertSessionHasErrors(['items' => __('sale_returns.nothing_to_return')]);

        $this->actingAs($manager)->post(route('sales.returns.store', $sale), [
            'reason' => 'Damaged item',
            'items' => [['sale_item_id' => 'not-an-item', 'quantity' => '1']],
        ])->assertSessionHasErrors(['items.0.sale_item_id' => __('sale_returns.invalid_item')]);

        $this->actingAs($manager)->post(route('sales.returns.store', $sale), [
            'reason' => 'ab',
            'items' => [['sale_item_id' => $item->id, 'quantity' => '-1']],
        ])->assertSessionHasErrors(['reason', 'items.0.quantity']);

        $this->assertSame(0, SaleReturn::count());

        $this->actingAs($manager)->post(route('sales.returns.store', $sale), [
            'reason' => 'Damaged item',
            'items' => [['sale_item_id' => $item->id, 'quantity' => '1']],
        ])->assertSessionHasNoErrors();

        $this->actingAs($manager)->post(route('sales.returns.store', $sale), [
            'reason' => 'Damaged item',
            'items' => [['sale_item_id' => $item->id, 'quantity' => '2']],
        ])->assertSessionHasErrors(['items.0.quantity' => __('sale_returns.too_many')]);

        $this->assertSame(1, SaleReturn::count());
    }

    public function test_permission_and_store_access_are_required(): void
    {
        $seller = $this->user(['sell']);
        $sale = $this->sellTwo($seller);
        $item = $sale->items()->firstOrFail();
        $payload = ['reason' => 'Damaged item', 'items' => [['sale_item_id' => $item->id, 'quantity' => '1']]];

        $this->actingAs($seller)->post(route('sales.returns.store', $sale), $payload)->assertForbidden();

        $foreign = $this->user(['return sales'], Store::factory()->create());
        $this->openFor($foreign, 'C09');
        $this->actingAs($foreign)->post(route('sales.returns.store', $sale), $payload)->assertForbidden();

        $this->assertSame(0, SaleReturn::count());
    }

    public function test_a_sale_is_cancelled_only_while_its_session_is_open(): void
    {
        $seller = $this->user(['sell']);
        $canceller = $this->user(['cancel sales', 'reprint receipts']);
        $sale = $this->sellTwo($seller);
        $sale->registerOpening()->update(['status' => 'closed']);

        // The cash already left that drawer's count; a return books the refund in an open session instead.
        $this->actingAs($canceller)->get(route('sales.show', $sale))
            ->assertInertia(fn (Assert $page) => $page->where('canCancel', false));
        $this->actingAs($canceller)->post(route('sales.cancel', $sale), ['reason' => 'Customer changed mind'])
            ->assertSessionHasErrors(['reason' => __('sales.session_closed')]);
        $this->assertSame('completed', $sale->fresh()->status);
    }

    public function test_pieces_are_returned_whole(): void
    {
        $returner = $this->user(['return sales']);
        $sale = $this->sellTwo($this->user(['sell']));
        $this->openFor($returner, 'C02');

        $this->actingAs($returner)->post(route('sales.returns.store', $sale), [
            'reason' => 'Damaged item',
            'items' => [['sale_item_id' => $sale->items()->firstOrFail()->id, 'quantity' => '0.5']],
        ])->assertSessionHasErrors(['items.0.quantity' => __('pos.whole_quantity')]);
        $this->assertSame(0, SaleReturn::count());
    }

    public function test_a_sale_with_returns_cannot_be_cancelled(): void
    {
        $seller = $this->user(['sell']);
        $returner = $this->user(['return sales']);
        $canceller = $this->user(['cancel sales', 'reprint receipts']);
        $sale = $this->sellTwo($seller);
        $this->openFor($returner, 'C02');
        $item = $sale->items()->firstOrFail();

        app(SaleReturnService::class)->return($returner, $sale, [
            ['sale_item_id' => $item->id, 'quantity' => 1000],
        ], 'Damaged item');

        $this->actingAs($canceller)->post(route('sales.cancel', $sale), ['reason' => 'Customer changed mind'])
            ->assertSessionHasErrors(['reason' => __('sales.has_returns')]);
        $this->assertSame('completed', $sale->fresh()->status);

        $this->actingAs($canceller)->get(route('sales.show', $sale))
            ->assertInertia(fn (Assert $page) => $page->where('canCancel', false));

        $this->expectException(ValidationException::class);
        app(SaleService::class)->cancel($canceller, $sale, 'Customer changed mind');
    }

    public function test_return_receipt_downloads_as_pdf_only_for_its_sale(): void
    {
        $seller = $this->user(['sell']);
        $manager = $this->user(['return sales', 'reprint receipts']);
        $sale = $this->sellTwo($seller);
        $otherSale = $this->sellTwo($this->user(['sell']), 'C02');
        $opening = $this->openFor($manager, 'C03');
        $item = $sale->items()->firstOrFail();

        $return = app(SaleReturnService::class)->return($manager, $sale, [
            ['sale_item_id' => $item->id, 'quantity' => 1000],
        ], 'Damaged item');

        $response = $this->actingAs($manager)->get(route('sales.returns.receipt', ['sale' => $sale, 'saleReturn' => $return]));
        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));

        $this->actingAs($manager)->get(route('sales.returns.receipt', ['sale' => $otherSale, 'saleReturn' => $return]))
            ->assertNotFound();
        $this->assertNotNull($opening);
    }

    public function test_the_returner_prints_their_own_return_receipt_only_while_the_session_is_open(): void
    {
        $sale = $this->sellTwo($this->user(['sell']));
        $returner = $this->user(['return sales']);
        $other = $this->user(['return sales']);
        $opening = $this->openFor($returner, 'C02');
        $this->openFor($other, 'C03');
        $item = $sale->items()->firstOrFail();

        $return = app(SaleReturnService::class)->return($returner, $sale, [
            ['sale_item_id' => $item->id, 'quantity' => 1000],
        ], 'Damaged item');
        $url = route('sales.returns.receipt', ['sale' => $sale, 'saleReturn' => $return]);

        $this->actingAs($returner)->get($url)->assertOk();
        $this->actingAs($returner)->get(route('sales.show', $sale))
            ->assertInertia(fn (Assert $page) => $page->where('returns.0.can_print', true));

        $this->actingAs($other)->get($url)->assertForbidden();
        $this->actingAs($other)->get(route('sales.show', $sale))
            ->assertInertia(fn (Assert $page) => $page->where('returns.0.can_print', false));

        $opening->update(['status' => 'closed']);
        $this->actingAs($returner)->get($url)->assertForbidden();
    }

    public function test_returning_the_rest_refunds_the_exact_remaining_tax(): void
    {
        // Line total 10 cents at 16%: the sale charged 1 cent of tax; two single returns must refund 1 cent, not 2.
        $this->product->update(['price_cents' => 5]);
        $seller = $this->user(['sell']);
        $returner = $this->user(['return sales']);
        $sale = $this->sellTwo($seller, 'C01', 10);
        $this->openFor($returner, 'C02');
        $item = $sale->items()->firstOrFail();
        $this->assertSame(10, $item->line_total_cents);

        foreach ([1, 2] as $ignored) {
            app(SaleReturnService::class)->return($returner, $sale, [
                ['sale_item_id' => $item->id, 'quantity' => 1000],
            ], 'Damaged item');
        }

        $this->assertSame($item->line_total_cents, (int) SaleReturn::query()->sum('total_cents'));
        $this->assertSame($item->tax_cents, (int) SaleReturn::query()->sum('tax_cents'));
    }

    public function test_reports_keep_returns_outside_the_sales_rows(): void
    {
        $sale = $this->sellTwo($this->user(['sell']));
        $returner = $this->user(['return sales']);
        $this->openFor($returner, 'C02');
        $item = $sale->items()->firstOrFail();

        $this->travel(2)->days();
        app(SaleReturnService::class)->return($returner, $sale, [
            ['sale_item_id' => $item->id, 'quantity' => 1000],
        ], 'Damaged item');

        $reports = app(ReportService::class);
        [$from, $to] = $reports->rangeFromInput($today = now(config('app.display_timezone'))->toDateString(), $today);

        // The returner sold nothing in the range but their refund still has a row and reaches the totals.
        $byCashier = $reports->salesByStoreAndCashier([$this->store->id], $from, $to);
        $this->assertCount(1, $byCashier['rows']);
        $this->assertSame($returner->name, $byCashier['rows'][0]['cashier']);
        $this->assertSame(0, $byCashier['rows'][0]['tickets']);
        $this->assertSame(11600, $byCashier['rows'][0]['returns_cents']);
        $this->assertSame(11600, $byCashier['totals']['returns_cents']);

        // The product was sold before the range, so it shows only the return, as negative values.
        $byProduct = $reports->salesByProduct([$this->store->id], $from, $to);
        $this->assertCount(1, $byProduct['rows']);
        $this->assertSame('Widget', $byProduct['rows'][0]['name']);
        $this->assertSame(-1000, $byProduct['rows'][0]['quantity']);
        $this->assertSame(-11600, $byProduct['rows'][0]['amount_cents']);
        $this->assertSame(-11600, $byProduct['totals']['amount_cents']);
    }
}
