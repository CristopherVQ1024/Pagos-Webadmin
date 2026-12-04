<?php

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Slim\App;
use Slim\Psr7\Response as SlimResponse;

return function (App $app) {
    $app->add(function (Request $request, RequestHandler $handler) {
        $permitidos = array_filter(array_map('trim', explode(',', $_ENV['CORS_ORIGINS'] ?? '')));
        $origen = $request->getHeaderLine('Origin');

        $response = $request->getMethod() === 'OPTIONS' ? new SlimResponse(204) : $handler->handle($request);

        if (in_array($origen, $permitidos, true)) {
            $response = $response->withHeader('Access-Control-Allow-Origin', $origen);
        }

        return $response
            ->withHeader('Vary', 'Origin')
            ->withHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS')
            ->withHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Requested-With')
            ->withHeader('Access-Control-Max-Age', '86400');
    });
};
