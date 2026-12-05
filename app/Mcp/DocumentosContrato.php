<?php

namespace App\Mcp;

use App\Models\Contrato;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\Process\Process;
use RuntimeException;

class DocumentosContrato
{
    public function contrato(string $id): Contrato
    {
        $contrato = Contrato::find($id);
        if (!$contrato) {
            throw new RuntimeException('Contrato no encontrado. Usa el ID único, no el número de obra.');
        }
        return $contrato;
    }

    public function lista(Contrato $contrato): array
    {
        $lista = [];
        foreach (Contrato::clavesDocumentos() as $tipo) {
            $doc = $contrato->documentos[$tipo] ?? null;
            if (!is_array($doc)) {
                continue;
            }
            $ruta = $doc['ruta'] ?? '';
            $disponible = is_string($ruta) && preg_match('~^documentos-contratos/[a-zA-Z0-9-]+\.(pdf|xls|xlsx)$~D', $ruta)
                && Storage::disk('local')->exists($ruta);
            $lista[] = [
                'tipo' => $tipo,
                'nombre' => $doc['nombre'] ?? $tipo,
                'extension' => $doc['extension'] ?? null,
                'disponible' => (bool) $disponible,
            ];
        }
        return $lista;
    }

    public function pdf(Contrato $contrato, string $tipo): array
    {
        if (!in_array($tipo, Contrato::clavesDocumentos(), true)) {
            throw new RuntimeException('Tipo de anexo no válido.');
        }
        $doc = $contrato->documentos[$tipo] ?? null;
        $ruta = $doc['ruta'] ?? '';
        $disco = Storage::disk('local');
        if (($doc['extension'] ?? null) !== 'pdf' || !is_string($ruta)
            || !preg_match('~^documentos-contratos/[a-zA-Z0-9-]+\.pdf$~D', $ruta)
            || !$disco->exists($ruta)) {
            throw new RuntimeException('No hay un PDF disponible en este anexo.');
        }
        $path = realpath($disco->path($ruta));
        $root = realpath($disco->path('documentos-contratos'));
        if (!$path || !$root || !str_starts_with($path, $root.DIRECTORY_SEPARATOR) || !is_file($path)) {
            throw new RuntimeException('Archivo no disponible.');
        }
        if (filesize($path) > 30 * 1024 * 1024 || file_get_contents($path, false, null, 0, 5) !== '%PDF-') {
            throw new RuntimeException('PDF inválido o superior al límite de procesamiento de 30 MB.');
        }
        return ['path' => $path, 'ruta' => $ruta, 'nombre' => $doc['nombre'] ?? $tipo.'.pdf'];
    }

