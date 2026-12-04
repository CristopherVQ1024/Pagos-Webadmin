<?php

namespace App\Controllers;

use App\Services\CredencialService;
use App\Services\Pasarelas\Catalogo;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class PasarelaController extends Controller
{
    private CredencialService $credenciales;

    public function __construct()
    {
        $this->credenciales = new CredencialService();
    }

    public function listar(Request $request, Response $response): Response
    {
        return $this->ok(['modo' => Catalogo::modo(), 'pasarelas' => $this->credenciales->listar($this->idEmpresa($request))]);
    }

    public function conectar(Request $request, Response $response, array $args): Response
    {
        $this->soloRoles($request, 'admin');

        return $this->ok(['conexion' => $this->credenciales->conectar($this->idEmpresa($request), $this->idUsuario($request), $args['pasarela'], $args['ambiente'], bodyOf($request), ipDe($request))]);
    }

    public function validar(Request $request, Response $response, array $args): Response
    {
        $this->soloRoles($request, 'admin');

        return $this->ok(['conexion' => $this->credenciales->revalidar($this->idEmpresa($request), $this->idUsuario($request), $args['pasarela'], $args['ambiente'], ipDe($request))]);
    }

    public function activa(Request $request, Response $response, array $args): Response
    {
        $this->soloRoles($request, 'admin');

        return $this->ok(['conexion' => $this->credenciales->activar($this->idEmpresa($request), $this->idUsuario($request), $args['pasarela'], $args['ambiente'], bodyOf($request), ipDe($request))]);
    }

    public function desconectar(Request $request, Response $response, array $args): Response
    {
        $this->soloRoles($request, 'admin');
        $this->credenciales->desconectar($this->idEmpresa($request), $this->idUsuario($request), $args['pasarela'], $args['ambiente'], ipDe($request));

        return $this->ok();
    }
}
