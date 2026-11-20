<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credenciales_mcp', function (Blueprint $table) {
            $table->char('hash', 64)->primary();
            $table->string('tipo_usuario', 32);
            $table->string('usuario_id', 32);
            $table->string('desafio', 43)->nullable();
            $table->char('contexto', 64);
            $table->timestamp('vence_at')->index();
            $table->index(['tipo_usuario', 'usuario_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credenciales_mcp');
    }
};
