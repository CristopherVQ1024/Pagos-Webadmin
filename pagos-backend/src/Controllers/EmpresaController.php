<?php

namespace App\Controllers;

use App\Services\EmpresaService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class EmpresaController extends Controller
{
    private EmpresaService $empresas;

    public function __construct()
    {
        $this->empresas = new EmpresaService();
    }

    public function ver(Request $request, Response $response): Response
    {
        return $this->ok(['empresa' => $this->empresas->ver($this->idEmpresa($request))]);
    }

    public function actualizar(Request $request, Response $response): Response
    {
        $this->soloRoles($request, 'admin');

        return $this->ok(['empresa' => $this->empresas->actualizar($this->idEmpresa($request), $this->idUsuario($request), bodyOf($request), ipDe($request))]);
    }

    public function ambiente(Request $request, Response $response): Response
    {
        $this->soloRoles($request, 'admin');

        return $this->ok(['empresa' => $this->empresas->cambiarAmbiente($this->idEmpresa($request), $this->idUsuario($request), bodyOf($request), ipDe($request))]);
    }
}
