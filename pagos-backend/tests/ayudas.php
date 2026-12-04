<?php

$ok = $fail = 0;
$secretos = [];

function check(string $nombre, bool $cond, $extra = null): void
{
    global $ok, $fail;
    $cond ? $ok++ : $fail++;
    echo ($cond ? 'ok   ' : 'FAIL ') . $nombre . ($cond || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
}

// comprueba solo el codigo y muestra la respuesta si no coincide
function espera(string $nombre, int $codigo, array $r): array
{
    check($nombre, $r['code'] === $codigo, ['code' => $r['code'], 'body' => $r['body']]);

    return $r['body'] ?? [];
}

function servidor(array $comando, string $carpeta, array $env, int $puerto)
{
    $log = ['file', "$carpeta/storage/server.log", 'a'];
    $proceso = proc_open($comando, [1 => $log, 2 => $log], $pipes, $carpeta, $env);

    for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $puerto); $i++) {
        usleep(100000);
    }

    return $proceso;
}

function detener($proceso, int $puerto): void
{
    proc_terminate($proceso);
    proc_close($proceso);

    for ($i = 0; $i < 30 && @fsockopen('127.0.0.1', $puerto); $i++) {
        usleep(100000);
    }
}

// una IP distinta por prueba evita chocar con los limites, el servidor confia en 127.0.0.1
function http(string $metodo, string $ruta, ?string $token = null, ?array $datos = null, ?string $origen = null, ?string $ip = null, ?int $puertoDestino = null): array
{
    global $puerto, $secretos;
    $headers = array_filter([$token ? "Authorization: Bearer $token" : null, $origen ? "Origin: $origen" : null, $ip ? "X-Forwarded-For: $ip" : null]);
    $opciones = [CURLOPT_CUSTOMREQUEST => $metodo, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 20];

    if ($datos !== null) {
        $opciones[CURLOPT_POSTFIELDS] = json_encode($datos);
        $headers[] = 'Content-Type: application/json';
    }

    $ch = curl_init('http://127.0.0.1:' . ($puertoDestino ?? $puerto) . $ruta);
    curl_setopt_array($ch, $opciones + [CURLOPT_HTTPHEADER => array_values($headers)]);
    $raw = (string) curl_exec($ch);
    $largo = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $cuerpo = substr($raw, $largo);

    foreach (array_merge($secretos, ['$2y$']) as $secreto) {
        if ($secreto !== '' && str_contains($raw, $secreto)) {
            check("sin secretos en la respuesta de $metodo $ruta", false);
        }
    }

    return ['code' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'headers' => strtolower(substr($raw, 0, $largo)), 'body' => json_decode($cuerpo, true), 'raw' => $cuerpo];
}

// registra una empresa nueva y devuelve su sesion
function registrar(string $empresa, string $correo, string $clave = 'clave-segura-123'): array
{
    static $n = 0;
    $r = http('POST', '/auth/registro', datos: ['empresa' => $empresa, 'nombre' => "Admin $empresa", 'correo' => $correo, 'clave' => $clave], ip: '10.9.' . intdiv(++$n, 250) . '.' . ($n % 250 + 1));
    check("registra $empresa", $r['code'] === 201, $r);

    return $r['body'] ?? [];
}

// envia un formulario como lo hace una pasarela al volver, sin seguir la redireccion
function formulario(string $ruta, array $campos, string $metodo = 'POST', ?string $ip = null, ?int $puertoDestino = null): array
{
    global $puerto;
    $ch = curl_init('http://127.0.0.1:' . ($puertoDestino ?? $puerto) . $ruta . ($metodo === 'GET' && $campos ? '?' . http_build_query($campos) : ''));
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => $ip ? ["X-Forwarded-For: $ip"] : [],
    ] + ($metodo === 'POST' ? [CURLOPT_POSTFIELDS => http_build_query($campos)] : []));
    $raw = (string) curl_exec($ch);
    $largo = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    preg_match('/^location:\s*(\S+)/im', substr($raw, 0, $largo), $m);

    return ['code' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'location' => $m[1] ?? null, 'body' => json_decode(substr($raw, $largo), true)];
}

// lanza varias peticiones JSON a la vez, cada una es [metodo, ruta, datos, ip]
function paralelo(array $peticiones): array
{
    global $puerto;
    $multi = curl_multi_init();
    $manejadores = [];

    foreach ($peticiones as $i => [$metodo, $ruta, $datos, $ip]) {
        $ch = curl_init("http://127.0.0.1:$puerto$ruta");
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $metodo,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_POSTFIELDS => json_encode($datos),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', "X-Forwarded-For: $ip"],
        ]);
        curl_multi_add_handle($multi, $ch);
        $manejadores[$i] = $ch;
    }

    do {
        curl_multi_exec($multi, $activos);
        curl_multi_select($multi, 0.2);
    } while ($activos > 0);

    $respuestas = [];

    foreach ($manejadores as $i => $ch) {
        $respuestas[$i] = ['code' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'body' => json_decode((string) curl_multi_getcontent($ch), true)];
        curl_multi_remove_handle($multi, $ch);
    }

    return $respuestas;
}

// una IP distinta por llamada para no chocar con los limites
function ipNueva(): string
{
    static $n = 0;
    $n++;

    return '10.40.' . intdiv($n, 250) . '.' . ($n % 250 + 1);
}
