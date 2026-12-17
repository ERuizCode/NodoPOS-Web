<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\Device;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\Store;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\ReportService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SyncPushTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private Register $register;

    private Device $device;

    private string $token;

    private User $cashier;

    private Product $widget;

    private Product $gadget;

    private string $openingId;

    private string $customerId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->store = Store::factory()->create(['code' => 'T01']);
        $this->register = Register::factory()->create(['store_id' => $this->store->id, 'code' => 'C01']);
        $this->device = Device::create(['register_id' => $this->register->id, 'name' => 'PC']);
        $this->token = $this->device->createToken('sync', ['sync'])->plainTextToken;
        $this->cashier = User::factory()->create();
        $this->cashier->assignStores([$this->store->id]);
        $this->widget = Product::factory()->create(['price_cents' => 11600, 'tax_rate' => 1600]);
        $this->gadget = Product::factory()->create(['price_cents' => 5000, 'tax_rate' => 0]);
        $this->openingId = (string) Str::uuid();
        $this->customerId = (string) Str::uuid();
    }

    /** @param  array<string, mixed>  $payload */
    private function push(array $payload, ?string $token = null): TestResponse
    {
        return $this->withToken($token ?? $this->token)->postJson('/api/sync/push', $payload);
    }

    /** @return array<int, string> */
    private function statuses(TestResponse $response, string $key): array
    {
        return array_column($response->json("results.$key"), 'status');
    }

    /**
     * One line sale; prices include tax. $payments: [method, amount, tendered|null] rows.
     *
     * @param  array<int, array{0: string, 1: int, 2?: int|null}>  $payments
     * @param  array<string, mixed>  $over
     * @return array<string, mixed>
     */
    private function sale(int $sequence, Product $product, int $quantity, array $payments, int $percent = 0, array $over = []): array
    {
        $gross = (int) round($product->price_cents * $quantity / 1000);
        $discount = (int) round($gross * $percent / 100);
        $total = $gross - $discount;

        return array_replace([
            'id' => (string) Str::uuid(),
            'user_id' => $this->cashier->id,
            'customer_id' => null,
            'register_opening_id' => null,
            'receipt_number' => sprintf('T01-C01-%06d', $sequence),
            'sequence' => $sequence,
            'sold_at' => '2026-12-10T18:00:00Z',
            'subtotal_cents' => $gross,
            'discount_cents' => $discount,
            'tax_cents' => (int) round($total * $product->tax_rate / (10000 + $product->tax_rate)),
            'total_cents' => $total,
            'status' => 'completed',
            'items' => [[
                'id' => (string) Str::uuid(),
                'product_id' => $product->id,
                'product_name' => $product->name,
                'quantity' => $quantity,
                'unit_price_cents' => $product->price_cents,
                'discount_cents' => $discount,
                'tax_rate' => $product->tax_rate,
                'tax_cents' => (int) round($total * $product->tax_rate / (10000 + $product->tax_rate)),
                'line_total_cents' => $total,
            ]],
            'payments' => array_map(fn (array $p) => [
                'id' => (string) Str::uuid(),
                'method' => $p[0],
                'amount_cents' => $p[1],
                'tendered_cents' => $p[2] ?? null,
                'change_cents' => ($p[2] ?? $p[1]) - $p[1],
            ], $payments),
        ], $over);
    }

    /** @return array<string, mixed> */
    private function movement(string $type, Product $product, int $quantity, ?string $saleId = null): array
    {
        return [
            'id' => (string) Str::uuid(),
            'product_id' => $product->id,
            'user_id' => $this->cashier->id,
            'type' => $type,
            'quantity' => $quantity,
            'source_type' => $saleId === null ? null : 'sale',
            'source_id' => $saleId,
            'occurred_at' => '2026-12-10T18:00:00Z',
        ];
    }

    /**
     * The offline day. Sales: cash with change (5000), card (11600), mixed with 10% off (20880), and one that is cancelled later (10000).
     *
     * @return array<string, mixed>
     */
    private function day(): array
    {
        $open = ['register_opening_id' => $this->openingId];
        $cash = $this->sale(1, $this->gadget, 1000, [['cash', 5000, 10000]], 0, $open);
        $card = $this->sale(2, $this->widget, 1000, [['card', 11600]], 0, ['customer_id' => $this->customerId] + $open);
        $mixed = $this->sale(3, $this->widget, 2000, [['card', 10000], ['cash', 10880, 11000]], 10, $open);
        $later = $this->sale(4, $this->gadget, 2000, [['cash', 10000]], 0, $open);

        return [
            'customers' => [['id' => $this->customerId, 'name' => 'Ana', 'email' => 'ana@example.com']],
            'register_openings' => [['id' => $this->openingId, 'user_id' => $this->cashier->id, 'opening_float_cents' => 10000, 'opened_at' => '2026-12-10T14:00:00Z']],
            'sales' => [$cash, $card, $mixed, $later],
            'register_closings' => [[
                'id' => (string) Str::uuid(), 'register_opening_id' => $this->openingId, 'user_id' => $this->cashier->id,
                'expected_cash_cents' => 25880, 'counted_cash_cents' => 25880, 'difference_cents' => 0,
                'sales_total_cents' => 37480, 'cash_total_cents' => 15880, 'card_total_cents' => 21600, 'transfer_total_cents' => 0,
                'closed_at' => '2026-12-10T23:00:00Z',
            ]],
            'inventory_movements' => [
                $this->movement('sale', $this->gadget, -1000, $cash['id']),
                $this->movement('sale', $this->widget, -1000, $card['id']),
                $this->movement('sale', $this->widget, -2000, $mixed['id']),
                $this->movement('sale', $this->gadget, -2000, $later['id']),
            ],
        ];
    }

    /** @return array<string, int> product id => stock */
    private function stock(): array
    {
        return app(InventoryService::class)->stockQuery($this->store)->get()->mapWithKeys(fn ($p) => [$p->id => (int) $p->stock])->all();
    }

    public function test_full_offline_day_is_accepted_and_matches_web_totals(): void
    {
        $day = $this->day();
        $response = $this->push($day)->assertOk();
        $response->assertJsonPath('counts', ['accepted' => 11, 'duplicate' => 0, 'rejected' => 0]);

        // Later the register cancels the fourth sale and returns its stock.
        $later = $day['sales'][3];
        $cancelled = array_replace($later, ['status' => 'cancelled', 'cancelled_at' => '2026-12-10T20:00:00Z', 'cancelled_by' => $this->cashier->id, 'cancellation_reason' => 'mistake']);
        $second = $this->push([
            'sales' => [$cancelled],
            'inventory_movements' => [$this->movement('return', $this->gadget, 2000, $later['id'])],
        ])->assertOk();
        $second->assertJsonPath('counts', ['accepted' => 2, 'duplicate' => 0, 'rejected' => 0]);

        $this->assertSame(4, Sale::count());
        $this->assertSame(4, SaleItem::count());
        $this->assertSame(5, SalePayment::count());
        $this->assertSame('cancelled', Sale::find($later['id'])->status);
        $this->assertSame($this->store->id, Sale::find($later['id'])->store_id);
        $this->assertSame($this->register->id, Sale::find($later['id'])->register_id);
        $this->assertSame('closed', RegisterOpening::find($this->openingId)->status);
        $this->assertSame(120, SalePayment::query()->where('amount_cents', 10880)->value('change_cents'));
        $this->assertEquals([$this->gadget->id => -1000, $this->widget->id => -3000], $this->stock());
        $this->assertNotNull($this->device->fresh()->last_synced_at);

        [$from, $to] = app(ReportService::class)->rangeFromInput('2026-12-10', '2026-12-10');
        $report = app(ReportService::class)->salesByDay([$this->store->id], $from, $to);
        $this->assertSame(3, $report['rows'][0]['tickets']);
        $this->assertSame(37480, $report['totals']['total_cents']);
        $this->assertSame(39800, $report['totals']['subtotal_cents']);
        $this->assertSame(2320, $report['totals']['discount_cents']);
        $this->assertSame(4480, $report['totals']['tax_cents']);
        $this->assertSame(1, $report['totals']['cancelled_count']);
        $this->assertSame(10000, $report['totals']['cancelled_cents']);
    }

    public function test_cancelling_a_sale_that_already_has_returns_is_rejected(): void
    {
        $opening = ['register_opening_id' => $this->openingId];
        $sale = $this->sale(1, $this->gadget, 2000, [['cash', 10000]], 0, $opening);

        $this->push([
            'register_openings' => [['id' => $this->openingId, 'user_id' => $this->cashier->id, 'opening_float_cents' => 0, 'opened_at' => '2026-12-10T14:00:00Z']],
            'sales' => [$sale],
        ])->assertOk();

        SaleReturn::create([
            'sale_id' => $sale['id'], 'store_id' => $this->store->id, 'register_id' => $this->register->id,
            'register_opening_id' => $this->openingId, 'user_id' => $this->cashier->id,
            'returned_at' => now(), 'reason' => 'damaged', 'total_cents' => 2500, 'tax_cents' => 0,
        ]);

        $cancelled = array_replace($sale, ['status' => 'cancelled', 'cancelled_at' => '2026-12-10T20:00:00Z', 'cancelled_by' => $this->cashier->id, 'cancellation_reason' => 'mistake']);
        $response = $this->push(['sales' => [$cancelled]])->assertOk();

        $this->assertSame(['rejected'], $this->statuses($response, 'sales'));
        $response->assertJsonPath('results.sales.0.error', 'sync.push.has_returns');
        $this->assertSame('completed', Sale::find($sale['id'])->status);
    }

    public function test_repushing_the_same_payload_is_all_duplicate(): void
    {
        $day = $this->day();
        $this->push($day)->assertOk();
        $rows = [Customer::count(), Sale::count(), SaleItem::count(), SalePayment::count(), InventoryMovement::count()];
        $stock = $this->stock();

        $this->push($day)->assertOk()->assertJsonPath('counts', ['accepted' => 0, 'duplicate' => 11, 'rejected' => 0]);

        $this->assertSame($rows, [Customer::count(), Sale::count(), SaleItem::count(), SalePayment::count(), InventoryMovement::count()]);
        $this->assertSame($stock, $this->stock());
    }

    public function test_sale_status_transitions(): void
    {
        $sale = $this->sale(1, $this->gadget, 1000, [['cash', 5000]]);
        $this->push(['register_openings' => $this->day()['register_openings'], 'sales' => [$sale]])->assertOk();

        $cancelled = array_replace($sale, ['status' => 'cancelled', 'cancelled_at' => '2026-12-10T20:00:00Z', 'cancelled_by' => $this->cashier->id, 'cancellation_reason' => 'mistake']);
        $this->assertSame(['accepted'], $this->statuses($this->push(['sales' => [$cancelled]]), 'sales'));
        $this->assertSame('mistake', Sale::find($sale['id'])->cancellation_reason);

        $back = $this->push(['sales' => [$sale]])->assertOk();
        $this->assertSame(['rejected'], $this->statuses($back, 'sales'));
        $back->assertJsonPath('results.sales.0.error', 'sync.push.invalid_transition');

        $changed = $this->push(['sales' => [array_replace($cancelled, ['total_cents' => 1, 'subtotal_cents' => 1])]])->assertOk();
        $changed->assertJsonPath('results.sales.0.error', 'sync.push.conflict');
        $this->assertSame(5000, Sale::find($sale['id'])->total_cents);
    }

    public function test_changed_total_on_existing_completed_sale_is_rejected(): void
    {
        $sale = $this->sale(1, $this->gadget, 1000, [['cash', 5000]]);
        $this->push(['sales' => [$sale]])->assertOk();

        $response = $this->push(['sales' => [array_replace($sale, ['total_cents' => 9999, 'subtotal_cents' => 9999])]])->assertOk();

        $response->assertJsonPath('results.sales.0.status', 'rejected');
        $this->assertSame(5000, Sale::find($sale['id'])->total_cents);
    }

    public function test_business_checks_reject_bad_sales(): void
    {
        $deleted = Product::factory()->create(['price_cents' => 1000, 'tax_rate' => 0]);
        $deleted->delete();
        $outsider = User::factory()->create();
        $outsider->assignStores([Register::factory()->create()->store_id]);
        $foreignOpening = RegisterOpening::create([
            'store_id' => Register::factory()->create()->store_id, 'register_id' => Register::factory()->create()->id,
            'user_id' => $outsider->id, 'opening_float_cents' => 0, 'opened_at' => now(), 'status' => 'open',
        ]);
        $first = $this->sale(1, $this->gadget, 1000, [['cash', 5000]]);

        $badTotals = $this->sale(2, $this->gadget, 1000, [['cash', 5000]], 0, ['total_cents' => 4000]);
        $short = $this->sale(3, $this->gadget, 1000, [['cash', 4000]]);
        $unknown = $this->sale(4, $this->gadget, 1000, [['cash', 5000]]);
        $unknown['items'][0]['product_id'] = (string) Str::uuid();
        $softDeleted = $this->sale(5, $deleted, 1000, [['cash', 1000]]);
        $otherStore = $this->sale(6, $this->gadget, 1000, [['cash', 5000]], 0, ['user_id' => $outsider->id]);
        $otherOpening = $this->sale(7, $this->gadget, 1000, [['cash', 5000]], 0, ['register_opening_id' => $foreignOpening->id]);
        $dupReceipt = $this->sale(1, $this->gadget, 1000, [['cash', 5000]]);
        $badChange = $this->sale(9, $this->gadget, 1000, [['cash', 5000, 10000]]);
        $badChange['payments'][0]['change_cents'] = 1;

        $response = $this->push(['register_openings' => $this->day()['register_openings'], 'sales' => [
            $first, $badTotals, $short, $unknown, $softDeleted, $otherStore, $otherOpening, $dupReceipt, $badChange,
        ]])->assertOk();

        $this->assertSame(
            ['accepted', 'rejected', 'rejected', 'rejected', 'accepted', 'rejected', 'rejected', 'rejected', 'rejected'],
            $this->statuses($response, 'sales'),
        );
        $this->assertSame([
            null, 'sync.push.inconsistent_totals', 'sync.push.payments_short', 'sync.push.unknown_product', null,
            'sync.push.user_not_in_store', 'sync.push.unknown_reference', 'sync.push.duplicate_receipt', 'sync.push.invalid_payment',
        ], array_map(fn ($r) => $r['error'] ?? null, $response->json('results.sales')));
        $this->assertSame(2, Sale::count());
    }

    public function test_one_bad_sale_does_not_block_the_good_ones(): void
    {
        $bad = $this->sale(2, $this->gadget, 1000, [['cash', 5000]], 0, ['user_id' => (string) Str::uuid()]);

        $response = $this->push(['sales' => [
            $this->sale(1, $this->gadget, 1000, [['cash', 5000]]), $bad, $this->sale(3, $this->gadget, 1000, [['cash', 5000]]),
        ]])->assertOk();

        $this->assertSame(['accepted', 'rejected', 'accepted'], $this->statuses($response, 'sales'));
        $response->assertJsonPath('counts', ['accepted' => 2, 'duplicate' => 0, 'rejected' => 1]);
        $this->assertSame(2, Sale::count());
    }

    public function test_existing_customer_is_not_updated_and_new_one_reaches_other_stores(): void
    {
        $existing = Customer::factory()->create(['name' => 'Server name']);
        $new = (string) Str::uuid();

        $response = $this->push(['customers' => [
            ['id' => $existing->id, 'name' => 'Register name'],
            ['id' => $new, 'name' => 'Walk-in'],
        ]])->assertOk();

        $this->assertSame(['duplicate', 'accepted'], $this->statuses($response, 'customers'));
        $this->assertSame('Server name', $existing->fresh()->name);
        $this->assertGreaterThan(0, Customer::find($new)->change_number);

        $other = Device::create(['register_id' => Register::factory()->create()->id, 'name' => 'Other']);
        $otherToken = $other->createToken('sync', ['sync'])->plainTextToken;
        $pulled = $this->withToken($otherToken)->getJson('/api/sync/pull?since=0')->assertOk()->json('changes.customers');
        $this->assertContains($new, array_column($pulled, 'id'));
    }

    public function test_movement_rules(): void
    {
        $sale = $this->sale(1, $this->gadget, 1000, [['cash', 5000]]);
        $this->push(['sales' => [$sale]])->assertOk();

        $response = $this->push(['inventory_movements' => [
            $this->movement('adjustment', $this->gadget, 3000),
            $this->movement('receipt', $this->gadget, 3000),
            $this->movement('sale', $this->gadget, 1000),
            $this->movement('sale', $this->gadget, -1000, (string) Str::uuid()),
            array_replace($this->movement('adjustment', $this->gadget, 1000), ['product_id' => (string) Str::uuid()]),
        ]])->assertOk();

        $this->assertSame(
            ['accepted', 'rejected', 'rejected', 'rejected', 'rejected'],
            $this->statuses($response, 'inventory_movements'),
        );
        $this->assertSame(
            [null, 'sync.push.type_not_allowed', 'sync.push.invalid_quantity', 'sync.push.unknown_reference', 'sync.push.unknown_product'],
            array_map(fn ($r) => $r['error'] ?? null, $response->json('results.inventory_movements')),
        );
    }

    /** @param  array<string, mixed>  $sale */
    private function errorOf(array $sale): ?string
    {
        return $this->push(['sales' => [$sale]])->assertOk()->json('results.sales.0.error');
    }

    public function test_receipt_payment_and_total_rules(): void
    {
        $this->assertSame('sync.push.invalid_receipt', $this->errorOf($this->sale(1, $this->gadget, 1000, [['cash', 5000]], 0, ['receipt_number' => 'T09-C09-000001'])));

        $this->assertSame('sync.push.invalid_payment', $this->errorOf($this->sale(2, $this->gadget, 2000, [['cash', 5000], ['cash', 5000]])));
        $card = $this->sale(3, $this->gadget, 1000, [['card', 5000, 6000]]);
        $this->assertSame('sync.push.invalid_payment', $this->errorOf($card));
        $zero = $this->sale(4, $this->gadget, 1000, [['card', 5000], ['transfer', 0]]);
        $this->assertSame('sync.push.invalid_payment', $this->errorOf($zero));

        $badTax = $this->sale(5, $this->widget, 1000, [['card', 11600]]);
        $badTax['tax_cents'] = 1;
        $badTax['items'][0]['tax_cents'] = 1;
        $this->assertSame('sync.push.inconsistent_totals', $this->errorOf($badTax));
        $badDiscount = $this->sale(6, $this->gadget, 1000, [['card', 5000]]);
        $badDiscount['discount_cents'] = 100;
        $this->assertSame('sync.push.inconsistent_totals', $this->errorOf($badDiscount));
        $this->assertSame(0, Sale::count());
    }

    public function test_movement_of_another_register_is_a_conflict(): void
    {
        $movement = $this->movement('adjustment', $this->gadget, 1000);
        InventoryMovement::query()->forceCreate([
            'id' => $movement['id'], 'store_id' => $this->store->id, 'register_id' => Register::factory()->create()->id,
            'product_id' => $this->gadget->id, 'type' => 'adjustment', 'quantity' => 1000, 'occurred_at' => now(),
        ]);

        $this->push(['inventory_movements' => [$movement]])->assertOk()->assertJsonPath('results.inventory_movements.0.error', 'sync.push.conflict');
    }

    public function test_closing_and_cancellation_checks(): void
    {
        $outsider = User::factory()->create();
        $outsider->assignStores([Register::factory()->create()->store_id]);
        $foreign = RegisterOpening::create([
            'store_id' => $this->store->id, 'register_id' => Register::factory()->create()->id,
            'user_id' => $this->cashier->id, 'opening_float_cents' => 0, 'opened_at' => now(), 'status' => 'open',
        ]);
        $closing = $this->day()['register_closings'][0];

        $response = $this->push(['register_closings' => [array_replace($closing, ['register_opening_id' => $foreign->id])]])->assertOk();
        $response->assertJsonPath('results.register_closings.0.error', 'sync.push.unknown_reference');

        $cancelled = ['status' => 'cancelled', 'cancelled_at' => '2026-12-10T20:00:00Z', 'cancelled_by' => $outsider->id, 'cancellation_reason' => 'x'];
        $this->assertSame('sync.push.user_not_in_store', $this->errorOf($this->sale(1, $this->gadget, 1000, [['cash', 5000]], 0, $cancelled)));
        $this->assertSame('sync.push.cancellation_incomplete', $this->errorOf($this->sale(2, $this->gadget, 1000, [['cash', 5000]], 0, ['status' => 'cancelled'])));
    }

    public function test_request_limits(): void
    {
        $sale = $this->sale(1, $this->gadget, 1000, [['cash', 5000]]);

        foreach (['tomorrow' => now()->addDays(3)->toIso8601ZuluString(), 'far future' => '2050-01-01T00:00:00Z', 'not iso' => '2026-12-10 18:00:00'] as $label => $date) {
            $errors = $this->push(['sales' => [array_replace($sale, ['sold_at' => $date])]])->assertStatus(422)->json('errors');
            $this->assertArrayHasKey('sales.0.sold_at', $errors, $label);
        }

        $this->push(['customers' => [['id' => (string) Str::uuid(), 'name' => 'X', 'tax_id' => str_repeat('a', 25)]]])->assertStatus(422);

        $sale['items'][] = $sale['items'][0];
        $this->push(['sales' => [$sale]])->assertStatus(422)->assertJsonStructure(['errors' => ['sales.0.items.1.id']]);
    }

    public function test_more_than_500_records_is_rejected(): void
    {
        $customers = array_map(fn () => ['id' => (string) Str::uuid(), 'name' => 'X'], range(1, 501));

        $this->push(['customers' => $customers])->assertStatus(422)->assertExactJson(['error' => 'sync.too_many_records']);
        $this->assertSame(0, Customer::count());
    }

    public function test_body_store_and_register_are_ignored(): void
    {
        $other = Register::factory()->create();
        $sale = $this->sale(1, $this->gadget, 1000, [['cash', 5000]], 0, ['store_id' => $other->store_id, 'register_id' => $other->id]);

        $this->push(['sales' => [$sale]])->assertOk()->assertJsonPath('counts.accepted', 1);

        $stored = Sale::find($sale['id']);
        $this->assertSame($this->store->id, $stored->store_id);
        $this->assertSame($this->register->id, $stored->register_id);
    }

    public function test_structure_errors_are_validation_keys(): void
    {
        $this->assertSame(['sync.validation.uuid'], $this->push(['sales' => [['id' => 'nope']]])->assertStatus(422)->json()['errors']['sales.0.id']);
    }

    public function test_revoked_device_is_rejected(): void
    {
        $this->device->update(['revoked_at' => now()]);

        $this->push([])->assertStatus(401)->assertExactJson(['error' => 'sync.device_revoked']);
    }
}
