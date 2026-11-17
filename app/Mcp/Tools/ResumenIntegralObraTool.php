<?php

namespace App\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Illuminate\Support\Facades\DB;

#[Description('Resumen integral de una obra por ID único: contrato, compras, destajos, estimaciones, cobros y requisiciones. Solo lectura. Los importes se identifican por tipo y no son utilidad real.')]
class ResumenIntegralObraTool extends BaseAnalisisObraTool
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
        return $this->respuesta($d);
    }
}
