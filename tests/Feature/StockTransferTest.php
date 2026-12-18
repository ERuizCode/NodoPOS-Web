<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StockTransferTest extends TestCase
{
    use RefreshDatabase;

    private Store $origin;

    private Store $destination;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->origin = Store::factory()->create(['code' => 'T01']);
        $this->destination = Store::factory()->create(['code' => 'T02']);
    }

    /** @param  array<int, Store>  $stores */
    private function user(array $stores, string $role = 'warehouse'): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $user->assignStores(array_map(fn (Store $store) => $store->id, $stores));

        return $user;
    }

    private function product(int $stock, string $unit = 'piece'): Product
    {
        $product = Product::factory()->create(['unit' => $unit, 'price_cents' => 1000, 'tax_rate' => 0]);
        $product->movements()->create([
            'store_id' => $this->origin->id, 'type' => 'receipt', 'quantity' => $stock, 'occurred_at' => now(),
        ]);

        return $product;
    }

    private function send(User $user, array $items): StockTransfer
    {
        $this->actingAs($user)->post(route('transfers.store'), [
            'from_store_id' => $this->origin->id,
            'to_store_id' => $this->destination->id,
            'notes' => 'Weekly restock',
            'items' => $items,
        ])->assertSessionHasNoErrors();

        return StockTransfer::query()->latest('id')->firstOrFail();
    }

    public function test_sending_moves_stock_out_and_receiving_records_differences(): void
    {
        $sender = $this->user([$this->origin]);
        $receiver = $this->user([$this->destination]);
        $water = $this->product(10000);
        $rice = $this->product(5000, 'kg');

        $transfer = $this->send($sender, [
            ['product_id' => $water->id, 'quantity' => '4'],
            ['product_id' => $rice->id, 'quantity' => '2.5'],
        ]);

        $this->assertSame('sent', $transfer->status);
        $this->assertSame(6000, $water->stockAt($this->origin));
        $this->assertSame(2500, $rice->stockAt($this->origin));
        $this->assertSame(0, $water->stockAt($this->destination));

        // The sender cannot confirm the arrival; only the destination can.
        $this->actingAs($sender)->post(route('transfers.receive', $transfer), ['items' => []])->assertForbidden();

        $items = $transfer->items()->get()->keyBy('product_id');
        $this->actingAs($receiver)->post(route('transfers.receive', $transfer), ['items' => [
            ['id' => $items[$water->id]->id, 'received' => '3'],
            ['id' => $items[$rice->id]->id, 'received' => '2.5'],
        ]])->assertRedirect(route('transfers.show', $transfer));

        $transfer->refresh();
        $this->assertSame('received', $transfer->status);
        $this->assertSame($receiver->id, $transfer->received_by);
        $this->assertSame(3000, $water->stockAt($this->destination));
        $this->assertSame(2500, $rice->stockAt($this->destination));
        $this->assertSame(3000, $items[$water->id]->fresh()->quantity_received);
        $this->assertSame(4, InventoryMovement::query()->where('type', 'transfer')->where('source_type', 'stock_transfer')->count());

        // A received transfer cannot be received or cancelled again.
        $this->actingAs($receiver)->post(route('transfers.receive', $transfer), ['items' => [
            ['id' => $items[$water->id]->id, 'received' => '1'],
        ]])->assertSessionHasErrors(['transfer' => __('transfers.not_sent')]);
        $this->actingAs($sender)->post(route('transfers.cancel', $transfer))
            ->assertSessionHasErrors(['transfer' => __('transfers.not_sent')]);

        $this->actingAs($receiver)->get(route('transfers.show', $transfer))
            ->assertInertia(fn (Assert $page) => $page
                ->component('transfers/Show')
                ->where('canReceive', false)
                ->has('transfer.items', 2));
    }

    public function test_received_quantities_are_validated(): void
    {
        $sender = $this->user([$this->origin]);
        $receiver = $this->user([$this->destination]);
        $water = $this->product(10000);
        $transfer = $this->send($sender, [['product_id' => $water->id, 'quantity' => '4']]);
        $item = $transfer->items()->sole();

        $this->actingAs($receiver)->post(route('transfers.receive', $transfer), ['items' => [
            ['id' => $item->id, 'received' => '5'],
        ]])->assertSessionHasErrors(['items.0.received' => __('transfers.too_many')]);

        $this->actingAs($receiver)->post(route('transfers.receive', $transfer), ['items' => [
            ['id' => $item->id, 'received' => '1.5'],
        ]])->assertSessionHasErrors(['items.0.received' => __('pos.whole_quantity')]);

        $other = $this->send($sender, [['product_id' => $water->id, 'quantity' => '1']]);
        $this->actingAs($receiver)->post(route('transfers.receive', $transfer), ['items' => [
            ['id' => $other->items()->sole()->id, 'received' => '1'],
        ]])->assertSessionHasErrors(['items.0.received' => __('transfers.invalid_item')]);

        // Every line must be confirmed: a missing one is not taken as fully received.
        $two = $this->send($sender, [['product_id' => $water->id, 'quantity' => '1'], ['product_id' => $this->product(5)->id, 'quantity' => '1']]);
        $this->actingAs($receiver)->post(route('transfers.receive', $two), ['items' => [
            ['id' => $two->items()->firstOrFail()->id, 'received' => '1'],
        ]])->assertSessionHasErrors(['items' => __('transfers.missing_items')]);
        $this->assertSame('sent', $two->fresh()->status);

        // Nothing arrived: the transfer is received with zero and no stock enters.
        $this->actingAs($receiver)->post(route('transfers.receive', $transfer), ['items' => [
            ['id' => $item->id, 'received' => '0'],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(0, $water->stockAt($this->destination));
    }

    public function test_cancelling_returns_the_goods_to_the_origin(): void
    {
        $sender = $this->user([$this->origin]);
        $water = $this->product(10000);
        $transfer = $this->send($sender, [['product_id' => $water->id, 'quantity' => '4']]);

        $this->actingAs($this->user([$this->destination]))->post(route('transfers.cancel', $transfer))->assertForbidden();

        $this->actingAs($sender)->post(route('transfers.cancel', $transfer))->assertRedirect();

        $this->assertSame('cancelled', $transfer->fresh()->status);
        $this->assertSame(10000, $water->stockAt($this->origin));
        $this->assertSame(0, $water->stockAt($this->destination));
    }

    public function test_create_lists_origin_products_with_images_and_ranks_exact_barcode_first(): void
    {
        $user = $this->user([$this->origin]);
        $byName = Product::factory()->create([
            'name' => 'AAA 7501000000002 loose',
            'barcode' => '9990000000008',
            'sku' => 'SKU-NAME',
        ]);
        $exact = Product::factory()->create([
            'name' => 'ZZZ exact',
            'barcode' => '7501000000002',
            'sku' => 'SKU-EXACT',
            'image_path' => 'products/exact.webp',
        ]);
        foreach ([$exact, $byName] as $product) {
            $product->movements()->create([
                'store_id' => $this->origin->id,
                'type' => 'receipt',
                'quantity' => 3000,
                'occurred_at' => now(),
            ]);
        }

        $this->actingAs($user)->get(route('transfers.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('transfers/Create')
                ->count('results', 2)
                ->where('results.0.id', $byName->id)
                ->where('results.0.stock', 3000)
                ->where('results.0.image_url', null)
                ->where('results.1.id', $exact->id)
                ->where('results.1.image_url', Storage::disk('public')->url('products/exact.webp')));

        $this->actingAs($user)->get(route('transfers.create', ['search' => '7501000000002']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('results.0.id', $exact->id)
                ->where('results.1.id', $byName->id));
    }

    public function test_sending_rules_and_permissions(): void
    {
        $water = $this->product(10000);
        $sender = $this->user([$this->origin]);

        $this->actingAs($sender)->post(route('transfers.store'), [
            'from_store_id' => $this->origin->id, 'to_store_id' => $this->origin->id,
            'items' => [['product_id' => $water->id, 'quantity' => '1']],
        ])->assertSessionHasErrors('to_store_id');

        // Sending needs access to the origin store.
        $this->actingAs($this->user([$this->destination]))->post(route('transfers.store'), [
            'from_store_id' => $this->origin->id, 'to_store_id' => $this->destination->id,
            'items' => [['product_id' => $water->id, 'quantity' => '1']],
        ])->assertSessionHasErrors(['from_store_id' => __('common.store_not_allowed')]);

        $cashier = $this->user([$this->origin], 'cashier');
        $this->actingAs($cashier)->get(route('transfers.index'))->assertForbidden();
        $this->actingAs($cashier)->post(route('transfers.store'), [])->assertForbidden();

        $transfer = $this->send($sender, [['product_id' => $water->id, 'quantity' => '1']]);
        $outsider = $this->user([Store::factory()->create()]);
        $this->actingAs($outsider)->get(route('transfers.show', $transfer))->assertForbidden();

        // Both ends list it; the destination may receive it.
        $receiver = $this->user([$this->destination]);
        $this->actingAs($receiver)->get(route('transfers.index'))
            ->assertInertia(fn (Assert $page) => $page->has('transfers.data', 1));
        $this->actingAs($receiver)->get(route('transfers.show', $transfer))
            ->assertInertia(fn (Assert $page) => $page->where('canReceive', true)->where('canCancel', false));
        $this->actingAs($outsider)->get(route('transfers.index'))
            ->assertInertia(fn (Assert $page) => $page->has('transfers.data', 0));
    }
}
