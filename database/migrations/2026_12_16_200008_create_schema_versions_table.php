<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schema_versions', function (Blueprint $table) {
            $table->unsignedInteger('version')->primary();
            $table->timestamp('applied_at');
        });

        DB::table('schema_versions')->insert(['version' => 1, 'applied_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('schema_versions');
    }
};
