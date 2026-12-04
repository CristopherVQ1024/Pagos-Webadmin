<?php

use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Database\Capsule\Manager as Capsule;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Slim\App;

return function (App $app) {
    $app->add(function (Request $request, RequestHandler $handler) use ($app) {
        // la ruta se compara sin la carpeta donde se publica la API
        $ruta = '/' . trim(substr($request->getUri()->getPath(), strlen($app->getBasePath())), '/');
        $publicas = ['/ping', '/auth/login', '/auth/registro'];

        if (in_array($ruta, $publicas, true) || preg_match('#^/(publico|webhooks)/#', $ruta)) {
            return $handler->handle($request);
        }

        if (!preg_match('/^Bearer\s+(\S+)$/i', $request->getHeaderLine('Authorization'), $m)) {
            return jsonResponse(['status' => false, 'error' => 'Token requerido', 'codigo' => 'sin_token'], 401);
        }

        // el try no envuelve al controlador
        try {
            $token = JWT::decode($m[1], new Key($_ENV['JWT_SECRET'], 'HS256'));
        } catch (ExpiredException) {
            return jsonResponse(['status' => false, 'error' => 'Tu sesión venció, inicia sesión de nuevo', 'codigo' => 'sesion_vencida'], 401);
        } catch (\Throwable $e) {
            return jsonResponse(['status' => false, 'error' => 'Token inválido', 'codigo' => 'token_invalido'], 401);
        }

        if (Capsule::table('T_TOKEN_BLACKLIST')->where('C_TOKEN_HASH', hash('sha256', $m[1]))->exists()) {
            return jsonResponse(['status' => false, 'error' => 'Sesión cerrada', 'codigo' => 'sesion_cerrada'], 401);
        }

        // la empresa y el rol salen de la base para que un cambio valga al instante
        $usuario = Capsule::table('T_USUARIOS as u')
            ->join('T_EMPRESAS as e', 'e.ID', '=', 'u.ID_EMPRESA')
            ->where('u.ID', (int) ($token->id_usuario ?? 0))
            ->where('u.F_STATUS', 1)
            ->where('e.F_STATUS', 1)
            ->first(['u.ID_EMPRESA', 'u.C_ROL']);

        if (!$usuario) {
            return jsonResponse(['status' => false, 'error' => 'Usuario no disponible', 'codigo' => 'usuario_no_disponible'], 401);
        }

        $token->id_empresa = (int) $usuario->ID_EMPRESA;
        $token->rol = $usuario->C_ROL;

        return $handler->handle($request->withAttribute('token', $token)->withAttribute('jwt', $m[1]));
    });
};
