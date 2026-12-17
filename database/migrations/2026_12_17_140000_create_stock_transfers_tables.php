<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('from_store_id')->constrained('stores');
            $table->foreignUuid('to_store_id')->constrained('stores');
            $table->foreignUuid('user_id')->constrained('users');
            // sent, received, cancelled (validated in code).
            $table->string('status', 20)->default('sent');
            $table->string('notes', 500)->nullable();
            $table->timestamp('sent_at');
            $table->foreignUuid('received_by')->nullable()->constrained('users');
            $table->timestamp('received_at')->nullable();
            $table->timestamps();

            $table->index(['from_store_id', 'status']);
            $table->index(['to_store_id', 'status']);
        });

        Schema::create('stock_transfer_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('stock_transfer_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('product_id')->constrained();
            // Thousandths; received stays null until the destination confirms.
            $table->bigInteger('quantity_sent');
            $table->bigInteger('quantity_received')->nullable();
            $table->timestamps();

            $table->unique(['stock_transfer_id', 'product_id']);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::firstOrCreate(['name' => 'transfer stock', 'guard_name' => 'web']);
        // Existing databases never re-run the seeder (it would reset edited roles), so the warehouse role is granted here.
        Role::query()->where('name', 'warehouse')->where('guard_name', 'web')->first()?->givePermissionTo('transfer stock');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->where('name', 'transfer stock')->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');
    }
};
