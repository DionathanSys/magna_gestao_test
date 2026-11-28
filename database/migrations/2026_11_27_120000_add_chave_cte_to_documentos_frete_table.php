<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documentos_frete', function (Blueprint $table) {
            $table->string('chave_cte', 44)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('documentos_frete', function (Blueprint $table) {
            $table->dropUnique(['chave_cte']);
            $table->dropColumn('chave_cte');
        });
    }
};
