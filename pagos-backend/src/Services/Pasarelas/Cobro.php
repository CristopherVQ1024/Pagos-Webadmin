<?php

namespace App\Services\Pasarelas;

final readonly class Cobro
{
    public function __construct(
        public int $idIntento,
        public int $idPago,
        public string $codigoPago,
        public int $monto,
        public string $moneda,
        public string $concepto,
        public string $correo,
        public string $ip,
        public string $comercio,
        public string $ambiente,
        public string $urlRetorno,
        public string $urlVolver,
    ) {
    }
}