    private function ejecutar(array $args, int $segundos = 15): ?string
    {
        if (!function_exists('proc_open')) {
            return null;
        }
        try {
            $process = new Process($args);
            $process->setTimeout($segundos);
            $process->run();
            return $process->isSuccessful() ? $process->getOutput() : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function paginas(string $path): ?int
    {
        $info = $this->ejecutar(['pdfinfo', $path]);
        if ($info !== null && preg_match('/^Pages:\s+(\d+)/mi', $info, $m)) {
            return (int) $m[1];
        }
        if (class_exists(\Smalot\PdfParser\Parser::class)) {
            try {
                return count((new \Smalot\PdfParser\Parser())->parseFile($path)->getPages());
            } catch (\Throwable $e) {}
        }
        return null;
    }

    public function textoPagina(string $path, int $pagina): array
    {
        $texto = $this->ejecutar(['pdftotext', '-f', (string) $pagina, '-l', (string) $pagina, '-layout', '-enc', 'UTF-8', $path, '-']);
        $metodo = 'pdftotext';
        if (($texto === null || trim($texto) === '') && class_exists(\Smalot\PdfParser\Parser::class)) {
            try {
                $p = (new \Smalot\PdfParser\Parser())->parseFile($path)->getPages();
                $texto = isset($p[$pagina - 1]) ? $p[$pagina - 1]->getText() : null;
                $metodo = 'pdfparser';
            } catch (\Throwable $e) {}
        }
        if ($texto === null || mb_strlen(trim($texto)) < 10) {
            $imagen = $this->imagenPagina($path, $pagina);
            if ($imagen !== null) {
                $tmp = tempnam(sys_get_temp_dir(), 'mcpocr');
                if ($tmp !== false) {
                    try {
                        file_put_contents($tmp, $imagen);
                        $ocr = $this->ejecutar(['tesseract', $tmp, 'stdout', '-l', 'spa'], 20);
                        if ($ocr !== null && trim($ocr) !== '') {
                            $texto = $ocr;
                            $metodo = 'ocr';
                        }
                    } finally {
                        @unlink($tmp);
                    }
                }
            }
        }
        $texto = trim(mb_scrub($texto ?? '', 'UTF-8'));
        return [
            'pagina' => $pagina,
            'metodo' => $texto !== '' ? $metodo : null,
            'estado' => $texto === '' ? 'sin_texto_o_ocr_no_disponible' : (mb_strlen($texto) < 10 ? 'texto_insuficiente' : 'texto_extraido'),
            'truncado' => mb_strlen($texto) > 18000,
            'texto' => mb_substr($texto, 0, 18000),
        ];
    }

    public function imagenPagina(string $path, int $pagina): ?string
    {
        if ($pagina < 1 || $pagina > 500) {
            return null;
        }
        $data = $this->ejecutar(['pdftoppm', '-f', (string) $pagina, '-l', (string) $pagina,
            '-r', '160', '-scale-to', '2200', '-singlefile', '-png', $path], 20);
        if ($data !== null && str_starts_with($data, "\x89PNG") && strlen($data) <= 4 * 1024 * 1024) {
            return $data;
        }
        if (class_exists(\Imagick::class)) {
            try {
                $im = new \Imagick();
                try {
                    $im->setResolution(150, 150);
                    $im->readImage($path.'['.($pagina - 1).']');
                    $im->thumbnailImage(2200, 2200, true);
                    $im->setImageBackgroundColor('white');
                    $im->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);
                    $im->setImageFormat('png');
                    $data = $im->getImageBlob();
                    return strlen($data) <= 4 * 1024 * 1024 ? $data : null;
                } finally {
                    $im->clear();
                }
            } catch (\Throwable $e) {}
        }
        return null;
    }

    public function primeraPagina(string $path): ?string
    {
        if (class_exists(\setasign\Fpdi\Fpdi::class)) {
            try {
                $pdf = new \setasign\Fpdi\Fpdi();
                $pdf->setSourceFile($path);
                $tpl = $pdf->importPage(1);
                $size = $pdf->getTemplateSize($tpl);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($tpl);
                return $pdf->Output('S');
            } catch (\Throwable $e) {}
        }
        $tmp = tempnam(sys_get_temp_dir(), 'mcppdf');
        if ($tmp === false) {
            return null;
        }
        @unlink($tmp);
        $pattern = $tmp.'-%d.pdf';
        $out = $tmp.'-1.pdf';
        try {
            $ok = $this->ejecutar(['pdfseparate', '-f', '1', '-l', '1', $path, $pattern], 20);
            return $ok !== null && is_file($out) ? (file_get_contents($out) ?: null) : null;
        } finally {
            @unlink($out);
        }
    }

    public function enlacePrimeraPagina(Contrato $contrato, string $tipo, array $doc, string $formato = 'pdf'): ?string
    {
        if (!in_array($formato, ['pdf', 'png'], true)) {
            return null;
        }
        $token = request()->bearerToken();
        if (!$token || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
            return null;
        }
        $auth = app(AutenticacionMcp::class);
        if (!$auth->disponible()) {
            return null;
        }
        $credencial = $auth->vigente($token)->whereNull('desafio')->first();
        if (!$credencial || !$auth->permiso($credencial->tipo_usuario, $credencial->usuario_id)->where('activo', true)->exists()) {
            return null;
        }
        // El ticket autenticado por Crypt protege todos los campos y su vencimiento.
        // Base64 URL-safe evita que proxies o navegadores alteren caracteres del enlace.
        $ticket = Crypt::encryptString(json_encode([
            'version' => 2,
            'credencial' => hash('sha256', $token),
            'ruta' => hash('sha256', $doc['ruta']),
            'id' => (string) $contrato->id,
            'tipo' => $tipo,
            'formato' => $formato,
            'vence' => now()->addMinutes(10)->timestamp,
        ], JSON_THROW_ON_ERROR));
        $ticketUrl = rtrim(strtr($ticket, '+/', '-_'), '=');

        return $auth->emisor().route('mcp.contrato.vista-ticket', ['ticket' => $ticketUrl], false);
    }

    public function decodificarTicketVista(string $ticketUrl): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{1,4096}$/D', $ticketUrl)) {
            return null;
        }

