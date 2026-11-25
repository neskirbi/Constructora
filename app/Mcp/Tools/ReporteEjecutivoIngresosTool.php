<?php

namespace App\Mcp\Tools;

use App\Exports\IngresosExport;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Reporte ejecutivo de ingresos calculado desde la misma consulta y el mismo mapeo de 41 columnas que utiliza el Excel del ERP. Acumulados completos y desglose paginado, solo lectura.')]
class ReporteEjecutivoIngresosTool extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'fecha_inicio' => $schema->string()->description('Fecha inicial de firma del contrato, Y-m-d; sin fecha, se incluyen todas las obras.'),
            'fecha_fin' => $schema->string()->description('Fecha final de firma del contrato, Y-m-d; sin fecha, se incluyen todas las obras.'),
            'obra_desde' => $schema->number()->description('Número mínimo de obra, por ejemplo 419.'),
            'cliente' => $schema->string()->description('Filtro opcional por nombre de cliente.'),
            'empresa' => $schema->string()->description('Filtro opcional por empresa.'),
            'incluir_borradores' => $schema->boolean()->description('Incluir facturas BORRADOR, como hace el Excel; predeterminado true.'),
            'incluir_detalle' => $schema->boolean()->description('Incluir resumen paginado por obra; predeterminado true.'),
            'limite' => $schema->integer()->description('Número de obras por página (1 a 100; predeterminado 30).'),
            'pagina' => $schema->integer()->description('Página de obras, desde 1.'),
            'incluir_filas_excel' => $schema->boolean()->description('Entregar filas con las 41 columnas originales del Excel; predeterminado false.'),
            'limite_filas' => $schema->integer()->description('Número de filas del Excel por página (1 a 100; predeterminado 30).'),
            'pagina_filas' => $schema->integer()->description('Página de filas del Excel, desde 1.'),
        ];
    }

    public function handle(Request $request): Response
    {
        $p = $request->validate([
            'fecha_inicio' => 'nullable|date_format:Y-m-d',
            'fecha_fin' => 'nullable|date_format:Y-m-d|after_or_equal:fecha_inicio',
            'obra_desde' => 'nullable|numeric|min:0',
            'cliente' => 'nullable|string|max:200',
            'empresa' => 'nullable|string|max:200',
            'incluir_borradores' => 'nullable|boolean',
            'incluir_detalle' => 'nullable|boolean',
            'limite' => 'nullable|integer|min:1|max:100',
            'pagina' => 'nullable|integer|min:1|max:2147483647',
            'incluir_filas_excel' => 'nullable|boolean',
            'limite_filas' => 'nullable|integer|min:1|max:100',
            'pagina_filas' => 'nullable|integer|min:1|max:2147483647',
        ]);

        // La consulta y el mapeo deben permanecer en IngresosExport: el MCP NO
        // debe recalcular las fórmulas del Excel con campos alternativos.
        $exportador = new IngresosExport('todos');
        $query = $exportador->query()->addSelect('ingresos.id_contrato AS __id_contrato');

        if (!empty($p['fecha_inicio'])) {
            $query->whereDate('contratos.fecha_contrato', '>=', $p['fecha_inicio']);
        }
        if (!empty($p['fecha_fin'])) {
            $query->whereDate('contratos.fecha_contrato', '<=', $p['fecha_fin']);
        }
        if (isset($p['obra_desde'])) {
            $query->where('contratos.consecutivo', '>=', $p['obra_desde']);
        }
        if (!empty($p['cliente'])) {
            $query->where('contratos.cliente', 'like', '%' . $p['cliente'] . '%');
        }
        if (!empty($p['empresa'])) {
            $query->where('contratos.empresa', 'like', '%' . $p['empresa'] . '%');
        }
        $incluirBorradores = $p['incluir_borradores'] ?? true;
        if (!$incluirBorradores) {
            $query->whereRaw("UPPER(TRIM(COALESCE(ingresos.factura, ''))) <> ?", ['BORRADOR']);
        }

        $pagina = (int) ($p['pagina'] ?? 1);
        $limite = (int) ($p['limite'] ?? 30);
        $paginaFilas = (int) ($p['pagina_filas'] ?? 1);
        $limiteFilas = (int) ($p['limite_filas'] ?? 30);
        $mostrarFilas = (bool) ($p['incluir_filas_excel'] ?? false);
        $inicioFilas = ($paginaFilas - 1) * $limiteFilas;
        $finFilas = $inicioFilas + $limiteFilas;
        $encabezados = $exportador->headings();
        $filasExcel = [];
        $numeroFilas = 0;
        $numeroBorradores = 0;
        $obras = [];

        // Se recorren todas las filas para que el acumulado NO dependa de la
        // paginación. Cada fila numérica viene directamente de map() del Excel.
        foreach ($query->cursor() as $r) {
            $fila = $exportador->map($r);
            $id = (string) $r->__id_contrato;
            $numeroFilas++;
            if (strtoupper(trim((string) $fila[17])) === 'BORRADOR') {
                $numeroBorradores++;
            }
            if ($mostrarFilas && $numeroFilas > $inicioFilas && $numeroFilas <= $finFilas) {
                $filasExcel[] = $fila;
            }

            if (!isset($obras[$id])) {
                $obras[$id] = [
                    'id_contrato' => $id,
                    'numero_obra' => $fila[0],
                    'empresa' => $fila[1],
                    'numero_contrato' => $fila[2],
                    'obra' => $fila[3],
                    'referencia_interna' => $fila[4],
                    'cliente' => $fila[5],
                    'fecha_contrato' => $r->fecha_contrato,
                    'fecha_inicio_obra' => $r->fecha_inicio_obra,
                    'fecha_terminacion_obra' => $r->fecha_terminacion_obra,
                    'importe_contrato' => (float) $fila[11],
                    'anticipo_pactado' => (float) $fila[10],
                    'numero_convenios' => 0,
                    'convenios' => (float) $fila[12],
                    'total_contrato_mas_convenios_indicativo' => (float) $fila[13],
                    'numero_estimaciones' => 0,
                    'importe_estimaciones_sin_iva' => 0.0,
                    'iva_estimaciones' => 0.0,
                    'estimaciones_con_iva' => 0.0,
                    'deducciones' => 0.0,
                    'facturado_segun_export' => 0.0,
                    'liquido_a_cobrar_segun_export' => 0.0,
                    'liquido_cobrado' => 0.0,
                    'liquido_pendiente_segun_export' => 0.0,
                ];
            }
            $obras[$id]['numero_estimaciones']++;
            $obras[$id]['importe_estimaciones_sin_iva'] += (float) $fila[19];
            $obras[$id]['iva_estimaciones'] += (float) $fila[20];
            $obras[$id]['estimaciones_con_iva'] += (float) $fila[21];
            $obras[$id]['deducciones'] += (float) $fila[31];
            $obras[$id]['facturado_segun_export'] += (float) $fila[32];
            $obras[$id]['liquido_a_cobrar_segun_export'] += (float) $fila[33];
            $obras[$id]['liquido_cobrado'] += (float) $fila[34];
            $obras[$id]['liquido_pendiente_segun_export'] += (float) $fila[35];
        }

        // El conteo histórico de convenios es informativo. Para el IMPORTE se
        // respeta el convenio que el exportador pone en su columna M.
        if ($obras) {
            $conteos = DB::table('ampliacionesmonto')
                ->whereIn('id_contrato', array_keys($obras))
                ->select('id_contrato')
                ->selectRaw('COUNT(*) AS cantidad')
                ->groupBy('id_contrato')
                ->pluck('cantidad', 'id_contrato');
            foreach ($obras as $id => &$obra) {
                $obra['numero_convenios'] = (int) ($conteos[$id] ?? 0);
            }
            unset($obra);
        }

        $total = [
            'contratos' => count($obras),
            'importe_contratado' => 0.0,
            'anticipo_pactado' => 0.0,
            'numero_convenios' => 0,
            'convenios' => 0.0,
            'contrato_mas_convenios_indicativo' => 0.0,
            'numero_estimaciones' => 0,
            'importe_estimaciones_sin_iva' => 0.0,
            'iva_estimaciones' => 0.0,
            'estimaciones_con_iva' => 0.0,
            'deducciones' => 0.0,
            'facturado_segun_formula_export' => 0.0,
            'liquido_a_cobrar_segun_export' => 0.0,
            'liquido_cobrado' => 0.0,
            'liquido_pendiente_segun_export' => 0.0,
        ];
        $equivalencias = [
            'importe_contratado' => 'importe_contrato',
            'anticipo_pactado' => 'anticipo_pactado',
            'numero_convenios' => 'numero_convenios',
            'convenios' => 'convenios',
            'contrato_mas_convenios_indicativo' => 'total_contrato_mas_convenios_indicativo',
            'numero_estimaciones' => 'numero_estimaciones',
            'importe_estimaciones_sin_iva' => 'importe_estimaciones_sin_iva',
            'iva_estimaciones' => 'iva_estimaciones',
            'estimaciones_con_iva' => 'estimaciones_con_iva',
            'deducciones' => 'deducciones',
            'facturado_segun_formula_export' => 'facturado_segun_export',
            'liquido_a_cobrar_segun_export' => 'liquido_a_cobrar_segun_export',
            'liquido_cobrado' => 'liquido_cobrado',
            'liquido_pendiente_segun_export' => 'liquido_pendiente_segun_export',
        ];
        foreach ($obras as $obra) {
            foreach ($equivalencias as $destino => $origen) {
                $total[$destino] += $obra[$origen];
            }
        }
        foreach ($total as $campo => $valor) {
            if (!in_array($campo, ['contratos', 'numero_convenios', 'numero_estimaciones'], true)) {
                $total[$campo] = round($valor, 2);
            }
        }

        $resumenes = array_values($obras);
        $detalle = ($p['incluir_detalle'] ?? true)
            ? array_slice($resumenes, ($pagina - 1) * $limite, $limite)
            : [];
        $resultado = [
            'tipo_reporte' => 'ejecutivo_contratacion_e_ingresos',
            'fuente' => 'App\\Exports\\IngresosExport::query + ::map + ::headings',
            'fecha_filtro' => (!empty($p['fecha_inicio']) || !empty($p['fecha_fin'])) ? 'contratos.fecha_contrato' : null,
            'periodo' => ['inicio' => $p['fecha_inicio'] ?? null, 'fin' => $p['fecha_fin'] ?? null],
            'filtros' => [
                'obra_desde' => $p['obra_desde'] ?? null,
                'cliente' => $p['cliente'] ?? null,
                'empresa' => $p['empresa'] ?? null,
                'incluir_borradores' => $incluirBorradores,
            ],
            'moneda' => 'MXN (confirmar moneda configurada en ERP)',
            'acumulado' => $total,
            'paginacion' => [
                'pagina' => $pagina,
                'limite' => $limite,
                'total_contratos' => count($obras),
                'total_registros' => count($obras),
                'total_paginas' => (int) ceil(count($obras) / $limite),
                'detalle_incluido' => (bool) ($p['incluir_detalle'] ?? true),
            ],
            'contratos' => $detalle,
            'filas_excel' => $mostrarFilas ? [
                'encabezados' => $encabezados,
                'registros' => $filasExcel,
                'paginacion' => [
                    'pagina' => $paginaFilas,
                    'limite' => $limiteFilas,
                    'total_registros' => $numeroFilas,
                    'total_paginas' => (int) ceil($numeroFilas / $limiteFilas),
                ],
            ] : null,
            'numero_filas_excel' => $numeroFilas,
            'numero_borradores' => $numeroBorradores,
            'notas' => [
                'Los importes de estimaciones, deducciones y saldos provienen de map() de IngresosExport, no de otros campos del MCP.',
                'El convenio por obra es el de la columna M del Excel (último registro por fecha de creación); NO es la suma histórica.',
                'Importes de contrato y convenio se cuentan una vez por obra; el Excel los repite por cada estimación.',
                'Sin fechas, se incluyen las mismas filas que el Excel general. Con fechas, se filtra por firma de contrato.',
                'Se incluyen borradores, salvo que incluir_borradores sea false.',
                'El detalle por obra y las filas del Excel se paginan sin truncar acumulados.',
                'Las fechas de filas_excel conservan el número de serie de Excel devuelto por el exportador.',
            ],
        ];

        return Response::text(json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
