<?php

namespace App\Services\Pasarelas;

final readonly class RespuestaHttp
{
    public function __construct(
        public int $status,
        public string $cuerpo,
        public bool $falloRed = false,
    ) {
    }

    public function json(): array
    {
        $datos = json_decode($this->cuerpo, true);

        return is_array($datos) ? $datos : [];
    }

    public function exitosa(): bool
    {
        return !$this->falloRed && $this->status >= 200 && $this->status < 300;
    }
}
