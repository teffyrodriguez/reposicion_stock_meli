<?php

declare(strict_types=1);

namespace Contabilium\ReposicionFull\Tests\RateLimit;

use Contabilium\ReposicionFull\RateLimit\InMemorySlidingWindowLimiter;
use Contabilium\ReposicionFull\Support\FixedClock;
use PHPUnit\Framework\TestCase;

final class InMemorySlidingWindowLimiterTest extends TestCase
{
    public function testFifthHundredAndFirstRequestOfTheSameIntegrationIsDenied(): void
    {
        $clock = new FixedClock(new \DateTimeImmutable('2026-10-28T12:00:00Z'));
        $limiter = new InMemorySlidingWindowLimiter($clock, maxRequests: 500, windowSeconds: 60);

        for ($i = 0; $i < 500; $i++) {
            self::assertTrue($limiter->tryAcquire(10)->allowed);
        }

        $denied = $limiter->tryAcquire(10);
        self::assertFalse($denied->allowed);
        self::assertSame(60, $denied->retryAfterSeconds);
        self::assertTrue($limiter->tryAcquire(11)->allowed);

        $clock->advanceSeconds(60);
        self::assertTrue($limiter->tryAcquire(10)->allowed);
    }

    public function testPenalizeBlocksOnlyThatIntegration(): void
    {
        $clock = new FixedClock(new \DateTimeImmutable('2026-10-28T12:00:00Z'));
        $limiter = new InMemorySlidingWindowLimiter($clock, maxRequests: 500, windowSeconds: 60);

        $limiter->penalize(10, 5);
        self::assertFalse($limiter->tryAcquire(10)->allowed);
        self::assertTrue($limiter->tryAcquire(11)->allowed);

        $clock->advanceSeconds(5);
        self::assertTrue($limiter->tryAcquire(10)->allowed);
    }
}
