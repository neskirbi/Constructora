<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class UsuarioIa extends Authenticatable
{
    protected $table = 'usuarios_ia';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $authPasswordName = 'pass';
    protected $fillable = ['id', 'nombres', 'apellidos', 'puesto', 'mail', 'passtemp'];
    protected $hidden = ['pass', 'passtemp'];

    public function temporalVisible(): ?string
    {
        return $this->passtemp && password_get_info($this->passtemp)['algo'] === null
            ? $this->passtemp : null;
    }

    public function verificaTemporal(string $password): bool
    {
        $temporal = $this->temporalVisible();

        return $temporal !== null
            ? hash_equals($temporal, $password)
            : password_verify($password, (string) $this->passtemp);
    }
}
