<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Illuminate\Support\Facades\DB;

#[Description('Consulta el directorio de proveedores y proveedores de servicios de la constructora. Permite buscar por nombre, especialidad o filtrar por estatus.')]
class ConsultarProveedoresTool extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'nombre' => $schema->string()
                ->description('Nombre o palabra clave del proveedor (opcional)'),
            'especialidad' => $schema->string()
                ->description('Especialidad del proveedor (ej. Acero, Concreto) (opcional)'),
            'solo_activos' => $schema->boolean()
                ->description('Si es true, solo devuelve proveedores activos (opcional)'),
            'limite' => $schema->integer()
                ->description('Número máximo de proveedores a devolver (por defecto 10)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'nombre'       => 'nullable|string',
            'especialidad' => 'nullable|string',
            'solo_activos' => 'nullable|boolean',
            'limite'       => 'nullable|integer|max:50',
        ]);

        $limite = $validated['limite'] ?? 10;
        $resultados = [];

        // 1. Consultar Proveedores (Insumos)
        $queryInsumos = DB::table('proveedores');
        
        if (!empty($validated['nombre'])) {
            $queryInsumos->where('nombre', 'LIKE', '%' . $validated['nombre'] . '%');
        }
        if (!empty($validated['especialidad'])) {
            $queryInsumos->where('especialidad', 'LIKE', '%' . $validated['especialidad'] . '%');
        }
        if (isset($validated['solo_activos']) && $validated['solo_activos'] === true) {
            $queryInsumos->where('estatus', 1);
        }

        $insumos = $queryInsumos->limit($limite)->get([
            'id', 'clave', 'nombre', 'telefono', 'especialidad', 'estatus'
        ]);

        foreach ($insumos as $i) {
            $resultados[] = [
                'tipo_proveedor' => 'Insumos',
                'nombre'         => $i->nombre,
                'clave'          => $i->clave,
                'telefono'       => $i->telefono,
                'especialidad'   => $i->especialidad,
                'estatus'        => $i->estatus ? 'Activo' : 'Inactivo'
            ];
        }

        // 2. Consultar Proveedores de Servicios
        $queryServicios = DB::table('proveedores_servicios');
        
        if (!empty($validated['nombre'])) {
            $queryServicios->where('nombre', 'LIKE', '%' . $validated['nombre'] . '%');
        }
        if (!empty($validated['especialidad'])) {
            $queryServicios->where('especialidad', 'LIKE', '%' . $validated['especialidad'] . '%');
        }
        if (isset($validated['solo_activos']) && $validated['solo_activos'] === true) {
            $queryServicios->where('estatus', 'activo'); // En servicios el estatus es string
        }

        $servicios = $queryServicios->limit($limite)->get([
            'id', 'clave', 'nombre', 'telefono', 'especialidad', 'estatus'
        ]);

        foreach ($servicios as $s) {
            $resultados[] = [
                'tipo_proveedor' => 'Servicios',
                'nombre'         => $s->nombre,
                'clave'          => $s->clave,
                'telefono'       => $s->telefono,
                'especialidad'   => $s->especialidad,
                'estatus'        => $s->estatus // Ya viene como texto
            ];
        }

        if (empty($resultados)) {
            return Response::text("No se encontraron proveedores con los filtros proporcionados.");
        }

        return Response::text(
            json_encode($resultados, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );
    }
}