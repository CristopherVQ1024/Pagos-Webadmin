<?php

namespace App\Services\Pasarelas;

final readonly class Llaves
{
    public function __construct(
        public int $idCredencial,
        public int $idEmpresa,
        public string $pasarela,
        public string $ambiente,
        public array $publico,
        #[\SensitiveParameter] public array $secreto,
    ) {
    }

    public function __debugInfo(): array
    {
        return [
            'idCredencial' => $this->idCredencial,
            'idEmpresa' => $this->idEmpresa,
            'pasarela' => $this->pasarela,
            'ambiente' => $this->ambiente,
            'publico' => $this->publico,
        ];
    }
}
