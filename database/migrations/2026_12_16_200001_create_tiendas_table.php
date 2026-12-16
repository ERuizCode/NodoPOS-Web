<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tiendas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('codigo', 20)->unique();
            $table->string('nombre');
            $table->string('direccion')->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('rfc', 20)->nullable();
            $table->string('idioma', 5)->default('es');
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->unsignedBigInteger('numero_cambio')->default(0)->index();
            $table->softDeletes();
        });

        Schema::create('terminales', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tienda_id')->constrained('tiendas');
            $table->string('codigo', 20);
            $table->string('nombre');
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->unsignedBigInteger('numero_cambio')->default(0)->index();
            $table->softDeletes();

            $table->unique(['tienda_id', 'codigo']);
        });

        Schema::create('tienda_user', function (Blueprint $table) {
            $table->foreignUuid('tienda_id')->constrained('tiendas');
            $table->foreignUuid('user_id')->constrained('users');
            $table->timestamps();

            $table->primary(['tienda_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tienda_user');
        Schema::dropIfExists('terminales');
        Schema::dropIfExists('tiendas');
    }
};
