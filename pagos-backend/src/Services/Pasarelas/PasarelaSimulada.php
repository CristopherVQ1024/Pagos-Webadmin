<?php

namespace App\Services\Pasarelas;

use App\Support\ApiError;

final class PasarelaSimulada implements Pasarela
{
    public function __construct(private readonly Pasarela $real)
    {
    }

    public function id(): string
    {
        return $this->real->id();
    }

    public function nombre(): string
    {
        return $this->real->nombre();
    }

    public function flujo(): string
    {
        return $this->real->flujo();
    }

    public function capacidades(): array
    {
        return $this->real->capacidades();
    }

    public function campos(): array
    {
        return $this->real->campos();
    }

    public function guia(): array
    {
        return $this->real->guia();
    }

    public function monedas(array $publico): array
    {
        return $this->real->monedas($publico);
    }

    public function revisarFormato(array $publico, array $secreto, string $ambiente): void
    {
        $this->real->revisarFormato($publico, $secreto, $ambiente);
    }

    public function interpretarWebhook(array $cuerpo): ?EventoWebhook
    {
        return $this->real->interpretarWebhook($cuerpo);
    }

    public function validarCredenciales(Llaves $llaves): void
    {
        $texto = implode(' ', array_map('strval', array_values($llaves->secreto)));

        if (str_contains($texto, 'rechazar')) {
            throw new ApiError($this->nombre() . ' rechazó las llaves (simulado)');
        }

        if (str_contains($texto, 'caida')) {
            throw new ApiError('No se pudo conectar con ' . $this->nombre() . ' (simulado)', 502);
        }
    }

    public function prepararCheckout(Llaves $llaves, Cobro $cobro): array
    {
        $this->soloPruebas($cobro);

        return ['simulado' => true, 'pasarela' => $this->id(), 'flujo' => $this->flujo(), 'monto' => $cobro->monto, 'moneda' => $cobro->moneda, 'url_retorno' => $cobro->urlRetorno];
    }

    public function confirmarCobro(Llaves $llaves, Cobro $cobro, array $datos): Resultado
    {
        $this->soloPruebas($cobro);
        $token = is_string($datos['token'] ?? null) ? $datos['token'] : '';

        return match ($token) {
            'sim_aprobar' => $this->aprobado($cobro),
            'sim_3ds' => !empty($datos['autenticacion'])
                ? $this->aprobado($cobro)
                : new Resultado(Resultado::REQUIERE_ACCION, mensaje: 'Tu banco necesita validar el pago (simulado)', accion: ['tipo' => '3ds_simulado']),
            'sim_error' => new Resultado(Resultado::ERROR, mensaje: 'No se pudo procesar el pago (simulado)', detalle: 'Error simulado de la pasarela'),
            'sim_sin_respuesta' => new Resultado(Resultado::DESCONOCIDO, mensaje: 'No pudimos confirmar tu pago (simulado)', detalle: 'Sin respuesta simulada'),
            default => new Resultado(Resultado::RECHAZADO, mensaje: 'Tarjeta rechazada (simulado)', detalle: 'Rechazo simulado', resumen: Resultado::resumen(null, null, 'sim_rechazo')),
        };
    }

    public function consultar(Llaves $llaves, string $referencia): Resultado
    {
        if (!preg_match('/^sim_(\d+)$/', $referencia, $m)) {
            return new Resultado(Resultado::ERROR, $referencia, detalle: 'Referencia simulada no válida');
        }

        return new Resultado(Resultado::APROBADO, $referencia, '000000', idIntento: (int) $m[1]);
    }

    public function devolver(Llaves $llaves, Cobro $cobro, string $referencia, string $motivo): Resultado
    {
        return new Resultado(Resultado::APROBADO, 'sim_dev_' . $cobro->idIntento, monto: $cobro->monto, moneda: $cobro->moneda);
    }

    private function aprobado(Cobro $cobro): Resultado
    {
        return new Resultado(
            Resultado::APROBADO,
            'sim_' . $cobro->idIntento,
            '000000',
            monto: $cobro->monto,
            moneda: $cobro->moneda,
            resumen: Resultado::resumen('400000******0000', 'Simulada', '000'),
        );
    }

    private function soloPruebas(Cobro $cobro): void
    {
        if ($cobro->ambiente === 'produccion') {
            throw new ApiError('El modo simulado solo cobra en pruebas', 409);
        }
    }
}
