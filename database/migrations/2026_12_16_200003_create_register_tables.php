<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('register_openings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('store_id')->constrained('stores');
            $table->foreignUuid('register_id')->constrained('registers');
            $table->foreignUuid('user_id')->constrained('users');
            $table->unsignedBigInteger('opening_float_cents')->default(0);
            $table->timestamp('opened_at');
            $table->string('status', 20)->default('open');
            $table->timestamps();
        });

        Schema::create('register_closings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('register_opening_id')->unique()->constrained('register_openings');
            $table->foreignUuid('store_id')->constrained('stores');
            $table->foreignUuid('register_id')->constrained('registers');
            $table->foreignUuid('user_id')->constrained('users');
            $table->bigInteger('expected_cash_cents');
            $table->bigInteger('counted_cash_cents');
            $table->bigInteger('difference_cents');
            $table->unsignedBigInteger('sales_total_cents')->default(0);
            $table->unsignedBigInteger('cash_total_cents')->default(0);
            $table->unsignedBigInteger('card_total_cents')->default(0);
            $table->unsignedBigInteger('transfer_total_cents')->default(0);
            $table->timestamp('closed_at');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('register_closings');
        Schema::dropIfExists('register_openings');
    }
};
