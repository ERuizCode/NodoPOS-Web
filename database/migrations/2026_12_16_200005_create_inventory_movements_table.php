<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('store_id')->constrained('stores');
            $table->foreignUuid('register_id')->nullable()->constrained('registers');
            $table->foreignUuid('product_id')->constrained('products');
            $table->foreignUuid('user_id')->nullable()->constrained('users');
            $table->string('type', 20);
            $table->bigInteger('quantity');
            $table->nullableUuidMorphs('source');
            $table->text('notes')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['product_id', 'store_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
    }
};
