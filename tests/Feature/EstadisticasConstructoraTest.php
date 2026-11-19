<?php

namespace Tests\Feature;

use App\Mcp\Tools\ConsultarIngresosTool;
use App\Mcp\Tools\ConsultarProveedoresTool;
use App\Mcp\Tools\EstadisticasConstructoraTool;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tool;
use Tests\TestCase;

class EstadisticasConstructoraTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('MCP_TEST_MARIADB') !== '1') {
            $this->markTestSkipped('Activar MCP_TEST_MARIADB=1 para consultar la base MariaDB configurada.');
        }

        DB::statement('SET TRANSACTION READ ONLY');
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (isset($this->app) && getenv('MCP_TEST_MARIADB') === '1' && DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_contratos_ranking_extremos_y_acumulado_mayor_a_50(): void
    {
        $directo = DB::selectOne('SELECT COUNT(*) AS registros, SUM(total) AS contratado,
            MIN(total) AS minimo, MAX(total) AS maximo, AVG(total) AS promedio FROM contratos');
        $this->assertGreaterThan(50, $directo->registros);
        $mayores = DB::select('SELECT id FROM contratos WHERE total IS NOT NULL ORDER BY total DESC, id LIMIT 10');
        $menor = DB::selectOne('SELECT id FROM contratos WHERE total IS NOT NULL ORDER BY total, id LIMIT 1');

        $resultado = $this->estadisticas(['consulta' => 'contratos']);
        $this->assertEquals((array) $directo, $resultado['acumulado']);
        $this->assertSame(array_column($mayores, 'id'), array_column($resultado['detalle'], 'id_contrato'));
        $this->assertSame($mayores[0]->id, $resultado['contrato_mayor']['id_contrato']);
        $this->assertSame($menor->id, $resultado['contrato_menor']['id_contrato']);

        $pagina = $this->estadisticas(['consulta' => 'contratos', 'pagina' => 2, 'limite' => 50, 'orden' => 'menor']);
        $esperada = DB::select('SELECT id FROM contratos WHERE total IS NOT NULL ORDER BY total, id LIMIT 50 OFFSET 50');
        $this->assertSame(array_column($esperada, 'id'), array_column($pagina['detalle'], 'id_contrato'));
        $this->assertSame($resultado['acumulado'], $pagina['acumulado']);
    }

    public function test_agrupaciones_y_filtro_de_fecha_con_totales_completos(): void
    {
        $fechas = ['fecha_inicio' => '2000-01-01', 'fecha_fin' => '2026-12-31'];
        $total = DB::selectOne('SELECT COUNT(*) AS registros, SUM(total) AS contratado
            FROM contratos WHERE fecha_contrato BETWEEN ? AND ?', array_values($fechas));
        $this->assertGreaterThan(50, $total->registros);

        foreach (['cliente' => 'cliente', 'empresa' => 'empresa', 'anio' => 'YEAR(fecha_contrato)',
            'mes' => "DATE_FORMAT(fecha_contrato, '%Y-%m')"] as $grupo => $campo) {
            $sql = "SELECT $campo AS grupo, COUNT(*) AS registros, COALESCE(SUM(total), 0) AS contratado
                FROM contratos WHERE fecha_contrato BETWEEN ? AND ? GROUP BY $campo
                ORDER BY contratado DESC, grupo";
            $esperado = DB::select($sql, array_values($fechas));
            $resultado = $this->estadisticas([
                'consulta' => 'contratos', 'agrupar_por' => $grupo, 'limite' => 2, ...$fechas,
            ]);
            $this->assertEquals($total->registros, $resultado['acumulado']['registros']);
            $this->assertEquals($total->contratado, $resultado['acumulado']['contratado']);
            $this->assertSame(count($esperado), $resultado['paginacion']['total_registros']);
            $this->assertEquals(array_map(fn ($r) => (array) $r, array_slice($esperado, 0, 2)), $resultado['detalle']);
        }
    }

    public function test_ingresos_y_compromisos_contra_sql_directo(): void
    {
        $total = DB::selectOne('SELECT COUNT(*) AS registros, SUM(importe_estimacion) AS estimado_sin_iva,
            SUM(total_estimacion_con_iva) AS estimado_con_iva, SUM(liquido_a_cobrar) AS liquido_a_cobrar,
            SUM(liquido_cobrado) AS cobrado, SUM(por_cobrar) AS pendiente_registrado FROM ingresos');
        $this->assertGreaterThan(50, $total->registros);
        $resultado = $this->estadisticas(['consulta' => 'ingresos', 'incluir_detalle' => false]);
        $this->assertEquals((array) $total, array_intersect_key($resultado['acumulado'], (array) $total));

        $cobros = $this->estadisticas(['consulta' => 'ingresos', 'fecha_ingresos' => 'fecha_cobro']);
        $this->assertEquals(DB::selectOne("SELECT COALESCE(SUM(liquido_cobrado), 0) AS monto
            FROM ingresos WHERE fecha_cobro >= '1000-01-01'")->monto, $cobros['acumulado']['cobrado']);

        foreach (['compras', 'destajos'] as $tabla) {
            foreach (['proveedor' => 'id_proveedor', 'contrato' => 'id_contrato',
                'mes' => "DATE_FORMAT(created_at, '%Y-%m')"] as $grupo => $campo) {
                $esperado = DB::select("SELECT $campo AS grupo, COUNT(*) AS registros,
                    COALESCE(SUM(total), 0) AS compromiso_con_iva FROM $tabla
                    GROUP BY $campo ORDER BY compromiso_con_iva DESC, grupo");
                $resultado = $this->estadisticas(['consulta' => $tabla, 'agrupar_por' => $grupo, 'limite' => 100]);
                $this->assertEquals(
                    array_map(fn ($r) => (array) $r, $esperado),
                    array_map(fn ($r) => array_intersect_key($r, (array) $esperado[0]), $resultado['detalle']),
                );
                $this->assertEquals(DB::selectOne("SELECT COALESCE(SUM(total),0) AS monto FROM $tabla")->monto,
                    $resultado['acumulado']['compromiso_con_iva']);
            }
        }
    }

    public function test_comparativo_y_riesgo_sin_multiplicar_movimientos(): void
    {
        $resultado = $this->estadisticas(['consulta' => 'financiero', 'orden' => 'compras']);
        $this->assertEquals(DB::selectOne('SELECT COUNT(*) AS total FROM contratos')->total, $resultado['acumulado']['contratos']);
        foreach (['ingresos' => ['importe_estimacion', 'estimado_sin_iva'],
            'compras' => ['total', 'compras_ordenadas_con_iva'],
            'destajos' => ['total', 'destajos_comprometidos_con_iva']] as $tabla => [$campo, $clave]) {
            $esperado = DB::selectOne("SELECT COALESCE(SUM(m.$campo), 0) AS monto FROM $tabla m
                WHERE EXISTS (SELECT 1 FROM contratos c WHERE c.id = m.id_contrato)");
            $this->assertEquals($esperado->monto, $resultado['acumulado'][$clave]);
        }

        $ranking = $this->estadisticas(['consulta' => 'financiero', 'orden' => 'margen']);
        $margenes = array_column($ranking['detalle'], 'margen_preliminar_pct');
        $this->assertNotEmpty($margenes);
        $ordenados = $margenes;
        rsort($ordenados, SORT_NUMERIC);
        $this->assertSame($ordenados, $margenes);
        foreach ($ranking['detalle'] as $obra) {
            $id = $obra['id_contrato'];
            $estimado = DB::selectOne('SELECT SUM(importe_estimacion) AS monto FROM ingresos WHERE id_contrato = ?', [$id])->monto;
            $compras = DB::selectOne('SELECT SUM(costo_operado) AS monto FROM compras WHERE id_contrato = ?', [$id])->monto;
            $destajos = DB::selectOne('SELECT SUM(costo_operado) AS monto FROM destajos WHERE id_contrato = ?', [$id])->monto;
            $resultadoEsperado = $estimado - ($compras ?? 0) - ($destajos ?? 0);
            $this->assertEqualsWithDelta($resultadoEsperado, (float) $obra['resultado_preliminar_sin_iva'], 0.0001);
            $this->assertEqualsWithDelta(100 * $resultadoEsperado / $estimado, (float) $obra['margen_preliminar_pct'], 0.0001);
            $this->assertNull($obra['costos_pagados']);
            $this->assertNull($obra['utilidad_real']);
        }

        $riesgo = $this->estadisticas(['consulta' => 'financiero', 'orden' => 'riesgo', 'margen_maximo_pct' => 100]);
        $this->assertSame($ranking['acumulado'], $riesgo['acumulado']);
        $this->assertEquals($riesgo['acumulado']['contratos_con_indicador'], $riesgo['paginacion']['total_registros']);
        $this->assertSame(array_reverse($margenes), array_column($riesgo['detalle'], 'margen_preliminar_pct'));
    }

    public function test_listados_paginados_y_registro_mcp(): void
    {
        $this->postJson('/mcp/constructora', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertOk()->assertJsonCount(12, 'result.tools')
            ->assertJsonFragment(['name' => 'estadisticas-constructora-tool']);

        $respuesta = $this->postJson('/mcp/constructora', [
            'jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call',
            'params' => ['name' => 'estadisticas-constructora-tool',
                'arguments' => ['consulta' => 'contratos', 'limite' => 1]],
        ])->assertOk()->assertJsonPath('result.content.0.type', 'text');
        $estadisticas = json_decode($respuesta->json('result.content.0.text'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertGreaterThan(50, $estadisticas['acumulado']['registros']);
        $this->assertCount(1, $estadisticas['detalle']);

        $ingresos = new ConsultarIngresosTool();
        $legacy = $this->leer($ingresos, ['limite' => 10]);
        $primera = $this->leer($ingresos, ['limite' => 10, 'pagina' => 1]);
        $segunda = $this->leer($ingresos, ['limite' => 10, 'pagina' => 2]);
        $this->assertSame($legacy, $primera['ingresos']);
        $this->assertNotSame($primera['ingresos'], $segunda['ingresos']);
        $this->assertEquals(DB::selectOne('SELECT COUNT(*) AS total FROM ingresos')->total, $segunda['total_registros']);

        $proveedores = new ConsultarProveedoresTool();
        $paginados = $this->leer($proveedores, ['limite' => 50, 'pagina' => 1]);
        $this->assertCount(50, $paginados['proveedores']);
        $this->assertEquals(DB::selectOne('SELECT (SELECT COUNT(*) FROM proveedores) +
            (SELECT COUNT(*) FROM proveedores_servicios) AS total')->total, $paginados['total_registros']);
    }

    public function test_rechaza_combinaciones_invalidas(): void
    {
        $tool = new EstadisticasConstructoraTool();
        foreach ([['consulta' => 'contratos', 'agrupar_por' => 'proveedor'],
            ['consulta' => 'financiero', 'orden' => 'menor'],
            ['consulta' => 'ingresos', 'fecha_inicio' => '2026-02-01', 'fecha_fin' => '2026-01-01']] as $p) {
            $this->assertTrue($tool->handle(new Request($p))->isError());
        }
    }

    private function estadisticas(array $p): array
    {
        return $this->leer(new EstadisticasConstructoraTool(), $p);
    }

    private function leer(Tool $tool, array $p): array
    {
        return json_decode((string) $tool->handle(new Request($p))->content(), true, flags: JSON_THROW_ON_ERROR);
    }
}
