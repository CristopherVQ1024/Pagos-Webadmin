<?php

namespace App\Services\Pasarelas;

final readonly class EventoWebhook
{
    public function __construct(
        public string $id,
        public string $tipo,
        public ?string $referencia,
        public bool $relevante,
    ) {
    }
}
