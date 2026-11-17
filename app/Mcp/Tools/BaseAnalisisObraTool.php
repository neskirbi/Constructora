<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Illuminate\Support\Facades\DB;

abstract class BaseAnalisisObraTool extends Tool
{
    protected function baseQuery(string $tabla, string $id, ?string $inicio, ?string $fin)
    {
        $q = DB::table($tabla)->where('id_contrato', $id);
        if ($inicio) $q->whereDate('created_at', '>=', $inicio);
        if ($fin) $q->whereDate('created_at', '<=', $fin);
        return $q;
    }

    protected function datos(string $id, ?string $inicio, ?string $fin): ?array
    {
        $c = DB::table('contratos')->where('id', $id)->first();
        if (!$c) return null;
        $compras = $this->baseQuery('compras', $id, $inicio, $fin);
        $destajos = $this->baseQuery('destajos', $id, $inicio, $fin);
        $ingresos = $this->baseQuery('ingresos', $id, $inicio, $fin);
        $ampliaciones = (float) DB::table('ampliacionesmonto')->where('id_contrato', $id)->sum('total');
        $comp = (float) (clone $compras)->sum('total');
        $dest = (float) (clone $destajos)->sum('total');
        $fact = (float) (clone $ingresos)->sum('total_estimacion_con_iva');
        $cob = (float) (clone $ingresos)->sum('liquido_cobrado');
        $cobrar = (float) (clone $ingresos)->sum('por_cobrar');
        return [
            'id_contrato' => $c->id,
            'numero_obra' => $c->consecutivo,
            'contrato_no' => $c->contrato_no,
            'frente' => $c->frente,
            'obra' => $c->obra,
            'cliente' => $c->cliente,
            'moneda' => 'MXN (verificar configuración del ERP)',
            'periodo_movimientos' => ['inicio' => $inicio, 'fin' => $fin, 'campo_fecha' => 'created_at'],
            'importe_contrato_registrado' => (float) $c->total_contrato,
            'ampliaciones_monto_registradas' => $ampliaciones,
            'advertencia_ampliaciones' => 'Verificar si total_contrato ya incluye ampliaciones antes de sumarlas',
            'compras_ordenadas_total' => $comp,
            'compras_ordenes' => (clone $compras)->count(),
            'compras_sin_factura_total' => (float) (clone $compras)->where('factura', 0)->sum('total'),
            'destajos_contratados_total' => $dest,
            'destajos_registros' => (clone $destajos)->count(),
            'estimaciones_con_iva_total' => $fact,
            'liquido_cobrado_estimaciones' => $cob,
            'por_cobrar_estimaciones' => $cobrar,
            'requisiciones_pendientes' => DB::table('requisiciones')->where('contrato_id', $id)->where('procesada', 0)->count(),
            'requisiciones_procesadas' => DB::table('requisiciones')->where('contrato_id', $id)->where('procesada', 1)->count(),
            'fecha_consulta' => now()->toIso8601String(),
            'fuentes' => ['contratos', 'ampliacionesmonto', 'compras', 'destajos', 'ingresos', 'requisiciones'],
            'limitaciones' => ['Compras son órdenes, no pagos', 'Destajos son compromisos, no pagos', 'Las estimaciones no equivalen necesariamente a facturas fiscales', 'No se dispone de todos los costos ni pagos para calcular utilidad real', 'Las requisiciones se cuentan sin filtro de fechas']
        ];
    }

    protected function respuesta(array $datos): Response
    {
        return Response::text(json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE));
    }

}
