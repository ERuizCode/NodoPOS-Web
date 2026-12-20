<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Services\ReceiptService;
use App\Services\SaleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReceiptTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private Register $register;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->store = Store::factory()->create(['code' => 'T01', 'name' => 'Corner Shop', 'locale' => 'en']);
        $this->register = Register::factory()->create(['store_id' => $this->store->id, 'code' => 'C01']);
    }

    /** @param  array<int, string>  $permissions */
    private function user(array $permissions, ?Store $store = null): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);
        $user->assignStores([($store ?? $this->store)->id]);

        return $user;
    }

    private function sellAs(User $user, ?Register $register = null, ?Store $store = null): Sale
    {
        $opening = RegisterOpening::create([
            'store_id' => ($store ?? $this->store)->id,
            'register_id' => ($register ?? $this->register)->id,
            'user_id' => $user->id,
            'opening_float_cents' => 0,
            'opened_at' => now(),
            'status' => 'open',
        ]);
        $product = Product::factory()->create(['unit' => 'kg', 'price_cents' => 11600, 'tax_rate' => 1600]);

        return app(SaleService::class)->sell(
            $user,
            $opening,
            [['product_id' => $product->id, 'quantity' => 1500, 'discount_type' => 'amount', 'discount_value' => 400]],
            [['method' => 'cash', 'amount' => 17000, 'tendered' => 20000, 'reference' => null]],
            null,
        );
    }

    public function test_receipt_shows_business_name_header_and_footer(): void
    {
        $sale = $this->sellAs($this->user(['sell']));

        $html = view('receipts.sale', ['sale' => $sale])->render();
        $this->assertStringContainsString(e(__('receipts.thanks')), $html);

        Setting::store(['business_name' => 'Abarrotes Lupita', 'receipt_header' => "Open 8-22\n<b>Daily</b>", 'receipt_footer' => 'See you soon']);
        $html = view('receipts.sale', ['sale' => $sale])->render();

        $this->assertStringContainsString('Abarrotes Lupita', $html);
        $this->assertStringContainsString('Open 8-22<br />', $html);
        $this->assertStringContainsString('&lt;b&gt;Daily&lt;/b&gt;', $html);
        $this->assertStringContainsString('See you soon', $html);
        $this->assertStringNotContainsString(e(__('receipts.thanks')), $html);
        app(ReceiptService::class)->render($sale)->output();
    }

    private function closeSessionOf(User $user): void
    {
        RegisterOpening::query()->where('user_id', $user->id)->update(['status' => 'closed']);
    }

    public function test_seller_prints_own_sale_while_session_is_open(): void
    {
        $seller = $this->user(['sell']);
        $sale = $this->sellAs($seller);

        $response = $this->actingAs($seller)->get(route('sales.receipt', $sale));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
    }

    public function test_after_closing_the_session_reprint_permission_is_required(): void
    {
        $seller = $this->user(['sell']);
        $sale = $this->sellAs($seller);
        $this->closeSessionOf($seller);

        $this->actingAs($seller)->get(route('sales.receipt', $sale))->assertForbidden();

        $seller->givePermissionTo('reprint receipts');
        $this->actingAs($seller->fresh())->get(route('sales.receipt', $sale))->assertOk();
    }

    public function test_other_store_receipt_is_forbidden(): void
    {
        $seller = $this->user(['sell', 'reprint receipts']);
        $store2 = Store::factory()->create(['code' => 'T99']);
        $register2 = Register::factory()->create(['store_id' => $store2->id, 'code' => 'C09']);
        $seller2 = $this->user(['sell'], $store2);
        $sale = $this->sellAs($seller2, $register2, $store2);

        $this->actingAs($seller)->get(route('sales.receipt', $sale))->assertForbidden();
    }

    public function test_cancelled_sale_can_still_be_printed(): void
    {
        $seller = $this->user(['sell']);
        $manager = $this->user(['cancel sales', 'reprint receipts']);
        $sale = $this->sellAs($seller);
        app(SaleService::class)->cancel($manager, $sale, 'Customer changed mind');

        $this->actingAs($manager)->get(route('sales.receipt', $sale))->assertOk();
        $this->actingAs($seller)->get(route('sales.receipt', $sale))->assertOk();
    }

    public function test_receipt_view_renders_in_the_store_locale(): void
    {
        $seller = $this->user(['sell']);
        $sale = $this->sellAs($seller)->load(['items.product', 'payments', 'store', 'register', 'user', 'customer']);

        app()->setLocale('en');
        $html = view('receipts.sale', ['sale' => $sale])->render();

        $this->assertStringContainsString($sale->receipt_number, $html);
        $this->assertStringContainsString('Corner Shop', $html);
        $this->assertStringContainsString('$170.00', $html);
        $this->assertStringContainsString('$200.00', $html);
        $this->assertStringContainsString('$30.00', $html);
        $this->assertStringContainsString('Cashier', $html);
        $this->assertStringContainsString('1.5 Kilogram', $html);
        $this->assertStringNotContainsString('CANCELLED', $html);
    }

    public function test_receipt_shows_tax_totals_and_wholesale_savings(): void
    {
        $seller = $this->user(['sell']);
        $opening = RegisterOpening::create([
            'store_id' => $this->store->id,
            'register_id' => $this->register->id,
            'user_id' => $seller->id,
            'opening_float_cents' => 0,
            'opened_at' => now(),
            'status' => 'open',
        ]);
        $product = Product::factory()->create(['unit' => 'piece', 'price_cents' => 2000, 'tax_rate' => 1600]);
        $product->priceTiers()->create(['min_quantity' => 6000, 'price_cents' => 1800]);

        $sale = app(SaleService::class)->sell(
            $seller,
            $opening,
            [['product_id' => $product->id, 'quantity' => 6000, 'discount_type' => 'amount', 'discount_value' => 300]],
            [['method' => 'cash', 'amount' => 10500, 'tendered' => 10500, 'reference' => null]],
            null,
        );

        $this->assertSame(2000, $sale->items->first()->list_price_cents);

        app()->setLocale('en');
        $html = view('receipts.sale', ['sale' => $sale->load(['items.product', 'payments', 'store', 'register', 'user', 'customer'])])->render();

        // 6 x $18.00 - $3.00 = $105.00, tax 16 % included = $14.48; saved $12.00 wholesale + $3.00 discount.
        $this->assertStringContainsString('<s>$20.00</s>', $html);
        $this->assertStringContainsString('Wholesale', $html);
        $this->assertStringContainsString('$90.52', $html);
        $this->assertStringContainsString('$14.48', $html);
        $this->assertStringContainsString('You saved', $html);
        $this->assertStringContainsString('$15.00', $html);
    }

    public function test_cancelled_receipt_view_shows_the_mark(): void
    {
        $seller = $this->user(['sell']);
        $manager = $this->user(['cancel sales']);
        $sale = $this->sellAs($seller);
        $sale = app(SaleService::class)->cancel($manager, $sale, 'Wrong ticket');
        $sale->load(['items.product', 'payments', 'store', 'register', 'user', 'customer']);

        app()->setLocale('en');
        $html = view('receipts.sale', ['sale' => $sale])->render();

        $this->assertStringContainsString('CANCELLED', $html);
        $this->assertStringContainsString('Wrong ticket', $html);
    }

    public function test_locale_is_restored_after_rendering(): void
    {
        $seller = $this->user(['sell']);
        $sale = $this->sellAs($seller);
        app()->setLocale('es');

        app(ReceiptService::class)->render($sale);

        $this->assertSame('es', app()->getLocale());
    }

    public function test_receipt_shows_the_display_timezone(): void
    {
        config(['app.display_timezone' => 'America/Mexico_City']);
        $sale = $this->sellAs($this->user(['sell']));
        $sale->update(['sold_at' => '2026-12-17 00:40:00']);
        $sale->load(['items.product', 'payments', 'store', 'register', 'user', 'customer']);

        $html = view('receipts.sale', ['sale' => $sale])->render();

        $this->assertStringContainsString('16/12/2026 18:40', $html);
    }

    public function test_printing_own_sale_requires_the_sell_permission(): void
    {
        $seller = $this->user(['sell']);
        $sale = $this->sellAs($seller);
        $seller->revokePermissionTo('sell');

        $this->actingAs($seller->fresh())->get(route('sales.receipt', $sale))->assertForbidden();
    }
}
