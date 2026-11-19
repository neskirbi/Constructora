<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

#[Description('Consulta las requisiciones de material de la constructora. Permite filtrar por contrato, por estatus de procesamiento o por rango de fechas.')]
class ConsultarRequisicionesTool extends Tool
{
    use PaginaListado;

    public function schema(JsonSchema $schema): array
    {
        return [
            'id_contrato' => $schema->string()
                ->description('ID del contrato para filtrar (opcional)'),
            'procesada' => $schema->boolean()
                ->description('Si es true, devuelve solo las requisiciones ya procesadas. Si es false, solo las pendientes (opcional)'),
            'fecha_inicio' => $schema->string()
                ->description('Fecha de inicio de solicitud para filtrar (formato Y-m-d, opcional)'),
            'fecha_fin' => $schema->string()
                ->description('Fecha final de solicitud para filtrar (formato Y-m-d, opcional)'),
            'pagina' => $schema->integer()->description('Página desde 1. Enviar para obtener datos y metadatos de paginación.'),
            'limite' => $schema->integer()
                ->description('Número máximo de requisiciones a devolver (por defecto 10)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'id_contrato'  => 'nullable|string',
            'procesada'    => 'nullable|boolean',
            'fecha_inicio' => 'nullable|date_format:Y-m-d',
            'fecha_fin'    => 'nullable|date_format:Y-m-d|after_or_equal:fecha_inicio',
            'limite'       => 'nullable|integer|min:1|max:50',
            'pagina' => 'nullable|integer|min:1|max:2147483647',
        ]);

        $query = DB::table('requisiciones')
            ->leftJoin('contratos', 'requisiciones.contrato_id', '=', 'contratos.id')
            ->select(
                'requisiciones.id',
                'requisiciones.consecutivo',
                'requisiciones.fecha_solicitud',
                'requisiciones.fecha_entrega',
                'contratos.obra as nombre_obra',
                'requisiciones.frente',
                'requisiciones.especialidad',
                'requisiciones.procesada'
            );

        if (!empty($validated['id_contrato'])) {
            $query->where('requisiciones.contrato_id', $validated['id_contrato']);
        }

        if (isset($validated['procesada'])) {
            $query->where('requisiciones.procesada', $validated['procesada'] ? 1 : 0);
        }

        if (!empty($validated['fecha_inicio'])) {
            $query->whereDate('requisiciones.fecha_solicitud', '>=', $validated['fecha_inicio']);
        }

        if (!empty($validated['fecha_fin'])) {
            $query->whereDate('requisiciones.fecha_solicitud', '<=', $validated['fecha_fin']);
        }

        $limite = (int) ($validated['limite'] ?? 10);
        $pagina = (int) ($validated['pagina'] ?? 1);
        $paginado = isset($validated['pagina']);

        $totalRegistros = $paginado ? (clone $query)->count() : 0;
        $requisiciones = $query->orderByDesc('requisiciones.fecha_solicitud')
            ->orderBy('requisiciones.id')
            ->forPage($pagina, $limite)
            ->get();

        if (!$paginado && $requisiciones->isEmpty()) {
            return Response::text("No se encontraron requisiciones con los filtros proporcionados.");
        }

        $materiales = DB::table('requisicion_detalle')
            ->whereIn('requisicion_id', $requisiciones->pluck('id'))
            ->get(['requisicion_id', 'clave', 'descripcion', 'unidad', 'cantidad'])
            ->groupBy('requisicion_id');

        $resultado = $requisiciones->map(function ($r) use ($materiales) {
            $detalles = $materiales->get($r->id, collect());

            return [
                'consecutivo'    => $r->consecutivo,
                'fecha_solicitud'=> $r->fecha_solicitud,
                'fecha_entrega'  => $r->fecha_entrega,
                'obra'           => $r->nombre_obra ?? 'Sin obra asignada',
                'frente'         => $r->frente,
                'especialidad'   => $r->especialidad,
                'estatus'        => $r->procesada ? 'Procesada' : 'Pendiente',
                'materiales'     => $detalles->map(function($d) {
                    return [
                        'clave'       => $d->clave,
                        'descripcion' => $d->descripcion,
                        'unidad'      => $d->unidad,
                        'cantidad'    => $d->cantidad
                    ];
                })
            ];
        });

        if ($paginado) {
            return $this->responderListado([
                ...$this->paginaListado($validated, $totalRegistros),
                'requisiciones' => $resultado,
            ]);
        }

        return $this->responderListado($resultado);
    }
}