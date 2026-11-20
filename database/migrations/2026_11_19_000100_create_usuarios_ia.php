<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usuarios_ia', function (Blueprint $table) {
            $table->string('id', 32)->primary();
            $table->string('nombres', 150);
            $table->string('apellidos', 150);
            $table->string('puesto', 150);
            $table->string('mail', 50)->unique();
            $table->string('pass')->nullable();
            $table->string('passtemp')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('accesos_ia')) {
            DB::table('accesos_ia')->where('tipo_usuario', 'usuarios_ia')->delete();
        }

        Schema::dropIfExists('usuarios_ia');
    }
};
