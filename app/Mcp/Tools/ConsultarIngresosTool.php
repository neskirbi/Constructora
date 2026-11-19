<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

#[Description('Consulta las estimaciones e ingresos de la constructora. Permite filtrar por contrato, por número de estimación, por estatus de cobro o por rango de fechas.')]
class ConsultarIngresosTool extends Tool
{
    use PaginaListado;

    public function schema(JsonSchema $schema): array
    {
        return [
            'id_contrato' => $schema->string()
                ->description('ID del contrato para filtrar (opcional)'),
            'no_estimacion' => $schema->string()
                ->description('Número de estimación para buscar (opcional)'),
            'fecha_inicio' => $schema->string()
                ->description('Fecha de inicio del periodo para filtrar (formato Y-m-d, opcional)'),
            'fecha_fin' => $schema->string()
                ->description('Fecha final del periodo para filtrar (formato Y-m-d, opcional)'),
            'pagina' => $schema->integer()->description('Página desde 1. Enviar para obtener datos y metadatos de paginación.'),
            'limite' => $schema->integer()
                ->description('Número máximo de estimaciones a devolver (por defecto 10)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'id_contrato'   => 'nullable|string',
            'no_estimacion' => 'nullable|string',
            'fecha_inicio'  => 'nullable|date_format:Y-m-d',
            'fecha_fin'     => 'nullable|date_format:Y-m-d|after_or_equal:fecha_inicio',
            'limite'        => 'nullable|integer|min:1|max:50',
            'pagina' => 'nullable|integer|min:1|max:2147483647',
        ]);

        $query = DB::table('ingresos');

        if (!empty($validated['id_contrato'])) {
            $query->where('id_contrato', $validated['id_contrato']);
        }

        if (!empty($validated['no_estimacion'])) {
            $query->where('no_estimacion', 'LIKE', '%' . $validated['no_estimacion'] . '%');
        }

        // Filtro por rango de fechas del periodo
        if (!empty($validated['fecha_inicio'])) {
            $query->whereDate('periodo_del', '>=', $validated['fecha_inicio']);
        }

        if (!empty($validated['fecha_fin'])) {
            $query->whereDate('periodo_al', '<=', $validated['fecha_fin']);
        }

        $limite = (int) ($validated['limite'] ?? 10);
        $pagina = (int) ($validated['pagina'] ?? 1);
        $paginado = isset($validated['pagina']);

        $totalRegistros = $paginado ? (clone $query)->count() : 0;
        $ingresos = $query->orderByDesc('created_at')
            ->orderBy('id')
            ->forPage($pagina, $limite)
            ->get([
                'id_contrato',
                'no_estimacion',
                'periodo_del',
                'periodo_al',
                'factura',
                'importe_estimacion',
                'total_estimacion_con_iva',
                'total_deducciones',
                'liquido_a_cobrar',
                'liquido_cobrado',
                'por_cobrar',
                'status'
            ]);

        if (!$paginado && $ingresos->isEmpty()) {
            return Response::text("No se encontraron estimaciones con los filtros proporcionados.");
        }

        $resultado = $ingresos->map(function ($i) {
            return [
                'contrato_id'          => $i->id_contrato,
                'no_estimacion'        => $i->no_estimacion,
                'periodo'              => $i->periodo_del . ' al ' . $i->periodo_al,
                'factura'              => $i->factura,
                'importe_base'         => '$' . number_format($i->importe_estimacion, 2),
                'total_con_iva'        => '$' . number_format($i->total_estimacion_con_iva, 2),
                'deducciones'          => '$' . number_format($i->total_deducciones, 2),
                'liquido_a_cobrar'     => '$' . number_format($i->liquido_a_cobrar, 2),
                'liquido_cobrado'      => '$' . number_format($i->liquido_cobrado, 2),
                'por_cobrar'           => '$' . number_format($i->por_cobrar, 2),
                'estatus'              => $i->status,
            ];
        });

        if ($paginado) {
            return $this->responderListado([
                ...$this->paginaListado($validated, $totalRegistros),
                'ingresos' => $resultado,
            ]);
        }

        return $this->responderListado($resultado);
    }
}