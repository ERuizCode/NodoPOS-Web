<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_movements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('store_id')->constrained('stores');
            $table->foreignUuid('register_id')->constrained('registers');
            $table->foreignUuid('register_opening_id')->constrained('register_openings');
            $table->foreignUuid('user_id')->constrained('users');
            $table->string('type', 10);
            $table->bigInteger('amount_cents');
            $table->string('reason', 500);
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index('register_opening_id');
        });

        Schema::create('sale_returns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('sale_id')->constrained('sales');
            $table->foreignUuid('store_id')->constrained('stores');
            $table->foreignUuid('register_id')->constrained('registers');
            $table->foreignUuid('register_opening_id')->constrained('register_openings');
            $table->foreignUuid('user_id')->constrained('users');
            $table->timestamp('returned_at')->index();
            $table->string('reason', 500);
            $table->bigInteger('total_cents');
            $table->bigInteger('tax_cents');
            $table->timestamps();

            $table->index('sale_id');
        });

        Schema::create('sale_return_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('sale_return_id')->constrained('sale_returns')->cascadeOnDelete();
            $table->foreignUuid('sale_item_id')->constrained('sale_items');
            $table->bigInteger('quantity');
            $table->bigInteger('total_cents');
            $table->bigInteger('tax_cents');
            $table->timestamps();
        });

        Schema::table('register_closings', function (Blueprint $table) {
            $table->bigInteger('cash_in_cents')->default(0);
            $table->bigInteger('cash_out_cents')->default(0);
            $table->bigInteger('refunds_cents')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('register_closings', function (Blueprint $table) {
            $table->dropColumn(['cash_in_cents', 'cash_out_cents', 'refunds_cents']);
        });

        Schema::dropIfExists('sale_return_items');
        Schema::dropIfExists('sale_returns');
        Schema::dropIfExists('cash_movements');
    }
};
