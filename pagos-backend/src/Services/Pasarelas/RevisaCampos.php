<?php

namespace App\Services\Pasarelas;

use App\Support\ApiError;

trait RevisaCampos
{
    private function revisarCampos(array $publico, array $secreto): void
    {
        $valores = $publico + $secreto;

        foreach ($this->campos() as $campo) {
            $valor = $valores[$campo['clave']] ?? '';

            if (!is_string($valor) || $valor === '') {
                if ($campo['obligatorio']) {
                    throw new ApiError('Falta ' . mb_strtolower($campo['etiqueta']));
                }

                continue;
            }

            if (!preg_match('~' . $campo['patron'] . '~', $valor)) {
                throw new ApiError($campo['etiqueta'] . ' no tiene el formato correcto, por ejemplo ' . $campo['ejemplo']);
            }
        }
    }
}
