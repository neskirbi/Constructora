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
