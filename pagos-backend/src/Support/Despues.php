<?php

namespace App\Support;

class Despues
{
    private static array $tareas = [];
    private static bool $registrado = false;

    // la tarea corre tras enviar la respuesta
    public static function encolar(callable $tarea): void
    {
        self::$tareas[] = $tarea;

        if (self::$registrado) {
            return;
        }

        self::$registrado = true;
        register_shutdown_function(function () {
            ignore_user_abort(true);

            if (function_exists('litespeed_finish_request')) {
                litespeed_finish_request();
            } elseif (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }

            foreach (self::$tareas as $tarea) {
                try {
                    $tarea();
                } catch (\Throwable $e) {
                    error_log(Redactar::texto(sprintf('Tarea diferida %s %s:%d', substr($e->getMessage(), 0, 500), $e->getFile(), $e->getLine())));
                }
            }
        });
    }
}