        try {
            $ticket = strtr($ticketUrl, '-_', '+/');
            $ticket .= str_repeat('=', (4 - strlen($ticket) % 4) % 4);
            $v = json_decode(Crypt::decryptString($ticket), true, 512, JSON_THROW_ON_ERROR);

            if (($v['version'] ?? null) !== 2
                || !is_int($v['vence'] ?? null) || $v['vence'] <= now()->timestamp
                || !is_string($v['id'] ?? null) || $v['id'] === '' || strlen($v['id']) > 100
                || !is_string($v['tipo'] ?? null) || !in_array($v['tipo'], Contrato::clavesDocumentos(), true)
                || !in_array($v['formato'] ?? null, ['pdf', 'png'], true)
                || !is_string($v['credencial'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $v['credencial'])
                || !is_string($v['ruta'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $v['ruta'])) {
                return null;
            }

            return $v;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function permisoTicketVista(array $v): bool
    {
        try {
            $auth = app(AutenticacionMcp::class);
            if (!$auth->disponible() || ($v['vence'] ?? 0) <= now()->timestamp) {
                return false;
            }

            $c = DB::table('credenciales_mcp')->where('hash', $v['credencial'] ?? '')
                ->where('contexto', $auth->contexto())->whereNull('desafio')->where('vence_at', '>', now())->first();

            return $c && $auth->permiso($c->tipo_usuario, $c->usuario_id)->where('activo', true)->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function autorizarEnlace(string $ticket, string $id, string $tipo, array $doc): bool
    {
        try {
            $v = json_decode(Crypt::decryptString($ticket), true, 512, JSON_THROW_ON_ERROR);
            $auth = app(AutenticacionMcp::class);
            if (($v['id'] ?? null) !== $id || ($v['tipo'] ?? null) !== $tipo
                || ($v['ruta'] ?? null) !== hash('sha256', $doc['ruta']) || !$auth->disponible()) {
                return false;
            }
            $c = DB::table('credenciales_mcp')->where('hash', $v['credencial'] ?? '')
                ->where('contexto', $auth->contexto())->whereNull('desafio')->where('vence_at', '>', now())->first();
            return $c && $auth->permiso($c->tipo_usuario, $c->usuario_id)->where('activo', true)->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function auditar(string $accion, string $id, ?string $tipo = null): void
    {
        $token = request()->bearerToken();
        $c = $token ? app(AutenticacionMcp::class)->vigente($token)->whereNull('desafio')->first() : null;
        Log::info('mcp.documentos_contrato', [
            'accion' => $accion, 'id_contrato' => $id, 'tipo_documento' => $tipo,
            'tipo_usuario' => $c->tipo_usuario ?? null, 'usuario_id' => $c->usuario_id ?? null,
        ]);
    }

    public function datosErp(Contrato $c): array
    {
        return [
            'id_contrato' => $c->id, 'numero_obra' => $c->consecutivo,
            'contrato_no' => $c->contrato_no, 'cliente' => $c->cliente, 'empresa' => $c->empresa,
            'obra' => $c->obra, 'subtotal' => $c->subtotal, 'iva' => $c->iva, 'total' => $c->total,
            'fecha_contrato' => $c->fecha_contrato?->format('Y-m-d'),
            'fecha_inicio' => $c->fecha_inicio_obra?->format('Y-m-d'),
            'fecha_termino' => $c->fecha_terminacion_obra?->format('Y-m-d'),
        ];
    }

    public function coincidencias(array $erp, array $paginas): array
    {
        $salida = [];
        foreach (['contrato_no','cliente','empresa','obra','subtotal','iva','total','fecha_contrato','fecha_inicio','fecha_termino'] as $campo) {
            $valor = $erp[$campo] ?? null;
            $encontradas = [];
            if ($valor !== null && trim((string) $valor) !== '') {
                foreach ($paginas as $p) {
                    $texto = $p['texto'];
                    if (in_array($campo, ['subtotal','iva','total'], true)) {
                        $formas = array_unique([number_format((float) $valor, 2, '.', ','), number_format((float) $valor, 2, '.', '')]);
                        $coincide = false;
                        foreach ($formas as $forma) {
                            if (preg_match('/(?<![\d.,])'.preg_quote($forma, '/').'(?![\d.,])/u', $texto)) {
                                $coincide = true;
                            }
                        }
                    } elseif (str_starts_with($campo, 'fecha_')) {
                        $fecha = \Carbon\Carbon::parse($valor);
                        $formas = [$fecha->format('Y-m-d'), $fecha->format('d/m/Y'), $fecha->format('d-m-Y'), $fecha->format('j/n/Y')];
                        $coincide = false;
                        foreach ($formas as $forma) {
                            if (preg_match('/(?<!\d)'.preg_quote($forma, '/').'(?!\d)/u', $texto)) {
                                $coincide = true;
                            }
                        }
                    } else {
                        $normal = static fn ($s) => mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $s)));
                        $coincide = str_contains($normal($texto), $normal($valor));
                    }
                    if ($coincide) {
                        $encontradas[] = $p['pagina'];
                    }
                }
            }
            $salida[$campo] = ['erp' => $valor, 'paginas_con_coincidencia_literal' => $encontradas,
                'estado' => $valor === null || $valor === '' ? 'sin_dato_erp' : ($encontradas ? 'coincidencia_literal_no_concluyente' : 'requiere_revision')];
        }
        return $salida;
    }
}
