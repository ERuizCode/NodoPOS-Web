<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dispositivos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('terminal_id')->unique()->constrained('terminales');
            $table->string('nombre');
            $table->timestamp('ultima_sincronizacion')->nullable();
            $table->timestamp('revocado_en')->nullable();
            $table->timestamps();
        });

        Schema::create('codigos_vinculacion', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('terminal_id')->constrained('terminales');
            $table->string('codigo_hash', 64)->unique();
            $table->timestamp('expira_en');
            $table->timestamp('usado_en')->nullable();
            $table->foreignUuid('user_id')->constrained('users');
            $table->foreignUuid('dispositivo_id')->nullable()->constrained('dispositivos');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('codigos_vinculacion');
        Schema::dropIfExists('dispositivos');
    }
};
