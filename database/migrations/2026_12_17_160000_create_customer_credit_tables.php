<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            // 0 means no credit.
            $table->bigInteger('credit_limit_cents')->default(0);
        });

        // A customer's balance is the sum of its entries: positive is owed by the customer.
        Schema::create('customer_credit_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('customer_id')->constrained();
            $table->foreignUuid('store_id')->constrained();
            $table->foreignUuid('user_id')->constrained();
            $table->foreignUuid('register_opening_id')->nullable()->constrained();
            // sale, payment, return, cancellation (validated in code).
            $table->string('type', 20);
            $table->bigInteger('amount_cents');
            $table->nullableUuidMorphs('source');
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['customer_id', 'occurred_at']);
        });

        Schema::table('sale_returns', function (Blueprint $table) {
            // Part of the refund that lowered the customer's balance instead of leaving the drawer.
            $table->bigInteger('credit_cents')->default(0);
        });

        Schema::table('register_closings', function (Blueprint $table) {
            $table->bigInteger('credit_payments_cents')->default(0);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'manage credit', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->where('name', 'manage credit')->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Schema::table('register_closings', fn (Blueprint $table) => $table->dropColumn('credit_payments_cents'));
        Schema::table('sale_returns', fn (Blueprint $table) => $table->dropColumn('credit_cents'));
        Schema::dropIfExists('customer_credit_entries');
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('credit_limit_cents'));
    }
};
