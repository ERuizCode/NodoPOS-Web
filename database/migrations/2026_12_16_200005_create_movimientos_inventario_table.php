<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('movimientos_inventario', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tienda_id')->constrained('tiendas');
            $table->foreignUuid('terminal_id')->nullable()->constrained('terminales');
            $table->foreignUuid('producto_id')->constrained('productos');
            $table->foreignUuid('user_id')->nullable()->constrained('users');
            $table->string('tipo', 20);
            $table->bigInteger('cantidad');
            $table->nullableUuidMorphs('origen');
            $table->text('notas')->nullable();
            $table->timestamp('ocurrido_en');
            $table->timestamps();

            $table->index(['producto_id', 'tienda_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('movimientos_inventario');
    }
};
