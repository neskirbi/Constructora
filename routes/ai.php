<?php

use App\Mcp\Servers\SistemaConstructoraServer;
use App\Http\Middleware\AutenticarMcp;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server\Middleware\AddWwwAuthenticateHeader;

Mcp::web('/mcp/constructora', SistemaConstructoraServer::class)
    ->withoutMiddleware(AddWwwAuthenticateHeader::class)
    ->middleware(AutenticarMcp::class);
