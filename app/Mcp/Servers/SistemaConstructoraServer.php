<?php

namespace App\Mcp\Servers;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use App\Mcp\Tools\ConsultarContratosTool;
use App\Mcp\Tools\ConsultarIngresosTool; 
use App\Mcp\Tools\ConsultarComprasTool; 
use App\Mcp\Tools\ConsultarRequisicionesTool; 
use App\Mcp\Tools\ConsultarDestajosTool;
use App\Mcp\Tools\ConsultarProductosTool;
use App\Mcp\Tools\ConsultarProveedoresTool;
use App\Mcp\Tools\ResumenIntegralObraTool;
use App\Mcp\Tools\AnalisisFinancieroObraTool;
use App\Mcp\Tools\DetectarAnomaliasTool;

#[Name('Sistema Constructora')]
#[Instructions('Servidor para consultar información de obras, contratos, ingresos, compras y requisiciones de la constructora.')]
class SistemaConstructoraServer extends Server
{
    protected array $tools = [
        ConsultarContratosTool::class,
        ConsultarIngresosTool::class,
        ConsultarComprasTool::class, 
        ConsultarRequisicionesTool::class, 
        ConsultarDestajosTool::class,
        ConsultarProductosTool::class,
        ConsultarProveedoresTool::class,
        ResumenIntegralObraTool::class,
        AnalisisFinancieroObraTool::class,
        DetectarAnomaliasTool::class, 
        
    ];
}