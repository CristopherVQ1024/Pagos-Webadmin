<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Psr7\Response as SlimResponse;

function jsonResponse(array $data, int $status = 200): Response
{
    $response = new SlimResponse($status);
    $response->getBody()->write(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));

    return $response->withHeader('Content-Type', 'application/json');
}

function bodyOf(Request $request): array
{
    $body = $request->getParsedBody();

    return is_array($body) ? $body : [];
}

// texto limpio de un campo, vacio si no llega o no es un valor simple
function textOf(array $data, string $key): string
{
    return is_scalar($data[$key] ?? null) ? trim((string) $data[$key]) : '';
}

// ip del cliente, solo se lee X-Forwarded-For si la conexion llega de un proxy de confianza
function ipDe(Request $request): string
{
    $ip = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? '');
    $confiables = array_filter(array_map('trim', explode(',', $_ENV['TRUSTED_PROXIES'] ?? '')));

    if ($ip !== '' && in_array($ip, $confiables, true)) {
        $reenviada = trim(explode(',', $request->getHeaderLine('X-Forwarded-For'))[0]);

        if (filter_var($reenviada, FILTER_VALIDATE_IP)) {
            return $reenviada;
        }
    }

    return $ip;
}

function redirigir(string $url): Response
{
    return (new SlimResponse(303))->withHeader('Location', $url);
}
