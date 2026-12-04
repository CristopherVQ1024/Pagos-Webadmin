<?php

namespace App\Controllers;

use App\Services\PagoService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class PagoController extends Controller
{
    private PagoService $pagos;

    public function __construct()
    {
        $this->pagos = new PagoService();
    }

    public function listar(Request $request, Response $response): Response
    {
        return $this->ok(['pagos' => $this->pagos->listar($this->idEmpresa($request), $request->getQueryParams())]);
    }

    public function crear(Request $request, Response $response): Response
    {
        return $this->ok(['pago' => $this->pagos->crear($this->idEmpresa($request), $this->idUsuario($request), bodyOf($request), ipDe($request))], 201);
    }

    public function ver(Request $request, Response $response, array $args): Response
    {
        return $this->ok(['pago' => $this->pagos->ver($this->idEmpresa($request), (int) $args['id'])]);
    }

    public function anular(Request $request, Response $response, array $args): Response
    {
        return $this->ok(['pago' => $this->pagos->anular($this->idEmpresa($request), $this->idUsuario($request), (int) $args['id'], ipDe($request))]);
    }

    public function revisado(Request $request, Response $response, array $args): Response
    {
        $this->soloRoles($request, 'admin');

        return $this->ok(['pago' => $this->pagos->marcarRevisado($this->idEmpresa($request), $this->idUsuario($request), (int) $args['id'], ipDe($request))]);
    }
}
