<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('version_esquema', function (Blueprint $table) {
            $table->unsignedInteger('version')->primary();
            $table->timestamp('aplicada_en');
        });

        DB::table('version_esquema')->insert(['version' => 1, 'aplicada_en' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('version_esquema');
    }
};
