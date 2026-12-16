<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compras', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tienda_id')->constrained('tiendas');
            $table->foreignUuid('terminal_id')->nullable()->constrained('terminales');
            $table->foreignUuid('proveedor_id')->nullable()->constrained('proveedores');
            $table->foreignUuid('user_id')->constrained('users');
            $table->string('folio_proveedor', 50)->nullable();
            $table->timestamp('comprada_en');
            $table->unsignedBigInteger('subtotal_centavos');
            $table->unsignedBigInteger('iva_centavos')->default(0);
            $table->unsignedBigInteger('total_centavos');
            $table->string('estado', 20)->default('registrada');
            $table->text('notas')->nullable();
            $table->timestamps();
        });

        Schema::create('detalle_compras', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('compra_id')->constrained('compras')->cascadeOnDelete();
            $table->foreignUuid('producto_id')->constrained('productos');
            $table->bigInteger('cantidad');
            $table->unsignedBigInteger('costo_unitario_centavos');
            $table->unsignedBigInteger('importe_centavos');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('detalle_compras');
        Schema::dropIfExists('compras');
    }
};
