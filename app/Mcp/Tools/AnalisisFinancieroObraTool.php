<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Illuminate\Support\Facades\DB;

#[Description('Análisis financiero preliminar por ID único de contrato. Compara monto contratado, compras ordenadas, destajos y cobros. NO representa utilidad real ni costos pagados.')]
class AnalisisFinancieroObraTool extends BaseAnalisisObraTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id_contrato' => $schema->string()->description('ID único de contratos.id, obligatorio')->required(),
            'fecha_inicio' => $schema->string()->description('Inicio de movimientos por created_at (Y-m-d), opcional'),
            'fecha_fin' => $schema->string()->description('Fin de movimientos por created_at (Y-m-d), opcional'),
        ];
    }

    public function handle(Request $request): Response
    {
        $v = $request->validate([
            'id_contrato' => 'required|string|max:32',
            'fecha_inicio' => 'nullable|date_format:Y-m-d',
            'fecha_fin' => 'nullable|date_format:Y-m-d|after_or_equal:fecha_inicio',
        ]);
        $d = $this->datos($v['id_contrato'], $v['fecha_inicio'] ?? null, $v['fecha_fin'] ?? null);
        if (!$d) return Response::text('No se encontró el contrato solicitado.');
        $d['saldo_teorico_contrato_menos_ordenes_y_destajos'] = round($d['importe_contrato_registrado'] - $d['compras_ordenadas_total'] - $d['destajos_contratados_total'], 2);
        $d['formula_saldo_teorico'] = 'importe_contrato_registrado - compras_ordenadas_total - destajos_contratados_total';
        $d['es_utilidad_real'] = false;
        $d['advertencia_financiera'] = 'Indicador preliminar, puede mezclar bases con IVA; no incluye todos los costos, ajustes, pagos ni retenciones. No usar como utilidad real.';
        return $this->respuesta($d);
    }
}
