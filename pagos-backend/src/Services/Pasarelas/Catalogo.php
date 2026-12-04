<?php

namespace App\Services\Pasarelas;

use App\Support\ApiError;

final class Catalogo
{
    private const CLASES = [
        'culqi' => CulqiPasarela::class,
        'niubiz' => NiubizPasarela::class,
        'paypal' => PaypalPasarela::class,
    ];

    private static ?ClienteHttp $cliente = null;

    public static function modo(): string
    {
        return ($_ENV['PAGOS_MODO'] ?? 'simulado') === 'real' ? 'real' : 'simulado';
    }

    public static function obtener(string $id): Pasarela
    {
        $clase = self::CLASES[$id] ?? throw new ApiError('Pasarela no disponible', 404);
        $real = new $clase(self::$cliente ??= new ClienteHttp());

        return self::modo() === 'simulado' ? new PasarelaSimulada($real) : $real;
    }

    public static function todas(): array
    {
        $todas = [];

        foreach (array_keys(self::CLASES) as $id) {
            $todas[$id] = self::obtener($id);
        }

        return $todas;
    }

    public static function usarCliente(ClienteHttp $cliente): void
    {
        self::$cliente = $cliente;
    }
}
