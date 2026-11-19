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
    use PaginaListado;

    public function schema(JsonSchema $schema): array
    {
        return [
            'clave' => $schema->string()
                ->description('Clave del producto o servicio para buscar (opcional)'),
            'descripcion' => $schema->string()
                ->description('Palabra clave en la descripción del producto o servicio (opcional)'),
            'estatus_ejecucion' => $schema->string()
                ->description('Filtrar por estatus de ejecución (ej. por_ejecutar, ejecutado) (opcional)'),
            'pagina' => $schema->integer()->description('Página desde 1. Enviar para obtener datos y metadatos de paginación.'),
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
            'limite'             => 'nullable|integer|min:1|max:50',
            'pagina' => 'nullable|integer|min:1|max:2147483647',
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

        $limite = (int) ($validated['limite'] ?? 10);
        $pagina = (int) ($validated['pagina'] ?? 1);
        $paginado = isset($validated['pagina']);

        $totalRegistros = $paginado ? (clone $query)->count() : 0;
        $productos = $query->orderByDesc('created_at')
            ->orderBy('id')
            ->forPage($pagina, $limite)
            ->get([
                'id',
                'clave',
                'descripcion',
                'unidades',
                'ult_costo',
                'precio',
                'estatus_ejecucion'
            ]);

        if (!$paginado && $productos->isEmpty()) {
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

        if ($paginado) {
            return $this->responderListado([
                ...$this->paginaListado($validated, $totalRegistros),
                'productos' => $resultado,
            ]);
        }

        return $this->responderListado($resultado);
    }
}