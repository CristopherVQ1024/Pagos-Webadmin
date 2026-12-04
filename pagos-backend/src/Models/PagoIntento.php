<?php

namespace App\Models;

class PagoIntento extends Modelo
{
    protected $table = 'T_PAGO_INTENTOS';
    protected $casts = ['C_RESUMEN' => 'array'];
}
