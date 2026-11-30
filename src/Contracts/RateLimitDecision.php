<?php

declare(strict_types=1);

namespace Contabilium\ReposicionFull\Contracts;

final class RateLimitDecision
{
    public function __construct(
        public readonly bool $allowed,
        public readonly int $retryAfterSeconds = 0,
    ) {
    }
}
