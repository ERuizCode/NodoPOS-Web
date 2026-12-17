<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fiscal data needed later to issue CFDI 4.0 invoices; nothing is stamped yet.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('sat_product_code', 8)->nullable()->after('tax_rate');
            $table->string('sat_unit_code', 3)->nullable()->after('sat_product_code');
            // Basis points, included in the price like the VAT.
            $table->unsignedInteger('ieps_rate')->default(0)->after('sat_unit_code');
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->unsignedInteger('ieps_rate')->default(0)->after('tax_rate');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->string('legal_name')->nullable()->after('tax_id');
            $table->string('tax_regime', 3)->nullable()->after('legal_name');
            $table->string('tax_postal_code', 5)->nullable()->after('tax_regime');
            $table->string('cfdi_use', 4)->nullable()->after('tax_postal_code');
        });

        Schema::table('stores', function (Blueprint $table) {
            $table->string('legal_name')->nullable()->after('tax_id');
            $table->string('tax_regime', 3)->nullable()->after('legal_name');
            $table->string('postal_code', 5)->nullable()->after('tax_regime');
        });
    }

    public function down(): void
    {
        Schema::table('stores', fn (Blueprint $table) => $table->dropColumn(['legal_name', 'tax_regime', 'postal_code']));
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn(['legal_name', 'tax_regime', 'tax_postal_code', 'cfdi_use']));
        Schema::table('sale_items', fn (Blueprint $table) => $table->dropColumn('ieps_rate'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['sat_product_code', 'sat_unit_code', 'ieps_rate']));
    }
};
