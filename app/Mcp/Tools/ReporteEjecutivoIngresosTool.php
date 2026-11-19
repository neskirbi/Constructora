<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Reporte ejecutivo de contratación e ingresos. Filtra contratos por fecha_contrato y calcula totales completos de contratos, convenios, estimaciones, deducciones y cobros. Permite detalle paginado sin truncar los acumulados. Solo lectura.')]
class ReporteEjecutivoIngresosTool extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'fecha_inicio' => $schema->string()->description('Fecha inicial de firma de contrato, Y-m-d')->required(),
            'fecha_fin' => $schema->string()->description('Fecha final de firma de contrato, Y-m-d')->required(),
            'cliente' => $schema->string()->description('Filtro opcional por nombre de cliente'),
            'empresa' => $schema->string()->description('Filtro opcional por empresa'),
            'incluir_detalle' => $schema->boolean()->description('Incluir desglose de obras; predeterminado true'),
            'limite' => $schema->integer()->description('Número de obras por página (1-100; predeterminado 30)'),
            'pagina' => $schema->integer()->description('Página de obras, comenzando en 1'),
        ];
    }

    public function handle(Request $request): Response
    {
        $p = $request->validate([
            'fecha_inicio' => 'required|date_format:Y-m-d',
            'fecha_fin' => 'required|date_format:Y-m-d|after_or_equal:fecha_inicio',
            'cliente' => 'nullable|string|max:200',
            'empresa' => 'nullable|string|max:200',
            'incluir_detalle' => 'nullable|boolean',
            'limite' => 'nullable|integer|min:1|max:100',
            'pagina' => 'nullable|integer|min:1|max:2147483647',
        ]);

        // Agregar por contrato ANTES del JOIN evita multiplicar importes cuando
        // existen varias estimaciones y varios convenios para una misma obra.
        $convenios = DB::table('ampliacionesmonto')
            ->select('id_contrato')
            ->selectRaw('COUNT(*) AS numero_convenios')
            ->selectRaw('COALESCE(SUM(total),0) AS total_convenios')
            ->groupBy('id_contrato');

        $estimaciones = DB::table('ingresos')
            ->select('id_contrato')
            ->selectRaw('COUNT(*) AS numero_estimaciones')
            ->selectRaw('COALESCE(SUM(importe_estimacion),0) AS importe_estimaciones')
            ->selectRaw('COALESCE(SUM(importe_iva),0) AS iva_estimaciones')
            ->selectRaw('COALESCE(SUM(total_estimacion_con_iva),0) AS estimaciones_con_iva')
            ->selectRaw('COALESCE(SUM(total_deducciones),0) AS deducciones')
            ->selectRaw('COALESCE(SUM(total_estimacion_con_iva - COALESCE(total_deducciones,0)),0) AS facturado_segun_export')
            ->selectRaw('COALESCE(SUM(estimado_menos_deducciones),0) AS liquido_a_cobrar_export')
            ->selectRaw('COALESCE(SUM(liquido_cobrado),0) AS liquido_cobrado')
            ->selectRaw('COALESCE(SUM(COALESCE(estimado_menos_deducciones,0) - COALESCE(liquido_cobrado,0)),0) AS liquido_pendiente')
            ->groupBy('id_contrato');

        $base = DB::table('contratos AS c')
            ->leftJoinSub($convenios, 'a', 'a.id_contrato', '=', 'c.id')
            ->leftJoinSub($estimaciones, 'i', 'i.id_contrato', '=', 'c.id')
            ->whereDate('c.fecha_contrato', '>=', $p['fecha_inicio'])
            ->whereDate('c.fecha_contrato', '<=', $p['fecha_fin']);

        if (!empty($p['cliente'])) {
            $base->where('c.cliente', 'like', '%' . $p['cliente'] . '%');
        }
        if (!empty($p['empresa'])) {
            $base->where('c.empresa', 'like', '%' . $p['empresa'] . '%');
        }

        // Agregado sobre TODOS los contratos filtrados, independientemente de la página.
        $totales = (clone $base)->selectRaw('COUNT(*) AS contratos')
            ->selectRaw('COALESCE(SUM(c.total),0) AS importe_contratado')
            ->selectRaw('COALESCE(SUM(c.monto_anticipo),0) AS anticipo_pactado')
            ->selectRaw('COALESCE(SUM(COALESCE(a.total_convenios,0)),0) AS convenios')
            ->selectRaw('COALESCE(SUM(COALESCE(a.numero_convenios,0)),0) AS numero_convenios')
            ->selectRaw('COALESCE(SUM(COALESCE(i.numero_estimaciones,0)),0) AS numero_estimaciones')
            ->selectRaw('COALESCE(SUM(COALESCE(i.importe_estimaciones,0)),0) AS importe_estimaciones')
            ->selectRaw('COALESCE(SUM(COALESCE(i.iva_estimaciones,0)),0) AS iva_estimaciones')
            ->selectRaw('COALESCE(SUM(COALESCE(i.estimaciones_con_iva,0)),0) AS estimaciones_con_iva')
            ->selectRaw('COALESCE(SUM(COALESCE(i.deducciones,0)),0) AS deducciones')
            ->selectRaw('COALESCE(SUM(COALESCE(i.facturado_segun_export,0)),0) AS facturado_segun_export')
            ->selectRaw('COALESCE(SUM(COALESCE(i.liquido_a_cobrar_export,0)),0) AS liquido_a_cobrar_export')
            ->selectRaw('COALESCE(SUM(COALESCE(i.liquido_cobrado,0)),0) AS liquido_cobrado')
            ->selectRaw('COALESCE(SUM(COALESCE(i.liquido_pendiente,0)),0) AS liquido_pendiente')
            ->first();

        $totalContratos = (int) $totales->contratos;
        $limite = $p['limite'] ?? 30;
        $pagina = $p['pagina'] ?? 1;
        $detalle = [];
        if ($p['incluir_detalle'] ?? true) {
            $filas = (clone $base)
                ->select([
                    'c.id', 'c.consecutivo', 'c.empresa', 'c.contrato_no',
                    'c.obra', 'c.refinterna', 'c.cliente', 'c.fecha_contrato',
                    'c.fecha_inicio_obra', 'c.fecha_terminacion_obra',
                    'c.total', 'c.monto_anticipo',
                ])
                ->selectRaw('COALESCE(a.numero_convenios,0) AS numero_convenios')
                ->selectRaw('COALESCE(a.total_convenios,0) AS convenios')
                ->selectRaw('COALESCE(i.numero_estimaciones,0) AS numero_estimaciones')
                ->selectRaw('COALESCE(i.estimaciones_con_iva,0) AS estimaciones_con_iva')
                ->selectRaw('COALESCE(i.deducciones,0) AS deducciones')
                ->selectRaw('COALESCE(i.facturado_segun_export,0) AS facturado_segun_export')
                ->selectRaw('COALESCE(i.liquido_a_cobrar_export,0) AS liquido_a_cobrar_export')
                ->selectRaw('COALESCE(i.liquido_cobrado,0) AS liquido_cobrado')
                ->selectRaw('COALESCE(i.liquido_pendiente,0) AS liquido_pendiente')
                ->orderBy('c.consecutivo')
                ->orderBy('c.id')
                ->offset(($pagina - 1) * $limite)
                ->limit($limite)
                ->get();

            $detalle = $filas->map(function ($r) {
                return [
                    'id_contrato' => $r->id,
                    'numero_obra' => $r->consecutivo,
                    'empresa' => $r->empresa,
                    'numero_contrato' => $r->contrato_no,
                    'obra' => $r->obra,
                    'referencia_interna' => $r->refinterna,
                    'cliente' => $r->cliente,
                    'fecha_contrato' => $r->fecha_contrato,
                    'fecha_inicio_obra' => $r->fecha_inicio_obra,
                    'fecha_terminacion_obra' => $r->fecha_terminacion_obra,
                    'importe_contrato' => (float) $r->total,
                    'anticipo_pactado' => (float) $r->monto_anticipo,
                    'numero_convenios' => (int) $r->numero_convenios,
                    'convenios' => (float) $r->convenios,
                    'total_contrato_mas_convenios_indicativo' => (float) $r->total + (float) $r->convenios,
                    'numero_estimaciones' => (int) $r->numero_estimaciones,
                    'estimaciones_con_iva' => (float) $r->estimaciones_con_iva,
                    'deducciones' => (float) $r->deducciones,
                    'facturado_segun_export' => (float) $r->facturado_segun_export,
                    'liquido_a_cobrar_segun_export' => (float) $r->liquido_a_cobrar_export,
                    'liquido_cobrado' => (float) $r->liquido_cobrado,
                    'liquido_pendiente_segun_export' => (float) $r->liquido_pendiente,
                ];
            })->all();
        }

        $resultado = [
            'tipo_reporte' => 'ejecutivo_contratacion_e_ingresos',
            'fecha_filtro' => 'contratos.fecha_contrato',
            'periodo' => ['inicio' => $p['fecha_inicio'], 'fin' => $p['fecha_fin']],
            'filtros' => ['cliente' => $p['cliente'] ?? null, 'empresa' => $p['empresa'] ?? null],
            'moneda' => 'MXN (confirmar moneda configurada en ERP)',
            'acumulado' => [
                'contratos' => $totalContratos,
                'importe_contratado' => (float) $totales->importe_contratado,
                'anticipo_pactado' => (float) $totales->anticipo_pactado,
                'numero_convenios' => (int) $totales->numero_convenios,
                'convenios' => (float) $totales->convenios,
                'contrato_mas_convenios_indicativo' => (float) $totales->importe_contratado + (float) $totales->convenios,
                'numero_estimaciones' => (int) $totales->numero_estimaciones,
                'importe_estimaciones_sin_iva' => (float) $totales->importe_estimaciones,
                'iva_estimaciones' => (float) $totales->iva_estimaciones,
                'estimaciones_con_iva' => (float) $totales->estimaciones_con_iva,
                'deducciones' => (float) $totales->deducciones,
                'facturado_segun_formula_export' => (float) $totales->facturado_segun_export,
                'liquido_a_cobrar_segun_export' => (float) $totales->liquido_a_cobrar_export,
                'liquido_cobrado' => (float) $totales->liquido_cobrado,
                'liquido_pendiente_segun_export' => (float) $totales->liquido_pendiente,
            ],
            'paginacion' => [
                'pagina' => $pagina,
                'limite' => $limite,
                'total_contratos' => $totalContratos,
                'total_registros' => $totalContratos,
                'total_paginas' => (int) ceil($totalContratos / $limite),
                'detalle_incluido' => (bool) ($p['incluir_detalle'] ?? true),
            ],
            'contratos' => $detalle,
            'notas' => [
                'El periodo filtra la FECHA DE FIRMA del contrato, no las fechas de factura ni cobro.',
                'Las estimaciones y cobros son acumulados históricos de los contratos seleccionados, no movimientos realizados necesariamente en el periodo.',
                'La suma de convenios puede duplicar montos si ampliacionesmonto guarda importes acumulados en vez de incrementales; verificar regla del ERP.',
                'Verificar si contratos.total ya incluye ampliaciones antes de usar contrato_mas_convenios_indicativo.',
                'Facturado según export = total_estimacion_con_iva - total_deducciones; no equivale necesariamente a facturación fiscal.',
                'Líquido a cobrar según export = estimado_menos_deducciones; pendiente = esa cifra menos liquido_cobrado.',
                'Anticipo pactado no equivale a anticipo efectivamente cobrado.',
                'Los totales incluyen todos los contratos filtrados; el detalle sí está paginado.',
            ],
        ];

        return Response::text(json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
