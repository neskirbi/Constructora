<?php

namespace App\Http\Controllers;

use App\Mcp\AutenticacionMcp;
use App\Models\UsuarioIa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class McpOAuthController extends Controller
{
    public function __construct(private AutenticacionMcp $auth)
    {
    }

    public function recurso()
    {
        return response()->json([
            'resource' => $this->auth->recurso(),
            'authorization_servers' => [$this->auth->emisor()],
            'scopes_supported' => [AutenticacionMcp::SCOPE],
            'bearer_methods_supported' => ['header'],
        ]);
    }

    public function metadata()
    {
        $emisor = $this->auth->emisor();

        return response()->json([
            'issuer' => $emisor,
            'authorization_endpoint' => $emisor.'/mcp/oauth/authorize',
            'token_endpoint' => $emisor.'/mcp/oauth/token',
            'client_id_metadata_document_supported' => true,
            'authorization_response_iss_parameter_supported' => true,
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'code_challenge_methods_supported' => ['S256'],
            'scopes_supported' => [AutenticacionMcp::SCOPE],
        ]);
    }

    public function solicitar(Request $request)
    {
        abort_unless($this->auth->disponible(), 503);
        $datos = $request->validate([
            'client_id' => ['required', 'string'],
            'redirect_uri' => ['required', 'string'],
            'response_type' => ['required', 'in:code'],
            'code_challenge' => ['required', 'regex:/^[A-Za-z0-9_-]{43}$/D'],
            'code_challenge_method' => ['required', 'in:S256'],
            'state' => ['required', 'string', 'max:1024'],
            'resource' => ['required', 'string'],
            'scope' => ['sometimes', 'in:'.AutenticacionMcp::SCOPE],
        ]);

        abort_unless($datos['client_id'] === config('mcp_auth.client_id')
            && $datos['redirect_uri'] === config('mcp_auth.redirect_uri')
            && $datos['resource'] === $this->auth->recurso(), 400);

        $id = bin2hex(random_bytes(16));
        $request->session()->put('mcp_autorizacion', [
            'id' => $id,
            'state' => $datos['state'],
            'desafio' => $datos['code_challenge'],
            'contexto' => $this->auth->contexto(),
            'vence' => now()->addMinutes(10)->timestamp,
        ]);

        return response()->view('mcp.autorizar', ['solicitud' => $id])->header('Cache-Control', 'no-store');
    }

    public function autorizar(Request $request)
    {
        abort_unless($this->auth->disponible(), 503);
        $pendiente = $request->session()->get('mcp_autorizacion');
        abort_unless($pendiente && $pendiente['id'] === $request->input('solicitud')
            && $pendiente['vence'] > now()->timestamp && $pendiente['contexto'] === $this->auth->contexto(), 400);

        if ($request->input('decision') === 'cancelar') {
            $request->session()->forget('mcp_autorizacion');
            return $this->callback($pendiente['state'], ['error' => 'access_denied']);
        }

        $validador = validator($request->all(), [
            'mail' => ['required', 'email', 'max:50'],
            'password' => ['required', 'string', 'max:255'],
            'nueva' => ['nullable', 'string', 'min:12', 'max:72', 'different:password'],
        ]);

        if ($validador->fails()) {
            return $this->errorLogin($pendiente['id'], 'Revisa el correo y la contraseña. Si eliges una contraseña nueva, usa entre 12 y 72 caracteres.');
        }

        $datos = $validador->validated();
        $cuenta = ValidarMail($datos['mail'])['modelo'];
        $codigo = $cuenta ? DB::transaction(function () use ($cuenta, $datos, $pendiente) {
            $usuario = $cuenta->newQuery()->lockForUpdate()->find($cuenta->getKey());
            if (!$usuario) {
                return null;
            }

            $tipo = $usuario->getTable();
            $id = $usuario->getKey();
            if (!$this->auth->permiso($tipo, $id)->where('activo', true)->lockForUpdate()->first()) {
                return null;
            }

            if ($usuario instanceof UsuarioIa && $usuario->passtemp) {
                if (empty($datos['nueva']) || strlen($datos['nueva']) > 72 || !Hash::check($datos['password'], $usuario->passtemp)) {
                    return null;
                }
                $usuario->pass = Hash::make($datos['nueva']);
                $usuario->passtemp = null;
                $usuario->save();
            } elseif ($usuario->passtemp || !password_verify($datos['password'], (string) $usuario->pass)) {
                return null;
            }

            return $this->auth->emitir($tipo, $id, $pendiente['desafio'], 90);
        }) : null;

        if (!$codigo) {
            return $this->errorLogin($pendiente['id'], 'No se pudo autorizar la cuenta. Revisa tus credenciales, el permiso de IA y los requisitos de contraseña temporal.');
        }

        $request->session()->forget('mcp_autorizacion');
        $request->session()->regenerate();

        return $this->callback($pendiente['state'], ['code' => $codigo]);
    }

    public function token(Request $request)
    {
        $validador = validator($request->all(), [
            'grant_type' => ['required', 'in:authorization_code'],
            'client_id' => ['required', 'string'],
            'redirect_uri' => ['required', 'string'],
            'code' => ['required', 'regex:/^[a-f0-9]{64}$/D'],
            'code_verifier' => ['required', 'regex:/^[A-Za-z0-9._~-]{43,128}$/D'],
            'resource' => ['required', 'string'],
        ]);

        if ($validador->fails()) {
            return $this->errorToken('invalid_request');
        }

        $datos = $validador->validated();
        if ($datos['client_id'] !== config('mcp_auth.client_id')) {
            return $this->errorToken('invalid_client');
        }

        if ($datos['redirect_uri'] !== config('mcp_auth.redirect_uri') || $datos['resource'] !== $this->auth->recurso()) {
            return $this->errorToken('invalid_grant');
        }
        abort_unless($this->auth->disponible(), 503);

        $consulta = $this->auth->vigente($datos['code'])->whereNotNull('desafio');
        $codigo = $consulta->first();
        $desafio = rtrim(strtr(base64_encode(hash('sha256', $datos['code_verifier'], true)), '+/', '-_'), '=');
        if (!$codigo || !hash_equals($codigo->desafio, $desafio)) {
            return $this->errorToken('invalid_grant');
        }

        $duracion = 3600;
        $token = DB::transaction(function () use ($codigo, $consulta, $duracion) {
            $permiso = $this->auth->permiso($codigo->tipo_usuario, $codigo->usuario_id)->where('activo', true);
            if (!$permiso->lockForUpdate()->first() || $consulta->delete() !== 1) {
                return null;
            }

            return $this->auth->emitir($codigo->tipo_usuario, $codigo->usuario_id, null, $duracion);
        });

        if (!$token) {
            return $this->errorToken('invalid_grant');
        }

        return response()->json([
            'access_token' => $token, 'token_type' => 'Bearer',
            'expires_in' => $duracion, 'scope' => AutenticacionMcp::SCOPE,
        ])->header('Cache-Control', 'no-store')->header('Pragma', 'no-cache');
    }

    private function callback(string $state, array $resultado)
    {
        return redirect()->away(config('mcp_auth.redirect_uri').'?'.http_build_query(
            $resultado + ['state' => $state, 'iss' => $this->auth->emisor()],
            '', '&', PHP_QUERY_RFC3986
        ))->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    private function errorLogin(string $solicitud, string $mensaje)
    {
        return response()->view('mcp.autorizar', compact('solicitud', 'mensaje'), 422)->header('Cache-Control', 'no-store');
    }

    private function errorToken(string $error)
    {
        return response()->json(['error' => $error], 400)->header('Cache-Control', 'no-store');
    }
}
