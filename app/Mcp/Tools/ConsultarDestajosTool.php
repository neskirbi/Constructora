<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Illuminate\Support\Facades\DB;

#[Description('Consulta los destajos (órdenes de trabajo/subcontratos) de la constructora. Permite filtrar por contrato, por proveedor o ver los detalles (conceptos) de un destajo específico.')]
class ConsultarDestajosTool extends Tool
{
    use PaginaListado;

    public function schema(JsonSchema $schema): array
    {
        return [
            'id_contrato' => $schema->string()
                ->description('ID del contrato para filtrar los destajos (opcional)'),
            'id_proveedor' => $schema->string()
                ->description('ID del proveedor para filtrar (opcional)'),
            'consecutivo' => $schema->integer()
                ->description('Número consecutivo del destajo (opcional)'),
            'pagina' => $schema->integer()->description('Página desde 1. Enviar para obtener datos y metadatos de paginación.'),
            'limite' => $schema->integer()
                ->description('Número máximo de destajos a devolver (por defecto 10)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'id_contrato'  => 'nullable|string',
            'id_proveedor' => 'nullable|string',
            'consecutivo'  => 'nullable|integer',
            'limite'       => 'nullable|integer|min:1|max:50',
            'pagina' => 'nullable|integer|min:1|max:2147483647',
        ]);

        $query = DB::table('destajos')
            ->leftJoin('proveedores_servicios', 'destajos.id_proveedor', '=', 'proveedores_servicios.id')
            ->select(
                'destajos.id',
                'destajos.id_contrato',
                'destajos.consecutivo',
                'proveedores_servicios.nombre as proveedor_nombre',
                'destajos.referencia',
                'destajos.costo_operado',
                'destajos.iva',
                'destajos.total',
                'destajos.created_at'
            );

        if (!empty($validated['id_contrato'])) {
            $query->where('destajos.id_contrato', $validated['id_contrato']);
        }

        if (!empty($validated['id_proveedor'])) {
            $query->where('destajos.id_proveedor', $validated['id_proveedor']);
        }

        if (!empty($validated['consecutivo'])) {
            $query->where('destajos.consecutivo', $validated['consecutivo']);
        }

        $limite = (int) ($validated['limite'] ?? 10);
        $pagina = (int) ($validated['pagina'] ?? 1);
        $paginado = isset($validated['pagina']);

        $totalRegistros = $paginado ? (clone $query)->count() : 0;
        $destajos = $query->orderByDesc('destajos.created_at')
            ->orderBy('destajos.id')
            ->forPage($pagina, $limite)
            ->get();

        if (!$paginado && $destajos->isEmpty()) {
            return Response::text("No se encontraron destajos con los filtros proporcionados.");
        }

        $conceptos = DB::table('destajodetalles')
            ->whereIn('id_destajo', $destajos->pluck('id'))
            ->get(['id_destajo', 'clave', 'descripcion', 'unidades', 'cantidad', 'ult_costo'])
            ->groupBy('id_destajo');

        $resultado = $destajos->map(function ($d) use ($conceptos) {
            $detalles = $conceptos->get($d->id, collect());

            return [
                'id_destajo'      => $d->id,
                'consecutivo'     => $d->consecutivo,
                'contrato_id'     => $d->id_contrato,
                'proveedor'       => $d->proveedor_nombre ?? 'Sin proveedor',
                'referencia'      => $d->referencia,
                'costo_operado'   => '$' . number_format($d->costo_operado, 2),
                'iva'             => '$' . number_format($d->iva, 2),
                'total'           => '$' . number_format($d->total, 2),
                'fecha_creacion'  => $d->created_at,
                'conceptos'       => $detalles->map(function($det) {
                    return [
                        'clave'       => $det->clave,
                        'descripcion' => $det->descripcion,
                        'unidad'      => $det->unidades,
                        'cantidad'    => $det->cantidad,
                        'costo_unitario' => '$' . number_format($det->ult_costo, 2)
                    ];
                })
            ];
        });

        if ($paginado) {
            return $this->responderListado([
                ...$this->paginaListado($validated, $totalRegistros),
                'destajos' => $resultado,
            ]);
        }

        return $this->responderListado($resultado);
    }
}