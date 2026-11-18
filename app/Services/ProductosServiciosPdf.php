<?php

namespace App\Services;

use App\Models\ProductoServicio;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class ProductosServiciosPdf
{
    private const DIRECTORIO = 'pdf/productosyservicios';

    private function carpeta(): string
    {
        $publica = realpath(public_path());
        $esperada = realpath(base_path('public'));
        $carpeta = public_path(self::DIRECTORIO);

        if ($esperada === false || $publica !== $esperada || is_link(base_path('public'))
            || is_link(public_path('pdf')) || is_link($carpeta)) {
            throw new \RuntimeException('La carpeta de PDF debe estar dentro del directorio public de Laravel.');
        }

        return $carpeta;
    }

    public function ruta(string $nombre): ?string
    {
        if (!preg_match('/\A[A-Za-z0-9_-][A-Za-z0-9_.-]*\.pdf\z/i', $nombre)) {
            return null;
        }

        return $this->carpeta() . DIRECTORY_SEPARATOR . $nombre;
    }

    public function guardar(?UploadedFile $archivo): ?string
    {
        if ($archivo === null) {
            return null;
        }

        $carpeta = $this->carpeta();
        if (!File::isDirectory($carpeta)) {
            File::makeDirectory($carpeta, 0755, true, true);
        }

        $nombre = bin2hex(random_bytes(16)) . '.pdf';
        $archivo->move($carpeta, $nombre);

        return self::DIRECTORIO . '/' . $nombre;
    }

    public function borrar(?string $referencia): void
    {
        if (!$referencia) {
            return;
        }

        $nombre = basename($referencia);
        $ruta = $this->ruta($nombre);
        if ($ruta === null || !is_file($ruta) || is_link($ruta)) {
            return;
        }

        $referencia = self::DIRECTORIO . '/' . $nombre;
        if (ProductoServicio::where('archivo_pdf_1', $referencia)
            ->orWhere('archivo_pdf_2', $referencia)->exists()) {
            return;
        }

        if (!File::delete($ruta)) {
            Log::warning('No se pudo eliminar el PDF de Productos y Servicios.', ['archivo' => $nombre]);
        }
    }
}
