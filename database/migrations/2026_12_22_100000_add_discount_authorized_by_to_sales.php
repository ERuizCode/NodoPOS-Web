<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Supervisor who allowed, with their PIN, a discount the cashier could not give alone.
        Schema::table('sales', function (Blueprint $table) {
            $table->foreignUuid('discount_authorized_by')->nullable()->after('register_opening_id')->constrained('users');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('discount_authorized_by');
        });
    }
};
