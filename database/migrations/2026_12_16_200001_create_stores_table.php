<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('tax_id', 20)->nullable();
            $table->string('locale', 5)->default('es');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unsignedBigInteger('change_number')->default(0)->index();
            $table->softDeletes();
        });

        Schema::create('registers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('store_id')->constrained('stores');
            $table->string('code', 20);
            $table->string('name');
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unsignedBigInteger('change_number')->default(0)->index();
            $table->softDeletes();

            $table->unique(['store_id', 'code']);
        });

        Schema::create('store_user', function (Blueprint $table) {
            $table->foreignUuid('store_id')->constrained('stores');
            $table->foreignUuid('user_id')->constrained('users');
            $table->timestamps();

            $table->primary(['store_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_user');
        Schema::dropIfExists('registers');
        Schema::dropIfExists('stores');
    }
};
