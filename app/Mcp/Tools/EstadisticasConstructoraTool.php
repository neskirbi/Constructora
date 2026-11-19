<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Calcula estadísticas sobre todos los registros filtrados en MariaDB. Usa contratos para montos, extremos y rankings; ingresos para estimaciones, cobros y saldos; compras o destajos para compromisos por proveedor, obra o periodo; financiero para comparar obras y detectar márgenes preliminares bajos. Solo el desglose está paginado.')]
class EstadisticasConstructoraTool extends Tool
{
    private const AGRUPACIONES = [
        'contratos' => ['cliente', 'empresa', 'anio', 'mes'],
        'ingresos' => ['contrato', 'anio', 'mes'],
        'compras' => ['contrato', 'proveedor', 'anio', 'mes'],
        'destajos' => ['contrato', 'proveedor', 'anio', 'mes'],
        'financiero' => [],
    ];

    private const ORDENES_FINANCIEROS = [
        'margen' => ['margen_preliminar_pct', 'desc'],
        'resultado' => ['resultado_preliminar_sin_iva', 'desc'],
        'riesgo' => ['margen_preliminar_pct', 'asc'],
        'compras' => ['compras_ordenadas_con_iva', 'desc'],
        'destajos' => ['destajos_comprometidos_con_iva', 'desc'],
        'pendiente' => ['pendiente_registrado', 'desc'],
    ];

    public function schema(JsonSchema $schema): array
    {
        return [
            'consulta' => $schema->string()->description('contratos, ingresos, compras, destajos o financiero')->required(),
            'agrupar_por' => $schema->string()->description('Contratos: cliente, empresa, anio, mes. Ingresos: contrato, anio, mes. Compras/destajos: contrato, proveedor, anio, mes.'),
            'orden' => $schema->string()->description('Financiero: margen (predeterminado), resultado, riesgo, compras, destajos o pendiente. Otras consultas: mayor (predeterminado) o menor importe.'),
            'margen_maximo_pct' => $schema->number()->description('Umbral inclusivo para orden riesgo (predeterminado 10%).'),
            'fecha_inicio' => $schema->string()->description('Inicio inclusivo Y-m-d. Firma en contratos/financiero; created_at en compras/destajos; fecha_ingresos en ingresos.'),
            'fecha_fin' => $schema->string()->description('Fin inclusivo Y-m-d. En financiero los movimientos son históricos para los contratos seleccionados.'),
            'fecha_ingresos' => $schema->string()->description('Solo ingresos: periodo_al (predeterminado), fecha_factura o fecha_cobro. Todos los totales usan la misma selección de filas.'),
            'id_contrato' => $schema->string()->description('Identificador exacto del contrato.'),
            'id_proveedor' => $schema->string()->description('Identificador exacto del proveedor de servicios. Solo compras y destajos.'),
            'cliente' => $schema->string()->description('Nombre exacto del cliente según contratos.cliente.'),
            'empresa' => $schema->string()->description('Nombre exacto de la empresa según contratos.empresa.'),
            'limite' => $schema->integer()->description('Filas del desglose por página (1 a 100, predeterminado 10).'),
            'pagina' => $schema->integer()->description('Página del desglose (predeterminado 1).'),
            'incluir_detalle' => $schema->boolean()->description('Enviar false para obtener solo acumulados y, en contratos, sus extremos.'),
        ];
    }

