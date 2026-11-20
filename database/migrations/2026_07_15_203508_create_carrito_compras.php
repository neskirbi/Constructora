<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('requisiciones', function (Blueprint $table) {
            $table->string('id', 32)->primary();
            $table->integer('consecutivo');
            $table->date('fecha_solicitud');
            $table->date('fecha_entrega')->nullable();
            $table->string('frente')->nullable();
            $table->string('contrato_id', 32)->nullable();
            $table->string('empresa')->nullable();
            $table->text('proyecto')->nullable();
            $table->string('cliente')->nullable();
            $table->string('especialidad')->nullable();
            $table->text('direccion_entrega')->nullable();
            $table->string('contratista')->nullable();
            $table->string('partida')->nullable();
            $table->string('session_id');
            $table->boolean('procesada')->nullable()->default(false);
            $table->string('compra_id', 32)->nullable();
            $table->timestamps();

            $table->index('contrato_id', 'requisiciones_contrato_id_foreign');
            $table->foreign('contrato_id')->references('id')->on('contratos')->nullOnDelete();
        });

        Schema::create('requisicion_detalle', function (Blueprint $table) {
            $table->string('id', 32)->primary();
            $table->string('requisicion_id', 32);
            $table->string('clave', 50);
            $table->text('descripcion');
            $table->string('unidad', 20);
            $table->string('partida')->nullable();
            $table->decimal('cantidad', 15, 2);
            $table->decimal('cantidad_comprar', 15, 2)->nullable();
            $table->decimal('inventario', 15, 2)->nullable();
            $table->string('unidad_compra', 10)->nullable();
            $table->text('observaciones')->nullable();
            $table->string('link')->nullable();
            $table->string('producto_id', 32)->nullable();
            $table->timestamps();

            $table->index('requisicion_id', 'requisicion_detalle_requisicion_id_foreign');
            $table->foreign('requisicion_id')->references('id')->on('requisiciones')->cascadeOnDelete();
        });

        Schema::create('producto_proveedores', function (Blueprint $table) {
            $table->string('id', 32)->primary();
            $table->string('detalle_id', 32);
            $table->string('proveedor_id', 32);
            $table->decimal('precio', 15, 2)->default(0);
            $table->decimal('descuento', 5, 2)->default(0);
            $table->boolean('seleccionado')->nullable()->default(false);
            $table->date('fecha_entrega')->nullable();
            $table->timestamps();

            $table->index('detalle_id', 'producto_proveedores_detalle_id_foreign');
            $table->index('proveedor_id', 'producto_proveedores_proveedor_id_foreign');
            $table->foreign('detalle_id')->references('id')->on('requisicion_detalle')->cascadeOnDelete();
            $table->foreign('proveedor_id')->references('id')->on('proveedores_servicios')->cascadeOnDelete();
        });
    }

    public function down()
    {
        Schema::dropIfExists('producto_proveedores');
        Schema::dropIfExists('requisicion_detalle');
        Schema::dropIfExists('requisiciones');
    }
};
