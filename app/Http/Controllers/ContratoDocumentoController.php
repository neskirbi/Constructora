<?php

namespace App\Http\Controllers;

use App\Models\Contrato;
use Illuminate\Support\Facades\Storage;

class ContratoDocumentoController extends Controller
{
    public function show(string $id, string $tipo)
    {
        abort_unless(in_array($tipo, Contrato::clavesDocumentos(), true), 404);

        $documento = Contrato::findOrFail($id)->documentos[$tipo] ?? null;
        $disco = Storage::disk('local');
        abort_unless($documento && $disco->exists($documento['ruta']), 404);

        $esPdf = $documento['extension'] === 'pdf';
        $mime = $esPdf ? 'application/pdf' : 'application/octet-stream';

        return response()->file($disco->path($documento['ruta']), [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ])->setContentDisposition($esPdf ? 'inline' : 'attachment', $documento['nombre'], $tipo . '.' . $documento['extension']);
    }
}
