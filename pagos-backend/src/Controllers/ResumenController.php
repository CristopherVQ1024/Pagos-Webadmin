<?php

namespace App\Controllers;

use App\Services\ResumenService;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class ResumenController extends Controller
{
    public function ver(Request $request, Response $response): Response
    {
        return $this->ok(['resumen' => (new ResumenService())->ver($this->idEmpresa($request), $request->getQueryParams())]);
    }
}
