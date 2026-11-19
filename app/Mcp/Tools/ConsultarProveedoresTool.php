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
    use PaginaListado;

    public function schema(JsonSchema $schema): array
    {
        return [
            'nombre' => $schema->string()
                ->description('Nombre o palabra clave del proveedor (opcional)'),
            'especialidad' => $schema->string()
                ->description('Especialidad del proveedor (ej. Acero, Concreto) (opcional)'),
            'solo_activos' => $schema->boolean()
                ->description('Si es true, solo devuelve proveedores activos (opcional)'),
            'pagina' => $schema->integer()->description('Página desde 1. Enviar para obtener datos y metadatos de paginación.'),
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
            'limite'       => 'nullable|integer|min:1|max:50',
            'pagina' => 'nullable|integer|min:1|max:2147483647',
        ]);

        $limite = (int) ($validated['limite'] ?? 10);
        $pagina = (int) ($validated['pagina'] ?? 1);
        $paginado = isset($validated['pagina']);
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

        $totalInsumos = $paginado ? (clone $queryInsumos)->count() : 0;
        $offset = ($pagina - 1) * $limite;
        $insumos = $queryInsumos->orderBy('id')->offset($offset)->limit($limite)->get([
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

        $totalServicios = $paginado ? (clone $queryServicios)->count() : 0;
        $espacio = $paginado ? $limite - $insumos->count() : $limite;
        $servicios = $queryServicios->orderBy('id')->offset(max(0, $offset - $totalInsumos))->limit($espacio)->get([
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

        if (!$paginado && empty($resultados)) {
            return Response::text("No se encontraron proveedores con los filtros proporcionados.");
        }

        if ($paginado) {
            return $this->responderListado([
                ...$this->paginaListado($validated, $totalInsumos + $totalServicios),
                'proveedores' => $resultados,
            ]);
        }

        return $this->responderListado($resultados);
    }
}