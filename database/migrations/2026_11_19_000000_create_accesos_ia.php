<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accesos_ia', function (Blueprint $table) {
            $table->string('tipo_usuario', 32);
            $table->string('usuario_id', 32);
            $table->boolean('activo')->default(false);
            $table->timestamps();

            $table->primary(['tipo_usuario', 'usuario_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accesos_ia');
    }
};
