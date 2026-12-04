<?php

namespace App\Models;

class Credencial extends Modelo
{
    protected $table = 'T_CREDENCIALES';
    protected $hidden = ['C_SECRETO'];
    protected $casts = ['C_PUBLICO' => 'array', 'C_PISTAS' => 'array'];
}
