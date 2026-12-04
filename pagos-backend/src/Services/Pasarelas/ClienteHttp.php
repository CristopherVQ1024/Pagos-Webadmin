<?php

namespace App\Services\Pasarelas;

use App\Support\Redactar;
use GuzzleHttp\Client;

class ClienteHttp
{
    private ?Client $cliente = null;

    public function enviar(string $metodo, string $url, array $cabeceras = [], ?string $cuerpo = null): RespuestaHttp
    {
        $opciones = ['headers' => $cabeceras];

        if ($cuerpo !== null) {
            $opciones['body'] = $cuerpo;
        }

        try {
            $r = $this->guzzle()->request($metodo, $url, $opciones);
            $respuesta = new RespuestaHttp($r->getStatusCode(), (string) $r->getBody());
        } catch (\Throwable) {
            $respuesta = new RespuestaHttp(0, '', true);
        }

        $this->registrar($url, $respuesta);

        return $respuesta;
    }

    private function guzzle(): Client
    {
        return $this->cliente ??= new Client([
            'http_errors' => false,
            'connect_timeout' => 5,
            'timeout' => (float) ($_ENV['PAGOS_HTTP_TIMEOUT'] ?? 20),
        ]);
    }

    // solo host, ruta sin query, status y el inicio de la respuesta ya redactada
    private function registrar(string $url, RespuestaHttp $r): void
    {
        if (!$r->falloRed && $r->status < 400) {
            return;
        }

        $partes = parse_url($url);
        $detalle = $r->falloRed ? 'sin respuesta' : mb_substr($r->cuerpo, 0, 300);
        error_log(Redactar::texto(sprintf('pasarela %s%s %d %s', $partes['host'] ?? '', $partes['path'] ?? '', $r->status, $detalle)));
    }
}
