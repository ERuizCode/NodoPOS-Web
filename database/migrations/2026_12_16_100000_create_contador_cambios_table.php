<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contador_cambios', function (Blueprint $table) {
            $table->string('clave')->primary();
            $table->unsignedBigInteger('valor')->default(0);
        });

        DB::table('contador_cambios')->insert(['clave' => 'global', 'valor' => 0]);
    }

    public function down(): void
    {
        Schema::dropIfExists('contador_cambios');
    }
};
