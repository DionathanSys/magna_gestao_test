<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('veiculos', function (Blueprint $table) {
            $table->decimal('limite_manutencao_percentual', 5, 2)->nullable();
        });

        Schema::create('bonificacao_produto_regras', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 100)->unique();
            $table->string('descricao');
            $table->boolean('considerar');
            $table->string('motivo', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bonificacao_produto_regras');
        Schema::table('veiculos', fn (Blueprint $table) => $table->dropColumn('limite_manutencao_percentual'));
    }
};
