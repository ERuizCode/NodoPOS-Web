<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categorias', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nombre');
            $table->text('descripcion')->nullable();
            $table->timestamps();
            $table->unsignedBigInteger('numero_cambio')->default(0)->index();
            $table->softDeletes();
        });

        Schema::create('productos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('categoria_id')->nullable()->constrained('categorias');
            $table->string('codigo_barras', 50)->nullable()->index();
            $table->string('sku', 50)->nullable()->index();
            $table->string('nombre')->index();
            $table->text('descripcion')->nullable();
            $table->string('unidad', 20)->default('pieza');
            $table->unsignedBigInteger('precio_centavos');
            $table->unsignedInteger('tasa_iva')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->unsignedBigInteger('numero_cambio')->default(0)->index();
            $table->softDeletes();
        });

        // Lleva softDeletes para que quitar un precio por tienda viaje como borrado en el pull.
        Schema::create('producto_tienda', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('producto_id')->constrained('productos');
            $table->foreignUuid('tienda_id')->constrained('tiendas');
            $table->unsignedBigInteger('precio_centavos')->nullable();
            $table->bigInteger('stock_minimo')->default(0);
            $table->timestamps();
            $table->unsignedBigInteger('numero_cambio')->default(0)->index();
            $table->softDeletes();

            $table->unique(['producto_id', 'tienda_id']);
        });

        Schema::create('clientes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nombre');
            $table->string('rfc', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('direccion')->nullable();
            $table->text('notas')->nullable();
            $table->timestamps();
            $table->unsignedBigInteger('numero_cambio')->default(0)->index();
            $table->softDeletes();
        });

        Schema::create('proveedores', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nombre');
            $table->string('rfc', 20)->nullable();
            $table->string('contacto')->nullable();
            $table->string('email')->nullable();
            $table->string('telefono', 30)->nullable();
            $table->string('direccion')->nullable();
            $table->timestamps();
            $table->unsignedBigInteger('numero_cambio')->default(0)->index();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('proveedores');
        Schema::dropIfExists('clientes');
        Schema::dropIfExists('producto_tienda');
        Schema::dropIfExists('productos');
        Schema::dropIfExists('categorias');
    }
};
