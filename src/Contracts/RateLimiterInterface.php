<?php

declare(strict_types=1);

namespace Contabilium\ReposicionFull\Contracts;

interface RateLimiterInterface
{
    /**
     * Reserva 1 request de la integración dentro de la ventana.
     * Si no hay cupo, retryAfterSeconds indica cuándo vuelve a entrar el más viejo.
     */
    public function tryAcquire(int $idIntegracion): RateLimitDecision;

    /** Pausa solo esa integración (p.ej. ante HTTP 429). No cuenta un request nuevo. */
    public function penalize(int $idIntegracion, int $seconds = 5): void;
}
