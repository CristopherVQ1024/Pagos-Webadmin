<?php

namespace App\Controllers;

use App\Services\CheckoutService;
use App\Services\ConfirmacionService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class PublicoController extends Controller
{
    public function ver(Request $request, Response $response, array $args): Response
    {
        return $this->ok((new CheckoutService())->ver($args['codigo'], $request->getQueryParams(), ipDe($request)));
    }

    public function intento(Request $request, Response $response, array $args): Response
    {
        return $this->ok((new CheckoutService())->crearIntento($args['codigo'], bodyOf($request), ipDe($request)), 201);
    }

    public function confirmar(Request $request, Response $response, array $args): Response
    {
        return $this->ok((new ConfirmacionService())->confirmar($args['codigo'], (int) $args['id'], bodyOf($request), ipDe($request)));
    }

    public function retorno(Request $request, Response $response, array $args): Response
    {
        return redirigir((new ConfirmacionService())->retorno($args['codigo'], (int) $args['id'], bodyOf($request) + $request->getQueryParams(), ipDe($request)));
    }
}
