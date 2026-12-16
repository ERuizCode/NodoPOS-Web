<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ventas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tienda_id')->constrained('tiendas');
            $table->foreignUuid('terminal_id')->constrained('terminales');
            $table->foreignUuid('user_id')->constrained('users');
            $table->foreignUuid('cliente_id')->nullable()->constrained('clientes');
            $table->foreignUuid('apertura_caja_id')->nullable()->constrained('aperturas_caja');
            $table->string('folio', 30)->unique();
            $table->unsignedBigInteger('consecutivo');
            $table->timestamp('vendida_en')->index();
            $table->unsignedBigInteger('subtotal_centavos');
            $table->unsignedBigInteger('descuento_centavos')->default(0);
            $table->unsignedBigInteger('iva_centavos')->default(0);
            $table->unsignedBigInteger('total_centavos');
            $table->string('estado', 20)->default('completada');
            $table->timestamp('cancelada_en')->nullable();
            $table->foreignUuid('cancelada_por')->nullable()->constrained('users');
            $table->text('motivo_cancelacion')->nullable();
            $table->timestamps();

            $table->unique(['terminal_id', 'consecutivo']);
        });

        Schema::create('detalle_ventas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('venta_id')->constrained('ventas')->cascadeOnDelete();
            $table->foreignUuid('producto_id')->constrained('productos');
            $table->string('nombre_producto');
            $table->bigInteger('cantidad');
            $table->unsignedBigInteger('precio_unitario_centavos');
            $table->unsignedBigInteger('descuento_centavos')->default(0);
            $table->unsignedInteger('tasa_iva')->default(0);
            $table->unsignedBigInteger('iva_centavos')->default(0);
            $table->unsignedBigInteger('importe_centavos');
            $table->timestamps();
        });

        Schema::create('pagos_venta', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('venta_id')->constrained('ventas')->cascadeOnDelete();
            $table->string('metodo', 20);
            $table->unsignedBigInteger('monto_centavos');
            $table->unsignedBigInteger('recibido_centavos')->nullable();
            $table->unsignedBigInteger('cambio_centavos')->default(0);
            $table->string('referencia')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagos_venta');
        Schema::dropIfExists('detalle_ventas');
        Schema::dropIfExists('ventas');
    }
};
