<?php

namespace App\Controllers;

use App\Services\UsuarioService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class UsuarioController extends Controller
{
    private UsuarioService $usuarios;

    public function __construct()
    {
        $this->usuarios = new UsuarioService();
    }

    public function listar(Request $request, Response $response): Response
    {
        $this->soloRoles($request, 'admin');

        return $this->ok(['usuarios' => $this->usuarios->listar($this->idEmpresa($request), $request->getQueryParams())]);
    }

    public function crear(Request $request, Response $response): Response
    {
        $this->soloRoles($request, 'admin');

        return $this->ok(['usuario' => $this->usuarios->crear($this->idEmpresa($request), $this->idUsuario($request), bodyOf($request), ipDe($request))], 201);
    }

    public function actualizar(Request $request, Response $response, array $args): Response
    {
        $this->soloRoles($request, 'admin');

        return $this->ok(['usuario' => $this->usuarios->actualizar($this->idEmpresa($request), $this->idUsuario($request), (int) $args['id'], bodyOf($request), ipDe($request))]);
    }

    public function desactivar(Request $request, Response $response, array $args): Response
    {
        $this->soloRoles($request, 'admin');
        $this->usuarios->desactivar($this->idEmpresa($request), $this->idUsuario($request), (int) $args['id'], ipDe($request));

        return $this->ok();
    }
}
