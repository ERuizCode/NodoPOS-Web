<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aperturas_caja', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tienda_id')->constrained('tiendas');
            $table->foreignUuid('terminal_id')->constrained('terminales');
            $table->foreignUuid('user_id')->constrained('users');
            $table->unsignedBigInteger('fondo_inicial_centavos')->default(0);
            $table->timestamp('abierta_en');
            $table->string('estado', 20)->default('abierta');
            $table->timestamps();
        });

        Schema::create('cortes_caja', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('apertura_caja_id')->unique()->constrained('aperturas_caja');
            $table->foreignUuid('tienda_id')->constrained('tiendas');
            $table->foreignUuid('terminal_id')->constrained('terminales');
            $table->foreignUuid('user_id')->constrained('users');
            $table->bigInteger('efectivo_esperado_centavos');
            $table->bigInteger('efectivo_contado_centavos');
            $table->bigInteger('diferencia_centavos');
            $table->unsignedBigInteger('total_ventas_centavos')->default(0);
            $table->unsignedBigInteger('total_efectivo_centavos')->default(0);
            $table->unsignedBigInteger('total_tarjeta_centavos')->default(0);
            $table->unsignedBigInteger('total_transferencia_centavos')->default(0);
            $table->timestamp('cerrado_en');
            $table->text('notas')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cortes_caja');
        Schema::dropIfExists('aperturas_caja');
    }
};
