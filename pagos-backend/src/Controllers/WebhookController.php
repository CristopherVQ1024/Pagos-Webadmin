<?php

namespace App\Controllers;

use App\Services\WebhookService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class WebhookController extends Controller
{
    public function recibir(Request $request, Response $response, array $args): Response
    {
        [$codigo, $datos] = (new WebhookService())->recibir($args['pasarela'], $args['clave'], (string) $request->getBody(), ipDe($request));

        return jsonResponse(['status' => $codigo < 400] + $datos, $codigo);
    }
}
