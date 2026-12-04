<?php

namespace App\Mcp\Tools;

use App\Mcp\DocumentosContrato;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Obtiene la primera página como imagen y enlaces temporales para abrir PNG o PDF en el navegador, según disponibilidad. Acceso privado sujeto a permiso MCP vigente. Solo lectura.')]
class ObtenerPrimeraPaginaTool extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return ['id_contrato' => $schema->string()->required(), 'tipo' => $schema->string()->description('Tipo de PDF; por defecto pdf_contrato')];
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        $v = $request->validate(['id_contrato' => 'required|string|max:100','tipo' => 'nullable|string|max:80']);
        $s = app(DocumentosContrato::class);
        $tipo = $v['tipo'] ?? 'pdf_contrato';
        try {
            $c = $s->contrato($v['id_contrato']);
            $doc = $s->pdf($c, $tipo);
            $s->auditar('primera_pagina', $v['id_contrato'], $tipo);
            $pdf = $s->primeraPagina($doc['path']);
            $url = $pdf !== null ? $s->enlacePrimeraPagina($c, $tipo, $doc) : null;
            $imagen = $s->imagenPagina($doc['path'], 1);
            $urlImagen = $imagen !== null ? $s->enlacePrimeraPagina($c, $tipo, $doc, 'png') : null;
            $r = [Response::text(json_encode([
                'id_contrato' => $c->id, 'tipo' => $tipo, 'nombre' => $doc['nombre'],
                'pagina' => 1, 'pdf_disponible' => $url !== null, 'url_pdf_temporal' => $url,
                'imagen_disponible' => $imagen !== null, 'url_imagen_temporal' => $urlImagen,
                'vigencia_maxima_minutos' => 10,
                'aviso' => 'Enlace privado transferible durante un máximo de 10 minutos; no publicarlo. La extracción no preserva la firma digital del PDF completo.',
            ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE))];
            if ($urlImagen !== null) {
                $r[] = Response::text('[Abrir primera página del contrato (imagen)]('.$urlImagen.')');
            }
            if ($url !== null) {
                $r[] = Response::text('[Abrir primera página del contrato (PDF)]('.$url.')');
            }
            if ($imagen !== null) {
                $r[] = Response::image($imagen, 'image/png');
            }
            if ($url === null && $imagen === null) {
                return Response::error('No fue posible extraer la primera página; verifica FPDI, Poppler o Imagick en el servidor.');
            }
            return count($r) > 1 ? Response::make($r) : $r[0];
        } catch (\RuntimeException $e) {
            return Response::error('PDF no disponible o excede el límite de procesamiento.');
        }
    }
}
