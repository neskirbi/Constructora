<?php

namespace Tests\Feature;

use App\Mcp\DocumentosContrato;
use App\Models\Contrato;
use Illuminate\Support\Facades\URL;
use Mockery;
use Tests\TestCase;

class McpDocumentoPrimeraPaginaTest extends TestCase
{
    private function enlace(string $formato, $vence = null): string
    {
        return URL::temporarySignedRoute('mcp.contrato.primera-pagina', $vence ?? now()->addMinutes(10), [
            'id' => 'contrato-prueba', 'tipo' => 'pdf_contrato', 'ticket' => 'ticket-prueba', 'formato' => $formato,
        ]);
    }

    private function servicio(bool $autorizado = true)
    {
        $contrato = new Contrato();
        $archivo = ['path' => '/privado/prueba.pdf', 'ruta' => 'documentos-contratos/prueba.pdf'];
        $s = Mockery::mock(DocumentosContrato::class);
        $s->shouldReceive('contrato')->with('contrato-prueba')->once()->andReturn($contrato);
        $s->shouldReceive('pdf')->with($contrato, 'pdf_contrato')->once()->andReturn($archivo);
        $s->shouldReceive('autorizarEnlace')->with('ticket-prueba', 'contrato-prueba', 'pdf_contrato', $archivo)->once()->andReturn($autorizado);
        $this->app->instance(DocumentosContrato::class, $s);
        return $s;
    }

    public function test_png_se_abre_sin_necesitar_extraer_pdf(): void
    {
        $s = $this->servicio();
        $s->shouldNotReceive('primeraPagina');
        $s->shouldReceive('imagenPagina')->with('/privado/prueba.pdf', 1)->once()->andReturn("\x89PNG\r\n\x1a\n");
        $this->get($this->enlace('png'))->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Disposition', 'inline; filename="primera-pagina-contrato.png"');
    }

    public function test_pdf_se_abre_inline(): void
    {
        $s = $this->servicio();
        $s->shouldReceive('primeraPagina')->with('/privado/prueba.pdf')->once()->andReturn('%PDF-1.4');
        $s->shouldNotReceive('imagenPagina');
        $this->get($this->enlace('pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="primera-pagina-contrato.pdf"');
    }

    public function test_permiso_revocado_no_entrega_archivo(): void
    {
        $s = $this->servicio(false);
        $s->shouldNotReceive('imagenPagina');
        $s->shouldNotReceive('primeraPagina');
        $this->get($this->enlace('png'))->assertForbidden();
    }

    public function test_enlace_expirado_o_alterado_no_entrega_archivo(): void
    {
        $s = Mockery::mock(DocumentosContrato::class);
        $s->shouldNotReceive('contrato');
        $this->app->instance(DocumentosContrato::class, $s);
        $this->get($this->enlace('png', now()->subMinute()))->assertForbidden();
        $this->get(str_replace('formato=png', 'formato=pdf', $this->enlace('png')))->assertForbidden();
    }
}
