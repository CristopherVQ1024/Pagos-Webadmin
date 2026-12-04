<?php

namespace App\Services\Pasarelas;

final readonly class Resultado
{
    public const APROBADO = 'aprobado';
    public const RECHAZADO = 'rechazado';
    public const ERROR = 'error';
    public const DESCONOCIDO = 'desconocido';
    public const REQUIERE_ACCION = 'requiere_accion';

    public function __construct(
        public string $estado,
        public ?string $referencia = null,
        public ?string $autorizacion = null,
        public ?string $mensaje = null,
        public ?string $detalle = null,
        public ?int $monto = null,
        public ?string $moneda = null,
        public array $resumen = [],
        public ?array $accion = null,
        public ?int $idIntento = null,
    ) {
    }

    public static function corto(mixed $texto, int $max = 255): ?string
    {
        if (!is_string($texto) || trim($texto) === '') {
            return null;
        }

        return mb_substr(trim($texto), 0, $max);
    }

    // lista blanca del resumen, la tarjeta solo se guarda si llega enmascarada
    public static function resumen(mixed $tarjeta, mixed $marca, mixed $codigo): array
    {
        $resumen = [];

        if (is_string($tarjeta) && preg_match('/^[0-9Xx*\-\s]{8,23}$/', $tarjeta) && substr_count($tarjeta, '*') + substr_count(strtolower($tarjeta), 'x') >= 4) {
            $resumen['tarjeta'] = $tarjeta;
        }

        if (is_string($marca) && preg_match('/^[\p{L}\s]{2,20}$/u', $marca)) {
            $resumen['marca'] = $marca;
        }

        if (is_string($codigo) && preg_match('/^[\w.\-]{1,40}$/', $codigo)) {
            $resumen['codigo'] = $codigo;
        }

        return $resumen;
    }
}
