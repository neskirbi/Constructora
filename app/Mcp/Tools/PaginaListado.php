<?php

namespace App\Mcp\Tools;

use Laravel\Mcp\Response;

trait PaginaListado
{
    private function paginaListado(array $parametros, int $total): array
    {
        $limite = (int) ($parametros['limite'] ?? 10);

        return [
            'limite' => $limite,
            'pagina' => (int) ($parametros['pagina'] ?? 1),
            'total_registros' => $total,
            'total_paginas' => (int) ceil($total / $limite),
        ];
    }

    private function responderListado(mixed $registros): Response
    {
        return Response::text(json_encode($registros,
            JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
