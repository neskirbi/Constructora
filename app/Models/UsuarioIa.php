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
}
