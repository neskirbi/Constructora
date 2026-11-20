<?php

namespace App\Mcp;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AutenticacionMcp
{
    public const SCOPE = 'mcp:read';

    public function emisor(): string
    {
        return rtrim(config('app.url'), '/');
    }

    public function recurso(): string
    {
        return $this->emisor().'/mcp/constructora';
    }

    public function disponible(): bool
    {
        return Schema::hasTable('accesos_ia') && Schema::hasTable('credenciales_mcp');
    }

    public function permiso(string $tipo, string $id): Builder
    {
        return DB::table('accesos_ia')->where(['tipo_usuario' => $tipo, 'usuario_id' => $id]);
    }

    public function credenciales(string $tipo, string $id): Builder
    {
        return DB::table('credenciales_mcp')->where(['tipo_usuario' => $tipo, 'usuario_id' => $id]);
    }

    public function contexto(): string
    {
        return hash('sha256', json_encode([$this->recurso(), self::SCOPE, config('mcp_auth.client_id'), config('mcp_auth.redirect_uri')]));
    }

    public function emitir(string $tipo, string $id, ?string $desafio, int $segundos): string
    {
        $secreto = bin2hex(random_bytes(32));
        DB::table('credenciales_mcp')->insert([
            'hash' => hash('sha256', $secreto),
            'tipo_usuario' => $tipo,
            'usuario_id' => $id,
            'desafio' => $desafio,
            'contexto' => $this->contexto(),
            'vence_at' => now()->addSeconds($segundos),
        ]);

        return $secreto;
    }

    public function vigente(string $secreto): Builder
    {
        return DB::table('credenciales_mcp')->where([
            'hash' => hash('sha256', $secreto),
            'contexto' => $this->contexto(),
        ])->where('vence_at', '>', now());
    }

    public function revocar(string $tipo, string $id): void
    {
        if (Schema::hasTable('credenciales_mcp')) {
            $this->credenciales($tipo, $id)->delete();
        }
    }
}
