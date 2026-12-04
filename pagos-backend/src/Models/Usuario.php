<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Usuario extends Modelo
{
    protected $table = 'T_USUARIOS';
    protected $hidden = ['C_CLAVE_HASH'];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'ID_EMPRESA', 'ID');
    }
}
