<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();
            $table->unsignedBigInteger('change_number')->default(0)->index();
            $table->softDeletes();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('category_id')->nullable()->constrained('categories');
            $table->string('barcode', 50)->nullable()->index();
            $table->string('sku', 50)->nullable()->index();
            $table->string('name')->index();
            $table->text('description')->nullable();
            $table->string('unit', 20)->default('piece');
            $table->unsignedBigInteger('price_cents');
            $table->unsignedInteger('tax_rate')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unsignedBigInteger('change_number')->default(0)->index();
            $table->softDeletes();
        });

        // Has softDeletes so that removing a per-store price travels as a delete in the pull.
        Schema::create('product_store', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('product_id')->constrained('products');
            $table->foreignUuid('store_id')->constrained('stores');
            $table->unsignedBigInteger('price_cents')->nullable();
            $table->bigInteger('min_stock')->default(0);
            $table->timestamps();
            $table->unsignedBigInteger('change_number')->default(0)->index();
            $table->softDeletes();

            $table->unique(['product_id', 'store_id']);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('tax_id', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('address')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unsignedBigInteger('change_number')->default(0)->index();
            $table->softDeletes();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('tax_id', 20)->nullable();
            $table->string('contact_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('address')->nullable();
            $table->timestamps();
            $table->unsignedBigInteger('change_number')->default(0)->index();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('product_store');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
    }
};
