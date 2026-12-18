<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kit recipe as sold (JSON: component id => thousandths per kit), so cancels and returns put back what was taken.
     */
    public function up(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->text('kit_components')->nullable()->after('line_total_cents');
        });
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn('kit_components');
        });
    }
};
