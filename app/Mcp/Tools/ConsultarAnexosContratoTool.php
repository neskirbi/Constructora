<?php

namespace App\Mcp\Tools;

use App\Mcp\DocumentosContrato;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Lista anexos privados del contrato por ID único, incluidos PDF de contrato, fianzas y catálogos. Solo lectura.')]
class ConsultarAnexosContratoTool extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return ['id_contrato' => $schema->string()->description('ID único del contrato')->required()];
    }

    public function handle(Request $request): Response
    {
        $v = $request->validate(['id_contrato' => 'required|string|max:100']);
        $servicio = app(DocumentosContrato::class);
        try {
            $c = $servicio->contrato($v['id_contrato']);
            $servicio->auditar('listar', $v['id_contrato']);
            return Response::text(json_encode(['contrato' => $servicio->datosErp($c), 'anexos' => $servicio->lista($c)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        } catch (\RuntimeException $e) {
            return Response::error('No se pudieron consultar los anexos del contrato.');
        }
    }
}
