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
