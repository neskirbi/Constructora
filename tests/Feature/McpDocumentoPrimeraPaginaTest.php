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

    public function test_firma_relativa_funciona_con_otro_esquema_y_host(): void
    {
        $s = $this->servicio();
        $s->shouldReceive('imagenPagina')->with('/privado/prueba.pdf', 1)->once()->andReturn("\x89PNG\r\n\x1a\n");
        $ruta = URL::temporarySignedRoute('mcp.contrato.primera-pagina', now()->addMinutes(10), [
            'id' => 'contrato-prueba', 'tipo' => 'pdf_contrato', 'ticket' => 'ticket-prueba', 'formato' => 'png',
        ], absolute: false);

        $this->get('https://proxy.example.test'.$ruta)->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_firma_relativa_no_permite_alterar_formato_ni_caducidad(): void
    {
        $s = Mockery::mock(DocumentosContrato::class);
        $s->shouldNotReceive('contrato');
        $this->app->instance(DocumentosContrato::class, $s);
        $params = ['id' => 'contrato-prueba', 'tipo' => 'pdf_contrato', 'ticket' => 'ticket-prueba', 'formato' => 'png'];
        $ruta = URL::temporarySignedRoute('mcp.contrato.primera-pagina', now()->addMinutes(10), $params, absolute: false);
        $vencida = URL::temporarySignedRoute('mcp.contrato.primera-pagina', now()->subMinute(), $params, absolute: false);
        $this->get(str_replace('formato=png', 'formato=pdf', $ruta))->assertForbidden();
        $this->get($vencida)->assertForbidden();
    }

    private function ticketVista(array $cambios = []): string
    {
        $datos = array_replace([
            'version' => 2, 'id' => 'contrato-prueba', 'tipo' => 'pdf_contrato',
            'formato' => 'png', 'vence' => now()->addMinutes(10)->timestamp,
            'credencial' => str_repeat('a', 64),
            'ruta' => hash('sha256', 'documentos-contratos/prueba.pdf'),
        ], $cambios);

        return rtrim(strtr(\Illuminate\Support\Facades\Crypt::encryptString(json_encode($datos, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    public function test_vista_ticket_get_sin_sesion_web(): void
    {
        $s = Mockery::mock(DocumentosContrato::class)->makePartial();
        $contrato = new Contrato();
        $s->shouldReceive('permisoTicketVista')->once()->andReturn(true);
        $s->shouldReceive('contrato')->with('contrato-prueba')->once()->andReturn($contrato);
        $s->shouldReceive('pdf')->with($contrato, 'pdf_contrato')->once()->andReturn([
            'path' => '/privado/prueba.pdf', 'ruta' => 'documentos-contratos/prueba.pdf',
        ]);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR1sAAAAASUVORK5CYII=');
        $s->shouldReceive('imagenPagina')->with('/privado/prueba.pdf', 1)->once()->andReturn($png);
        $this->app->instance(DocumentosContrato::class, $s);
        $this->get('/mcp/vista-documento/'.$this->ticketVista())->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
            ->assertSee('data:image/png;base64,'.base64_encode($png), false)
            ->assertSee('Descargar PNG');
    }

    public function test_vista_ticket_expirado_manipulado_o_sin_permiso(): void
    {
        $s = Mockery::mock(DocumentosContrato::class)->makePartial();
        $s->shouldReceive('permisoTicketVista')->once()->andReturn(false);
        $s->shouldNotReceive('contrato');
        $this->app->instance(DocumentosContrato::class, $s);
        $this->get('/mcp/vista-documento/'.$this->ticketVista(['vence' => now()->subMinute()->timestamp]))->assertForbidden();
        $this->get('/mcp/vista-documento/invalido')->assertForbidden();
        $this->get('/mcp/vista-documento/'.$this->ticketVista())->assertForbidden();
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
