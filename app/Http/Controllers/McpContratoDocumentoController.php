<?php

namespace App\Http\Controllers;

use App\Mcp\DocumentosContrato;
use Illuminate\Http\Request;

class McpContratoDocumentoController extends Controller
{
    public function primeraPagina(Request $request, string $id, string $tipo, DocumentosContrato $s)
    {
        // Aceptar las firmas relativas nuevas y los enlaces absolutos anteriores.
        // La firma sigue cubriendo ruta, ticket, formato y caducidad.
        abort_unless($request->hasValidRelativeSignature() || $request->hasValidSignature(), 403);
        try {
            $c = $s->contrato($id);
            $doc = $s->pdf($c, $tipo);
        } catch (\RuntimeException $e) {
            abort(404);
        }
        abort_unless($s->autorizarEnlace((string) $request->query('ticket'), $id, $tipo, $doc), 403);
        $formato = $request->query('formato', 'pdf');
        abort_unless(in_array($formato, ['pdf', 'png'], true), 404);
        return $this->entregar($s, $doc, $formato);
    }

    // Ruta GET sin sesión web: el ticket cifrado sustituye la firma de URL.
    public function vistaTicket(string $ticket, DocumentosContrato $s)
    {
        $v = $s->decodificarTicketVista($ticket);
        if ($v === null || !$s->permisoTicketVista($v)) {
            \Illuminate\Support\Facades\Log::notice('mcp.vista_documento.denegada', [
                'motivo' => $v === null ? 'ticket_invalido_o_vencido' : 'credencial_o_permiso_no_vigente',
            ]);
            abort(403);
        }

        try {
            $doc = $s->pdf($s->contrato($v['id']), $v['tipo']);
        } catch (\RuntimeException $e) {
            abort(404);
        }

        if (!hash_equals($v['ruta'], hash('sha256', $doc['ruta']))) {
            \Illuminate\Support\Facades\Log::notice('mcp.vista_documento.denegada', ['motivo' => 'documento_modificado']);
            abort(403);
        }

        if ($v['formato'] === 'png') {
            // Una página HTML con PNG embebido evita alteraciones del cuerpo binario
            // por el hosting y permite guardar la imagen sin otra petición.
            $imagen = $s->imagenPagina($doc['path'], 1);
            if ($imagen === null || !str_starts_with($imagen, "\x89PNG\r\n\x1a\n")
                || @getimagesizefromstring($imagen) === false) {
                \Illuminate\Support\Facades\Log::warning('mcp.vista_documento.imagen_invalida');
                abort(503, 'No fue posible generar la imagen.');
            }

            $data = 'data:image/png;base64,'.base64_encode($imagen);
            $html = '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8">'
                .'<meta name="viewport" content="width=device-width,initial-scale=1">'
                .'<title>Primera página del contrato</title>'
                .'<style>body{margin:0;background:#e5e7eb;font:16px system-ui,sans-serif;color:#172033}'
                .'header{padding:16px;display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap;background:#fff}'
                .'a{padding:10px 16px;background:#184b80;color:#fff;text-decoration:none;border-radius:6px}'
                .'main{padding:16px;text-align:center}img{display:block;max-width:100%;height:auto;margin:auto;background:#fff;box-shadow:0 2px 8px #0003}</style>'
                .'</head><body><header><strong>Primera página del contrato</strong>'
                .'<a download="primera-pagina-contrato.png" href="'.$data.'">Descargar PNG</a>'
                .'</header><main><img alt="Primera página del contrato" src="'.$data.'"></main></body></html>';

            return response($html, 200, [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
                'Referrer-Policy' => 'no-referrer',
                'Content-Security-Policy' => "default-src 'none'; img-src data:; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'",
            ]);
        }

        return $this->entregar($s, $doc, $v['formato']);
    }

    private function entregar(DocumentosContrato $s, array $doc, string $formato)
    {
        $esImagen = $formato === 'png';
        $contenido = $esImagen ? $s->imagenPagina($doc['path'], 1) : $s->primeraPagina($doc['path']);
        abort_if($contenido === null, 503);
        return response($contenido, 200, [
            'Content-Type' => $esImagen ? 'image/png' : 'application/pdf',
            'Content-Disposition' => 'inline; filename="primera-pagina-contrato.'.($esImagen ? 'png' : 'pdf').'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
