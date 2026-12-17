<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Wholesale becomes any number of quantity tiers; the single wholesale price moves to the first tier.
     */
    public function up(): void
    {
        Schema::create('product_price_tiers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('product_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('min_quantity');
            $table->bigInteger('price_cents');
            $table->timestamps();

            $table->unique(['product_id', 'min_quantity']);
        });

        $now = now();
        DB::table('products')->whereNotNull('wholesale_price_cents')->whereNotNull('wholesale_min_quantity')
            ->orderBy('id')
            ->each(fn (object $product) => DB::table('product_price_tiers')->insert([
                'id' => (string) Str::uuid7(),
                'product_id' => $product->id,
                'min_quantity' => $product->wholesale_min_quantity,
                'price_cents' => $product->wholesale_price_cents,
                'created_at' => $now,
                'updated_at' => $now,
            ]));

        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['wholesale_price_cents', 'wholesale_min_quantity']));
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->bigInteger('wholesale_price_cents')->nullable()->after('price_cents');
            $table->bigInteger('wholesale_min_quantity')->nullable()->after('wholesale_price_cents');
        });

        // Only the lowest tier fits back in the old columns.
        DB::table('product_price_tiers')->orderByDesc('min_quantity')->get()
            ->each(fn (object $tier) => DB::table('products')->where('id', $tier->product_id)->update([
                'wholesale_price_cents' => $tier->price_cents,
                'wholesale_min_quantity' => $tier->min_quantity,
            ]));

        Schema::dropIfExists('product_price_tiers');
    }
};
