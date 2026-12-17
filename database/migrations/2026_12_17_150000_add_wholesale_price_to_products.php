<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Both set or both null: the price applies when a line reaches the minimum quantity (thousandths).
            $table->bigInteger('wholesale_price_cents')->nullable()->after('price_cents');
            $table->bigInteger('wholesale_min_quantity')->nullable()->after('wholesale_price_cents');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['wholesale_price_cents', 'wholesale_min_quantity']);
        });
    }
};
