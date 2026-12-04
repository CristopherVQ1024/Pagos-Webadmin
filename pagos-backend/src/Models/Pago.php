<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Pago extends Modelo
{
    protected $table = 'T_PAGOS';
    protected $casts = ['C_PASARELAS' => 'array'];

    public function intentos(): HasMany
    {
        return $this->hasMany(PagoIntento::class, 'ID_PAGO', 'ID');
    }

    public function devoluciones(): HasMany
    {
        return $this->hasMany(Devolucion::class, 'ID_PAGO', 'ID');
    }
}
