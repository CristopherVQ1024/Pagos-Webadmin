<?php

namespace App\Services\Pasarelas;

interface Pasarela
{
    public function id(): string;

    public function nombre(): string;

    // token cuando el front envia un token por JSON, retorno cuando la pasarela vuelve navegando
    public function flujo(): string;

    public function capacidades(): array;

    public function campos(): array;

    public function guia(): array;

    public function monedas(array $publico): array;

    public function revisarFormato(array $publico, array $secreto, string $ambiente): void;

    public function validarCredenciales(Llaves $llaves): void;

    public function prepararCheckout(Llaves $llaves, Cobro $cobro): array;

    public function confirmarCobro(Llaves $llaves, Cobro $cobro, array $datos): Resultado;

    public function consultar(Llaves $llaves, string $referencia): Resultado;

    public function devolver(Llaves $llaves, Cobro $cobro, string $referencia, string $motivo): Resultado;

    public function interpretarWebhook(array $cuerpo): ?EventoWebhook;
}
