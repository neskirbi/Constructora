<?php

namespace App\Http\Controllers;

use App\Mcp\DocumentosContrato;
use Illuminate\Http\Request;

class McpContratoDocumentoController extends Controller
{
    public function primeraPagina(Request $request, string $id, string $tipo, DocumentosContrato $s)
    {
        abort_unless($request->hasValidSignature(), 403);
        try {
            $c = $s->contrato($id);
            $doc = $s->pdf($c, $tipo);
        } catch (\RuntimeException $e) {
            abort(404);
        }
        abort_unless($s->autorizarEnlace((string) $request->query('ticket'), $id, $tipo, $doc), 403);
        $pdf = $s->primeraPagina($doc['path']);
        abort_if($pdf === null, 503);
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="primera-pagina-contrato.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
