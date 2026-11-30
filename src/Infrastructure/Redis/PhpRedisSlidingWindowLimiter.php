<?php

declare(strict_types=1);

namespace Contabilium\ReposicionFull\Infrastructure\Redis;

use Contabilium\ReposicionFull\Contracts\RateLimitDecision;
use Contabilium\ReposicionFull\Contracts\RateLimiterInterface;
use Redis;

/**
 * Ventana deslizante compartida entre workers.
 * Como máximo $maxRequests por IDIntegracion en cualquier intervalo de $windowSeconds.
 */
final class PhpRedisSlidingWindowLimiter implements RateLimiterInterface
{
    public function __construct(
        private readonly Redis $redis,
        private readonly int $maxRequests = 500,
        private readonly int $windowSeconds = 60,
    ) {
        if ($maxRequests <= 0 || $windowSeconds <= 0) {
            throw new \InvalidArgumentException('El cupo y la ventana del rate limit tienen que ser mayores a 0.');
        }
    }

    public function tryAcquire(int $idIntegracion): RateLimitDecision
    {
        $script = <<<'LUA'
local key = KEYS[1]
local penaltyKey = KEYS[2]
local now = tonumber(ARGV[1])
local window = tonumber(ARGV[2])
local maxRequests = tonumber(ARGV[3])
local member = ARGV[4]

local penaltyTtl = redis.call('PTTL', penaltyKey)
if penaltyTtl ~= nil and penaltyTtl > 0 then
  local wait = math.ceil(penaltyTtl / 1000)
  if wait < 1 then
    wait = 1
  end
  return {0, wait}
end

redis.call('ZREMRANGEBYSCORE', key, '-inf', now - window)
local count = redis.call('ZCARD', key)
if count >= maxRequests then
  local oldest = redis.call('ZRANGE', key, 0, 0, 'WITHSCORES')
  local wait = window
  if oldest[2] ~= nil then
    wait = math.ceil((tonumber(oldest[2]) + window) - now)
  end
  if wait < 1 then
    wait = 1
  end
  return {0, wait}
end

redis.call('ZADD', key, now, member)
redis.call('EXPIRE', key, math.ceil(window) + 5)
return {1, 0}
LUA;

        $result = $this->redis->eval(
            $script,
            [
                RedisKeys::rateLimit($idIntegracion),
                RedisKeys::rateLimitPenalty($idIntegracion),
                (string) microtime(true),
                (string) $this->windowSeconds,
                (string) $this->maxRequests,
                microtime(true) . ':' . bin2hex(random_bytes(8)),
            ],
            2,
        );

        return $this->decisionFromEval($result);
    }

    public function penalize(int $idIntegracion, int $seconds = 5): void
    {
        $this->redis->setex(
            RedisKeys::rateLimitPenalty($idIntegracion),
            max(1, $seconds),
            '1',
        );
    }

    private function decisionFromEval(mixed $result): RateLimitDecision
    {
        if (!is_array($result)) {
            throw new \RuntimeException('La ventana de rate limit no respondió.');
        }

        $values = array_values($result);
        if (count($values) < 2) {
            throw new \RuntimeException('La ventana de rate limit no respondió.');
        }

        $allowed = (int) $values[0] === 1;

        return new RateLimitDecision($allowed, $allowed ? 0 : max(1, (int) $values[1]));
    }
}
