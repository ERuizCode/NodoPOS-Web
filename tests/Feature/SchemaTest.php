<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductStore;
use App\Models\Register;
use App\Models\RegisterOpening;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_sale_flow_with_inventory(): void
    {
        $store = Store::create(['code' => 'T01', 'name' => 'Main']);
        $register = Register::create(['store_id' => $store->id, 'code' => 'C01', 'name' => 'Register 1']);
        $user = User::factory()->create();
        $category = Category::create(['name' => 'Drinks']);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Soda', 'price_cents' => 1500, 'tax_rate' => 1600]);
        $other = Product::create(['name' => 'Cheese', 'unit' => 'kg', 'price_cents' => 20000]);
        $price = ProductStore::create(['product_id' => $product->id, 'store_id' => $store->id, 'price_cents' => 1400]);
        $opening = RegisterOpening::create([
            'store_id' => $store->id, 'register_id' => $register->id, 'user_id' => $user->id,
            'opening_float_cents' => 50000, 'opened_at' => now(), 'status' => 'open',
        ]);
        $sale = Sale::create([
            'store_id' => $store->id, 'register_id' => $register->id, 'user_id' => $user->id,
            'register_opening_id' => $opening->id, 'receipt_number' => Sale::receiptNumber($store, $register, 1), 'sequence' => 1,
            'sold_at' => now(), 'subtotal_cents' => 3000, 'total_cents' => 3000, 'status' => 'completed',
        ]);
        foreach ([[$product, 2000], [$other, 1000]] as [$p, $quantity]) {
            SaleItem::create([
                'sale_id' => $sale->id, 'product_id' => $p->id, 'product_name' => $p->name,
                'quantity' => $quantity, 'unit_price_cents' => 1000, 'line_total_cents' => 1500,
            ]);
            $sale->movements()->create([
                'store_id' => $store->id, 'register_id' => $register->id, 'product_id' => $p->id,
                'type' => 'sale', 'quantity' => -$quantity, 'occurred_at' => now(),
            ]);
        }
        SalePayment::create(['sale_id' => $sale->id, 'method' => 'cash', 'amount_cents' => 2000]);
        SalePayment::create(['sale_id' => $sale->id, 'method' => 'card', 'amount_cents' => 1000]);
        InventoryMovement::create([
            'store_id' => $store->id, 'product_id' => $product->id, 'type' => 'receipt',
            'quantity' => 10000, 'occurred_at' => now(),
        ]);

        $this->assertSame('T01-C01-000001', $sale->receipt_number);
        $this->assertSame(8000, $product->stockAt($store));
        $this->assertSame(-1000, $other->stockAt($store->id));
        $this->assertTrue($product->category->is($category));
        $this->assertTrue($product->storePrices->first()->is($price));
        $this->assertTrue($store->registers->first()->is($register));
        $this->assertTrue($opening->sales->first()->is($sale));
        $this->assertCount(2, $sale->items);
        $this->assertCount(2, $sale->payments);
        $this->assertCount(2, $sale->movements);
        $this->assertTrue($sale->movements->first()->source->is($sale));

        $sale->delete();

        $this->assertSame(0, SaleItem::count());
        $this->assertSame(0, SalePayment::count());
    }

    public function test_catalogs_get_a_change_number_on_create_and_delete(): void
    {
        $product = Product::create(['name' => 'Soda', 'price_cents' => 1500]);
        $created = $product->change_number;

        $product->delete();

        $this->assertGreaterThan(0, $created);
        $this->assertGreaterThan($created, Product::withTrashed()->find($product->id)->change_number);
    }

    public function test_assign_stores_bumps_change_number_and_keeps_the_pivot(): void
    {
        $user = User::factory()->create();
        $a = Store::create(['code' => 'T01', 'name' => 'A']);
        $b = Store::create(['code' => 'T02', 'name' => 'B']);
        $before = $user->change_number;

        $user->assignStores([$a->id, $b->id]);
        $after = $user->fresh()->change_number;
        $user->assignStores([$b->id]);

        $this->assertGreaterThan($before, $after);
        $this->assertGreaterThan($after, $user->fresh()->change_number);
        $this->assertSame([$b->id], $user->stores()->pluck('stores.id')->all());
    }

    public function test_the_full_seeder_is_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::where('email', 'admin@nodopos.test')->firstOrFail();
        $other = Store::create(['code' => 'T02', 'name' => 'Sucursal', 'locale' => 'es']);
        $admin->stores()->attach($other->id);
        $number = $admin->fresh()->change_number;

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(1, Store::where('code', 'T01')->count());
        $this->assertSame(1, Register::count());
        // Seeding again neither removes stores assigned later nor marks a false change.
        $this->assertEqualsCanonicalizing(['T01', 'T02'], $admin->stores()->pluck('code')->all());
        $this->assertSame($number, $admin->fresh()->change_number);
    }
}