    public function handle(Request $request): Response
    {
        $p = $request->validate([
            'consulta' => ['required', 'string', Rule::in(array_keys(self::AGRUPACIONES))],
            'agrupar_por' => ['nullable', 'string', Rule::in(['cliente', 'empresa', 'anio', 'mes', 'contrato', 'proveedor'])],
            'orden' => ['nullable', 'string', Rule::in(['mayor', 'menor', ...array_keys(self::ORDENES_FINANCIEROS)])],
            'margen_maximo_pct' => 'nullable|numeric|min:-1000000|max:100',
            'fecha_inicio' => 'nullable|date_format:Y-m-d',
            'fecha_fin' => 'nullable|date_format:Y-m-d',
            'fecha_ingresos' => ['nullable', 'string', Rule::in(['periodo_al', 'fecha_factura', 'fecha_cobro'])],
            'id_contrato' => 'nullable|string|max:32',
            'id_proveedor' => 'nullable|string|max:32',
            'cliente' => 'nullable|string|max:255',
            'empresa' => 'nullable|string|max:255',
            'limite' => 'nullable|integer|min:1|max:100',
            'pagina' => 'nullable|integer|min:1|max:2147483647',
            'incluir_detalle' => 'nullable|boolean',
        ]);

        $consulta = $p['consulta'];
        $agrupacion = $p['agrupar_por'] ?? null;
        $orden = $p['orden'] ?? ($consulta === 'financiero' ? 'margen' : 'mayor');
        $ordenes = $consulta === 'financiero' ? array_keys(self::ORDENES_FINANCIEROS) : ['mayor', 'menor'];

        if (($agrupacion !== null && !in_array($agrupacion, self::AGRUPACIONES[$consulta], true))
            || !in_array($orden, $ordenes, true)
            || (isset($p['id_proveedor']) && !in_array($consulta, ['compras', 'destajos'], true))
            || (isset($p['fecha_ingresos']) && $consulta !== 'ingresos')
            || (isset($p['margen_maximo_pct']) && $orden !== 'riesgo')
            || (isset($p['fecha_inicio'], $p['fecha_fin']) && $p['fecha_inicio'] > $p['fecha_fin'])) {
            return Response::error('Combinación de parámetros inválida. Revisa las opciones de consulta, agrupación, orden y fechas.');
        }

        $fecha = match ($consulta) {
            'contratos', 'financiero' => 'c.fecha_contrato',
            'ingresos' => 'm.' . ($p['fecha_ingresos'] ?? 'periodo_al'),
            default => 'm.created_at',
        };
        $base = match ($consulta) {
            'contratos', 'financiero' => DB::table('contratos as c'),
            default => DB::table($consulta . ' as m'),
        };

        if (!in_array($consulta, ['contratos', 'financiero'], true) && (isset($p['cliente']) || isset($p['empresa']))) {
            $base->join('contratos as c', 'c.id', '=', 'm.id_contrato');
        }

        if (isset($p['id_contrato'])) {
            $base->where(str_starts_with($fecha, 'c.') ? 'c.id' : 'm.id_contrato', $p['id_contrato']);
        }
        foreach (['cliente', 'empresa'] as $campo) {
            if (isset($p[$campo])) {
                $base->where('c.' . $campo, $p[$campo]);
            }
        }
        if (isset($p['id_proveedor'])) {
            $base->where('m.id_proveedor', $p['id_proveedor']);
        }
        if (isset($p['fecha_inicio'])) {
            $base->where($fecha, '>=', $p['fecha_inicio']);
        }
        if (isset($p['fecha_fin'])) {
            $base->where($fecha, '<=', $p['fecha_fin'] . ($fecha === 'm.created_at' ? ' 23:59:59' : ''));
        }
        if ($fecha === 'm.fecha_cobro') {
            $base->whereNotNull($fecha)->where($fecha, '>=', '1000-01-01');
        }

        $notas = match ($consulta) {
            'contratos' => ['Monto contratado = contratos.total, importe base del reporte ejecutivo. Los registros con monto NULL se cuentan en el acumulado y se excluyen de los extremos y del ranking individual. Los convenios figuran por separado en el reporte ejecutivo.'],
            'ingresos' => ['Pendiente registrado = suma de ingresos.por_cobrar. El líquido a cobrar y el cobrado se suman por separado. Las estimaciones no certifican facturación fiscal.'],
            'compras', 'destajos' => ['Los importes son compromisos registrados. Los pagos de costos no están disponibles.'],
            'financiero' => [
                'Las fechas seleccionan contratos por fecha de firma. Sus movimientos son acumulados históricos. Los movimientos sin contrato asociado se incluyen en las consultas de origen, según sus filtros.',
                'Resultado preliminar = estimación sin IVA menos compras ordenadas y destajos comprometidos sin IVA. Margen = resultado / estimación sin IVA × 100.',
                'El indicador exige estimación positiva y al menos un costo registrado. Puede omitir otros costos y no representa utilidad contable.',
                'Los costos pagados y la utilidad real se devuelven como null por falta de datos. Los acumulados incluyen todas las obras filtradas incluso al ordenar por riesgo.',
            ],
        };

        if ($consulta === 'financiero') {
            [$totales, $detalle] = $this->financiero($base, $orden, $p['margen_maximo_pct'] ?? 10);
            $extremos = [];
        } else {
            [$totales, $detalle, $extremos] = $this->estadisticas($base, $consulta, $agrupacion, $fecha, $orden);
        }

        $limite = (int) ($p['limite'] ?? 10);
        $pagina = (int) ($p['pagina'] ?? 1);
        $incluirDetalle = (bool) ($p['incluir_detalle'] ?? true);
        $totalRegistros = $incluirDetalle ? $detalle->getCountForPagination() : null;

        return Response::text(json_encode([
            'consulta' => $consulta,
            'filtros' => $p,
            'campo_fecha' => $fecha,
            'agrupacion' => $agrupacion,
            'orden' => $orden,
            'acumulado' => $totales,
            ...$extremos,
            'notas' => $notas,
            'paginacion' => [
                'limite' => $limite,
                'pagina' => $pagina,
                'total_registros' => $totalRegistros,
                'total_paginas' => $totalRegistros === null ? null : (int) ceil($totalRegistros / $limite),
            ],
            'detalle' => $incluirDetalle ? $detalle->forPage($pagina, $limite)->get() : [],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    private function estadisticas(Builder $base, string $consulta, ?string $grupo, string $fecha, string $orden): array
    {
        [$monto, $campoOrden, $agregados] = match ($consulta) {
            'contratos' => ['c.total', 'contratado', 'COALESCE(SUM(c.total), 0) AS contratado'],
            'ingresos' => ['m.total_estimacion_con_iva', 'estimado_con_iva', '
                COALESCE(SUM(m.importe_estimacion), 0) AS estimado_sin_iva,
                COALESCE(SUM(m.total_estimacion_con_iva), 0) AS estimado_con_iva,
                COALESCE(SUM(m.liquido_a_cobrar), 0) AS liquido_a_cobrar,
                COALESCE(SUM(m.liquido_cobrado), 0) AS cobrado,
                COALESCE(SUM(m.por_cobrar), 0) AS pendiente_registrado'],
            default => ['m.total', 'compromiso_con_iva', 'COALESCE(SUM(m.total), 0) AS compromiso_con_iva,
                COALESCE(SUM(m.costo_operado), 0) AS compromiso_sin_iva'],
        };

        $totales = (clone $base)->selectRaw("COUNT(*) AS registros, $agregados,
            AVG($monto) AS promedio, MIN($monto) AS minimo, MAX($monto) AS maximo")->first();
        $detalle = clone $base;
        $extremos = [];
        $direccion = $orden === 'menor' ? 'asc' : 'desc';

        if ($consulta === 'contratos') {
            $contratos = (clone $base)->select('c.id as id_contrato', 'c.contrato_no', 'c.obra', 'c.cliente',
                'c.empresa', 'c.fecha_contrato', 'c.total as contratado')->whereNotNull('c.total');
            $extremos = [
                'contrato_mayor' => (clone $contratos)->orderByDesc('c.total')->orderBy('c.id')->first(),
                'contrato_menor' => (clone $contratos)->orderBy('c.total')->orderBy('c.id')->first(),
            ];
        }

        if ($grupo === null) {
            $detalle = $consulta === 'contratos'
                ? $contratos->orderBy($monto, $direccion)->orderBy('c.id')
                : $detalle->select('m.id', 'm.id_contrato', "$fecha as fecha", "$monto as importe")
                    ->orderBy($monto, $direccion)->orderBy('m.id');

            return [$totales, $detalle, $extremos];
        }

        $expresion = match ($grupo) {
            'anio' => "YEAR($fecha)",
            'mes' => "DATE_FORMAT($fecha, '%Y-%m')",
            'contrato' => 'm.id_contrato',
            'proveedor' => 'm.id_proveedor',
            default => 'c.' . $grupo,
        };
        $agrupados = $detalle->selectRaw("$expresion AS grupo, COUNT(*) AS registros, $agregados")
            ->groupByRaw($expresion);
        $detalle = DB::query()->fromSub($agrupados, 'agrupados')->select('agrupados.*')
            ->orderBy($campoOrden, $direccion)->orderBy('grupo');

        if ($grupo === 'proveedor') {
            $detalle->leftJoin('proveedores_servicios as p', 'p.id', '=', 'agrupados.grupo')
                ->addSelect('p.nombre as proveedor');
        } elseif ($grupo === 'contrato') {
            $detalle->leftJoin('contratos as obra', 'obra.id', '=', 'agrupados.grupo')
                ->addSelect('obra.contrato_no', 'obra.obra');
        }

        return [$totales, $detalle, $extremos];
    }

    private function financiero(Builder $base, string $orden, float $umbral): array
    {
        $ingresos = DB::table('ingresos')->select('id_contrato')->groupBy('id_contrato')
            ->selectRaw('COUNT(*) AS estimaciones, COUNT(importe_estimacion) AS estimaciones_con_importe, SUM(importe_estimacion) AS estimado_sin_iva,
                SUM(total_estimacion_con_iva) AS estimado_con_iva, SUM(liquido_cobrado) AS cobrado,
                SUM(por_cobrar) AS pendiente_registrado');

        $compras = $this->compromisosPorContrato('compras');
        $destajos = $this->compromisosPorContrato('destajos');

        // Cada subconsulta produce a lo sumo una fila por contrato.
        $obras = $base->leftJoinSub($ingresos, 'i', 'i.id_contrato', '=', 'c.id')
            ->leftJoinSub($compras, 'o', 'o.id_contrato', '=', 'c.id')
            ->leftJoinSub($destajos, 'd', 'd.id_contrato', '=', 'c.id')
            ->select('c.id as id_contrato', 'c.contrato_no', 'c.obra', 'c.cliente', 'c.empresa', 'c.fecha_contrato',
                'c.total as contratado')
            ->selectRaw('COALESCE(i.estimaciones, 0) AS estimaciones,
                COALESCE(i.estimado_sin_iva, 0) AS estimado_sin_iva,
                COALESCE(i.estimado_con_iva, 0) AS estimado_con_iva,
                COALESCE(i.cobrado, 0) AS cobrado,
                COALESCE(i.pendiente_registrado, 0) AS pendiente_registrado,
                COALESCE(o.registros, 0) AS compras_registros,
                COALESCE(d.registros, 0) AS destajos_registros,
                COALESCE(o.con_iva, 0) AS compras_ordenadas_con_iva,
                COALESCE(d.con_iva, 0) AS destajos_comprometidos_con_iva,
                COALESCE(o.sin_iva, 0) AS compras_ordenadas_sin_iva,
                COALESCE(d.sin_iva, 0) AS destajos_comprometidos_sin_iva,
                NULL AS costos_pagados, NULL AS utilidad_real,
                CASE WHEN i.estimado_sin_iva > 0
                    AND i.estimaciones = i.estimaciones_con_importe
                    AND (o.sin_iva IS NOT NULL OR d.sin_iva IS NOT NULL)
                    AND COALESCE(o.registros, 0) = COALESCE(o.registros_con_costo, 0)
                    AND COALESCE(d.registros, 0) = COALESCE(d.registros_con_costo, 0)
                THEN i.estimado_sin_iva - COALESCE(o.sin_iva, 0) - COALESCE(d.sin_iva, 0)
                END AS resultado_preliminar_sin_iva');

        $columnas = ['contratado', 'estimaciones', 'estimado_sin_iva', 'estimado_con_iva', 'cobrado',
            'pendiente_registrado', 'compras_registros', 'destajos_registros', 'compras_ordenadas_con_iva',
            'destajos_comprometidos_con_iva', 'compras_ordenadas_sin_iva', 'destajos_comprometidos_sin_iva'];
        $totales = DB::query()->fromSub($obras, 'obra')
            ->selectRaw('COUNT(*) AS contratos, COUNT(resultado_preliminar_sin_iva) AS contratos_con_indicador,
                NULL AS costos_pagados, NULL AS utilidad_real');
        foreach ($columnas as $columna) {
            $totales->selectRaw("COALESCE(SUM($columna), 0) AS $columna");
        }

        $margenes = DB::query()->fromSub($obras, 'obra')->select('obra.*')
            ->selectRaw('100 * resultado_preliminar_sin_iva / NULLIF(estimado_sin_iva, 0) AS margen_preliminar_pct');
        $detalle = DB::query()->fromSub($margenes, 'indicadores');
        if (in_array($orden, ['margen', 'resultado'], true)) {
            $detalle->whereNotNull('margen_preliminar_pct');
        }
        if ($orden === 'riesgo') {
            $detalle->where('margen_preliminar_pct', '<=', $umbral);
        }
        [$columna, $direccion] = self::ORDENES_FINANCIEROS[$orden];

        return [$totales->first(), $detalle->orderBy($columna, $direccion)->orderBy('id_contrato')];
    }

    private function compromisosPorContrato(string $tabla): Builder
    {
        return DB::table($tabla)->select('id_contrato')->groupBy('id_contrato')
            ->selectRaw('COUNT(*) AS registros, COUNT(costo_operado) AS registros_con_costo,
                SUM(total) AS con_iva, SUM(costo_operado) AS sin_iva');
    }
}
