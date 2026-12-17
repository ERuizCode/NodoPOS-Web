<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A kit is a product made of other products: selling it moves the components' stock, not its own.
     */
    public function up(): void
    {
        Schema::create('product_kit_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('kit_id')->constrained('products')->cascadeOnDelete();
            $table->foreignUuid('component_id')->constrained('products');
            // Thousandths of the component per unit of the kit.
            $table->bigInteger('quantity');
            $table->timestamps();

            $table->unique(['kit_id', 'component_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_kit_items');
    }
};
