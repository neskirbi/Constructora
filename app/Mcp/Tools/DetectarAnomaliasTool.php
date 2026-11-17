<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Illuminate\Support\Facades\DB;

#[Description('Detecta señales administrativas para revisión en una obra: compras sin factura, inconsistencias aritméticas, posibles duplicados y fechas de contratos. No determina fraude. Solo lectura.')]
class DetectarAnomaliasTool extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id_contrato' => $schema->string()->description('ID único de contrato, obligatorio')->required(),
            'fecha_inicio' => $schema->string()->description('Fecha inicial de creación de compras Y-m-d, opcional'),
            'fecha_fin' => $schema->string()->description('Fecha final de creación de compras Y-m-d, opcional'),
            'limite' => $schema->integer()->description('Máximo de alertas, 1 a 100; por defecto 30'),
        ];
    }

    public function handle(Request $request): Response
    {
        $v = $request->validate([
            'id_contrato' => 'required|string|max:32',
            'fecha_inicio' => 'nullable|date_format:Y-m-d',
            'fecha_fin' => 'nullable|date_format:Y-m-d|after_or_equal:fecha_inicio',
            'limite' => 'nullable|integer|min:1|max:100',
        ]);
        $c = DB::table('contratos')->where('id', $v['id_contrato'])->first();
        if (!$c) return Response::text('No se encontró el contrato solicitado.');
        $limite = $v['limite'] ?? 30;
        $q = DB::table('compras')->where('id_contrato', $c->id);
        if (!empty($v['fecha_inicio'])) $q->whereDate('created_at', '>=', $v['fecha_inicio']);
        if (!empty($v['fecha_fin'])) $q->whereDate('created_at', '<=', $v['fecha_fin']);
        $alertas = [];
        $agregar = function (array $alerta) use (&$alertas, $limite) {
            if (count($alertas) < $limite) $alertas[] = $alerta;
        };
        if ($c->fecha_inicio_obra && $c->fecha_terminacion_obra && $c->fecha_inicio_obra > $c->fecha_terminacion_obra) {
            $agregar(['tipo' => 'fechas_invertidas', 'tabla' => 'contratos', 'id' => $c->id, 'motivo' => 'Inicio posterior a terminación']);
        }
        $sinFactura = (clone $q)->where('factura', 0);
        $totalSinFactura = (clone $sinFactura)->count();
        if ($totalSinFactura) {
            $agregar(['tipo' => 'compras_sin_factura', 'tabla' => 'compras', 'total_registros' => $totalSinFactura, 'monto_total' => (float) (clone $sinFactura)->sum('total'), 'ids_muestra' => (clone $sinFactura)->orderBy('id')->limit(10)->pluck('id')->all(), 'motivo' => 'Órdenes de compra sin factura registrada; no implica falta de pago']);
        }
        $inconsistencias = (clone $q)->whereRaw('ABS(COALESCE(costo_operado,0) + COALESCE(iva,0) - COALESCE(total,0)) > 0.05');
        $totalInconsistencias = (clone $inconsistencias)->count();
        if ($totalInconsistencias) {
            $agregar(['tipo' => 'diferencia_subtotal_iva_total', 'tabla' => 'compras', 'total_registros' => $totalInconsistencias, 'ids_muestra' => (clone $inconsistencias)->orderBy('id')->limit(10)->pluck('id')->all(), 'motivo' => 'Diferencia aritmética superior a 0.05; verificar descuentos y reglas del ERP']);
        }
        $duplicados = (clone $q)->select('numeracion', DB::raw('COUNT(*) as cantidad'))
            ->groupBy('numeracion')->havingRaw('COUNT(*) > 1')->orderBy('numeracion')->limit($limite)->get();
        foreach ($duplicados as $g) {
            $ids = (clone $q)->where('numeracion', $g->numeracion)->orderBy('id')->limit(10)->pluck('id')->all();
            $agregar(['tipo' => 'posible_numeracion_repetida', 'tabla' => 'compras', 'numeracion' => $g->numeracion, 'cantidad' => $g->cantidad, 'ids_muestra' => $ids, 'motivo' => 'Revisar si la numeración debe ser única dentro de la obra']);
        }
        return Response::text(json_encode([
            'id_contrato' => $c->id, 'numero_obra' => $c->consecutivo, 'obra' => $c->obra, 'frente' => $c->frente,
            'fecha_consulta' => now()->toIso8601String(), 'periodo_compras' => ['inicio' => $v['fecha_inicio'] ?? null, 'fin' => $v['fecha_fin'] ?? null],
            'alertas' => $alertas, 'limite_alertas' => $limite,
            'nota' => 'Las alertas son indicios, no evidencia de fraude. Los IDs son muestras; revisar en ERP. Los grupos de duplicados pueden estar truncados por el límite.'
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }
}
