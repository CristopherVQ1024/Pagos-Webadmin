<?php

namespace App\Controllers;

use App\Support\ApiError;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

abstract class Controller
{
    protected function ok(array $data = [], int $status = 200): Response
    {
        return jsonResponse(['status' => true] + $data, $status);
    }

    protected function idEmpresa(Request $request): int
    {
        return (int) $request->getAttribute('token')->id_empresa;
    }

    protected function idUsuario(Request $request): int
    {
        return (int) $request->getAttribute('token')->id_usuario;
    }

    protected function soloRoles(Request $request, string ...$roles): void
    {
        if (!in_array($request->getAttribute('token')->rol ?? '', $roles, true)) {
            throw new ApiError('No tienes permiso', 403);
        }
    }
}
