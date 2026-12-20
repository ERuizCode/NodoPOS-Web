<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Regular price when sold, so the receipt can show what wholesale saved; null for older and synced sales.
        Schema::table('sale_items', function (Blueprint $table) {
            $table->bigInteger('list_price_cents')->nullable()->after('unit_price_cents');
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn('list_price_cents');
        });
    }
};
