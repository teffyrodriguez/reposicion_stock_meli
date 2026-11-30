<?php

declare(strict_types=1);

namespace Contabilium\ReposicionFull\RateLimit;

use Contabilium\ReposicionFull\Contracts\ClockInterface;
use Contabilium\ReposicionFull\Contracts\RateLimitDecision;
use Contabilium\ReposicionFull\Contracts\RateLimiterInterface;

/**
 * Ventana deslizante en memoria: como máximo $maxRequests por integración
 * en cualquier intervalo de $windowSeconds. Cada integración tiene su propio cupo.
 */
final class InMemorySlidingWindowLimiter implements RateLimiterInterface
{
    /** @var array<int, list<float>> */
    private array $hits = [];

    /** @var array<int, float> */
    private array $penalizedUntil = [];

    public function __construct(
        private readonly ClockInterface $clock,
        private readonly int $maxRequests = 500,
        private readonly int $windowSeconds = 60,
    ) {
    }

    public function tryAcquire(int $idIntegracion): RateLimitDecision
    {
        $now = $this->now();
        $penalizedUntil = $this->penalizedUntil[$idIntegracion] ?? 0.0;
        if ($now < $penalizedUntil) {
            return new RateLimitDecision(false, $this->waitSeconds($penalizedUntil - $now));
        }

        $cutoff = $now - $this->windowSeconds;
        $hits = array_values(array_filter(
            $this->hits[$idIntegracion] ?? [],
            static fn (float $ts): bool => $ts > $cutoff,
        ));
        sort($hits);

        if (count($hits) >= $this->maxRequests) {
            $this->hits[$idIntegracion] = $hits;
            if ($hits === []) {
                return new RateLimitDecision(false, max(1, $this->windowSeconds));
            }

            return new RateLimitDecision(false, $this->waitSeconds(($hits[0] + $this->windowSeconds) - $now));
        }

        $hits[] = $now;
        $this->hits[$idIntegracion] = $hits;

        return new RateLimitDecision(true, 0);
    }

    public function penalize(int $idIntegracion, int $seconds = 5): void
    {
        $seconds = max(1, $seconds);
        $this->penalizedUntil[$idIntegracion] = $this->now() + $seconds;
    }

    private function now(): float
    {
        return (float) $this->clock->now()->format('U.u');
    }

    private function waitSeconds(float $seconds): int
    {
        return max(1, (int) ceil($seconds));
    }
}
