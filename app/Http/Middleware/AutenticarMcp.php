<?php

namespace App\Http\Middleware;

use App\Mcp\AutenticacionMcp;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AutenticarMcp
{
    public function __construct(private AutenticacionMcp $auth)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $auth = $this->auth;
        $token = $request->bearerToken();
        $credencial = $token && preg_match('/^[a-f0-9]{64}$/D', $token) && $auth->disponible()
            ? $auth->vigente($token)->whereNull('desafio')->first()
            : null;

        if (!$credencial || !$auth->permiso($credencial->tipo_usuario, $credencial->usuario_id)->where('activo', true)->exists()) {
            return response()->json(['error' => 'invalid_token'], 401)->header(
                'WWW-Authenticate',
                'Bearer realm="mcp", resource_metadata="'.$auth->emisor().'/.well-known/oauth-protected-resource/mcp/constructora", scope="'.AutenticacionMcp::SCOPE.'"'
            );
        }

        return $next($request);
    }
}
