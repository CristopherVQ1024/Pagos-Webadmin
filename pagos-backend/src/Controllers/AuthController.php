<?php

namespace App\Controllers;

use App\Services\AuthService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class AuthController extends Controller
{
    private AuthService $auth;

    public function __construct()
    {
        $this->auth = new AuthService();
    }

    public function registro(Request $request, Response $response): Response
    {
        return $this->ok($this->auth->registrar(bodyOf($request), ipDe($request)), 201);
    }

    public function login(Request $request, Response $response): Response
    {
        return $this->ok($this->auth->ingresar(bodyOf($request), ipDe($request)));
    }

    public function me(Request $request, Response $response): Response
    {
        return $this->ok(['usuario' => $this->auth->me($this->idUsuario($request))]);
    }

    public function renovar(Request $request, Response $response): Response
    {
        return $this->ok($this->auth->renovar($this->idUsuario($request)));
    }

    public function logout(Request $request, Response $response): Response
    {
        $this->auth->salir($request->getAttribute('jwt'));

        return $this->ok();
    }

    public function clave(Request $request, Response $response): Response
    {
        $this->auth->cambiarClave($this->idUsuario($request), bodyOf($request), ipDe($request));

        return $this->ok();
    }
}
