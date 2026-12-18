<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->index(['store_id', 'product_id']);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->index(['store_id', 'sold_at']);
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->index(['store_id', 'purchased_at']);
        });
    }

    public function down(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->dropIndex(['store_id', 'product_id']);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['store_id', 'sold_at']);
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->dropIndex(['store_id', 'purchased_at']);
        });
    }
};
