<?php

use App\Mcp\Servers\SistemaConstructoraServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp/constructora', SistemaConstructoraServer::class);