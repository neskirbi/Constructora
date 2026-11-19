<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

#[Description('Consulta las órdenes de compra de la constructora. Permite filtrar por contrato, por proveedor, por rango de fechas o por estado de facturación.')]
class ConsultarComprasTool extends Tool
{
    use PaginaListado;

    public function schema(JsonSchema $schema): array
    {
        return [
            'id_contrato' => $schema->string()
                ->description('ID del contrato para filtrar (opcional)'),
            'id_proveedor' => $schema->string()
                ->description('ID del proveedor para filtrar (opcional)'),
            'solo_sin_factura' => $schema->boolean()
                ->description('Si es true, solo devuelve compras que no tienen factura registrada (opcional)'),
            'fecha_inicio' => $schema->string()
                ->description('Fecha de inicio para filtrar las compras (formato Y-m-d, opcional)'),
            'fecha_fin' => $schema->string()
                ->description('Fecha final para filtrar las compras (formato Y-m-d, opcional)'),
            'pagina' => $schema->integer()->description('Página desde 1. Enviar para obtener datos y metadatos de paginación.'),
            'limite' => $schema->integer()
                ->description('Número máximo de compras a devolver (por defecto 10)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'id_contrato'      => 'nullable|string',
            'id_proveedor'     => 'nullable|string',
            'solo_sin_factura' => 'nullable|boolean',
            'fecha_inicio'     => 'nullable|date_format:Y-m-d',
            'fecha_fin'        => 'nullable|date_format:Y-m-d|after_or_equal:fecha_inicio',
            'limite'           => 'nullable|integer|min:1|max:50',
            'pagina' => 'nullable|integer|min:1|max:2147483647',
        ]);

        $query = DB::table('compras')
            ->leftJoin('proveedores_servicios', 'compras.id_proveedor', '=', 'proveedores_servicios.id')
            ->select(
                'compras.id',
                'compras.numeracion',
                'compras.id_contrato',
                'proveedores_servicios.nombre as proveedor_nombre',
                'compras.referencia',
                'compras.costo_operado',
                'compras.iva',
                'compras.total',
                'compras.factura',
                'compras.numero_factura',
                'compras.created_at'
            );

        if (!empty($validated['id_contrato'])) {
            $query->where('compras.id_contrato', $validated['id_contrato']);
        }

        if (!empty($validated['id_proveedor'])) {
            $query->where('compras.id_proveedor', $validated['id_proveedor']);
        }

        // Filtro para compras sin factura
        if (!empty($validated['solo_sin_factura']) && $validated['solo_sin_factura'] === true) {
            $query->where('compras.factura', 0);
        }

        // Filtro por rango de fechas
        if (!empty($validated['fecha_inicio'])) {
            $query->whereDate('compras.created_at', '>=', $validated['fecha_inicio']);
        }

        if (!empty($validated['fecha_fin'])) {
            $query->whereDate('compras.created_at', '<=', $validated['fecha_fin']);
        }

        $limite = (int) ($validated['limite'] ?? 10);
        $pagina = (int) ($validated['pagina'] ?? 1);
        $paginado = isset($validated['pagina']);

        $totalRegistros = $paginado ? (clone $query)->count() : 0;
        $compras = $query->orderByDesc('compras.created_at')
            ->orderBy('compras.id')
            ->forPage($pagina, $limite)
            ->get();

        if (!$paginado && $compras->isEmpty()) {
            return Response::text("No se encontraron compras con los filtros proporcionados.");
        }

        $resultado = $compras->map(function ($c) {
            return [
                'numeracion'      => $c->numeracion,
                'contrato_id'     => $c->id_contrato,
                'proveedor'       => $c->proveedor_nombre ?? 'Sin proveedor',
                'referencia'      => $c->referencia,
                'costo_operado'   => '$' . number_format($c->costo_operado, 2),
                'iva'             => '$' . number_format($c->iva, 2),
                'total'           => '$' . number_format($c->total, 2),
                'tiene_factura'   => $c->factura ? 'Sí' : 'No',
                'numero_factura'  => $c->numero_factura,
                'fecha_compra'    => Carbon::parse($c->created_at)->format('Y-m-d'),
            ];
        });

        if ($paginado) {
            return $this->responderListado([
                ...$this->paginaListado($validated, $totalRegistros),
                'compras' => $resultado,
            ]);
        }

        return $this->responderListado($resultado);
    }
}