<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

#[Description('Consulta los contratos y obras de la constructora. Permite filtrar por cliente, nombre de obra, rango de fechas de terminación o estatus (activos).')]
class ConsultarContratosTool extends Tool
{
    use PaginaListado;

    public function schema(JsonSchema $schema): array
    {
        return [
            'cliente' => $schema->string()
                ->description('Nombre del cliente para filtrar (opcional)'),
            'obra' => $schema->string()
                ->description('Nombre o palabra clave de la obra para filtrar (opcional)'),
            'solo_activos' => $schema->boolean()
                ->description('Si es true, solo devuelve contratos cuya fecha de terminación sea hoy o en el futuro (opcional)'),
            'fecha_inicio' => $schema->string()
                ->description('Fecha de inicio para filtrar la fecha de terminación de los contratos (formato Y-m-d, opcional)'),
            'fecha_fin' => $schema->string()
                ->description('Fecha final para filtrar la fecha de terminación de los contratos (formato Y-m-d, opcional)'),
            'pagina' => $schema->integer()->description('Página desde 1. Enviar para obtener datos y metadatos de paginación.'),
            'limite' => $schema->integer()
                ->description('Número máximo de contratos a devolver (por defecto 10)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'cliente'      => 'nullable|string',
            'obra'         => 'nullable|string',
            'solo_activos' => 'nullable|boolean',
            'fecha_inicio' => 'nullable|date_format:Y-m-d',
            'fecha_fin'    => 'nullable|date_format:Y-m-d|after_or_equal:fecha_inicio',
            'limite'       => 'nullable|integer|min:1|max:50',
            'pagina' => 'nullable|integer|min:1|max:2147483647',
        ]);

        $query = DB::table('contratos');

        if (!empty($validated['cliente'])) {
            $query->where('cliente', 'LIKE', '%' . $validated['cliente'] . '%');
        }

        if (!empty($validated['obra'])) {
            $query->where('obra', 'LIKE', '%' . $validated['obra'] . '%');
        }

        // Filtro para contratos "activos" (que no han vencido)
        if (!empty($validated['solo_activos']) && $validated['solo_activos'] === true) {
            $query->whereDate('fecha_terminacion_obra', '>=', Carbon::today()->toDateString());
        }

        // Filtro por rango de fechas de terminación
        if (!empty($validated['fecha_inicio'])) {
            $query->whereDate('fecha_terminacion_obra', '>=', $validated['fecha_inicio']);
        }

        if (!empty($validated['fecha_fin'])) {
            $query->whereDate('fecha_terminacion_obra', '<=', $validated['fecha_fin']);
        }

        $limite = (int) ($validated['limite'] ?? 10);
        $pagina = (int) ($validated['pagina'] ?? 1);
        $paginado = isset($validated['pagina']);

        $totalRegistros = (clone $query)->count();

        $contratos = $query->orderByDesc('created_at')
            ->orderBy('id')
            ->forPage($pagina, $limite)
            ->get([
                'id',
                'consecutivo',
                'contrato_no',
                'cliente',
                'obra',
                'lugar',
                'total_contrato',
                'total_facturado',
                'liquido_a_cobrar',
                'fecha_inicio_obra',
                'fecha_terminacion_obra'
            ]);

        if (!$paginado && $contratos->isEmpty()) {
            return Response::text("No se encontraron contratos con los filtros proporcionados.");
        }

        $resultado = $contratos->map(function ($c) {
            return [
                'id_contrato'        => $c->id,
                'numero_obra'        => $c->consecutivo,
                'contrato_no'        => $c->contrato_no,
                'cliente'            => $c->cliente,
                'obra'               => $c->obra,
                'lugar'              => $c->lugar,
                'monto_total'        => '$' . number_format($c->total_contrato, 2),
                'monto_facturado'    => '$' . number_format($c->total_facturado, 2),
                'liquido_a_cobrar'   => '$' . number_format($c->liquido_a_cobrar, 2),
                'fecha_inicio'       => $c->fecha_inicio_obra,
                'fecha_termino'      => $c->fecha_terminacion_obra,
            ];
        });

        $resultado = ['total_registros' => $totalRegistros, 'mostrados' => $resultado->count(), 'contratos' => $resultado];
        if ($paginado) {
            $resultado += $this->paginaListado($validated, $totalRegistros);
        }

        return $this->responderListado($resultado);
    }
}