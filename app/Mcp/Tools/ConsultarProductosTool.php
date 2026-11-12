<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Illuminate\Support\Facades\DB;

#[Description('Consulta el catálogo de productos y servicios de la constructora. Permite buscar por clave, descripción o filtrar por estatus de ejecución.')]
class ConsultarProductosTool extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'clave' => $schema->string()
                ->description('Clave del producto o servicio para buscar (opcional)'),
            'descripcion' => $schema->string()
                ->description('Palabra clave en la descripción del producto o servicio (opcional)'),
            'estatus_ejecucion' => $schema->string()
                ->description('Filtrar por estatus de ejecución (ej. por_ejecutar, ejecutado) (opcional)'),
            'limite' => $schema->integer()
                ->description('Número máximo de productos a devolver (por defecto 10)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'clave'              => 'nullable|string',
            'descripcion'        => 'nullable|string',
            'estatus_ejecucion'  => 'nullable|string',
            'limite'             => 'nullable|integer|max:50',
        ]);

        $query = DB::table('productosyservicios');

        if (!empty($validated['clave'])) {
            $query->where('clave', 'LIKE', '%' . $validated['clave'] . '%');
        }

        if (!empty($validated['descripcion'])) {
            $query->where('descripcion', 'LIKE', '%' . $validated['descripcion'] . '%');
        }

        if (!empty($validated['estatus_ejecucion'])) {
            $query->where('estatus_ejecucion', $validated['estatus_ejecucion']);
        }

        $limite = $validated['limite'] ?? 10;

        $productos = $query->orderByDesc('created_at')
            ->limit($limite)
            ->get([
                'id',
                'clave',
                'descripcion',
                'unidades',
                'ult_costo',
                'precio',
                'estatus_ejecucion'
            ]);

        if ($productos->isEmpty()) {
            return Response::text("No se encontraron productos o servicios con los filtros proporcionados.");
        }

        $resultado = $productos->map(function ($p) {
            return [
                'clave'             => $p->clave,
                'descripcion'       => $p->descripcion,
                'unidad'            => $p->unidades,
                'ultimo_costo'      => '$' . number_format($p->ult_costo, 2),
                'precio_venta'      => '$' . number_format($p->precio, 2),
                'estatus_ejecucion' => $p->estatus_ejecucion,
            ];
        });

        return Response::text(
            json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );
    }
}