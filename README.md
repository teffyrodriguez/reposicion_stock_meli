# Reposición Full — Mercado Libre (Productor + Consumidor Redis)

Paquete PHP con el **job productor** (SQL → Redis) y el **worker consumidor** (Redis → API ML → BD), rate limit, reintentos/DLQ, tests unitarios y documentación de arquitectura.

## Arranque rápido

```bash
composer install
copy .env.example .env
```

Completá `.env` (Redis, SQL Server y, para el consumidor, la ruta del GET). El access token se lee de `ParametrosIntegracion` por cada mensaje. Hacen falta las extensiones `phpredis`, `pdo_sqlsrv` y `curl`.

```bash
php bin/producer.php
php bin/consumer.php
php bin/consumer.php --once
```

El productor corre una pasada y termina. El consumidor, sin `--once`, queda en loop. `--help` en cada script lista las opciones.

Tests: `composer test`.

## Componentes principales

| Clase | Rol |
|-------|-----|
| `Producer\ProducerJob` | Busca UP Full pendientes y encola en Redis (dedup + backpressure) |
| `Consumer\ConsumerWorker` | Consume cola, respeta frescura/lunes ML, rate limit, GET ML, UPSERT, retry/DLQ |
| `Freshness\MlWeeklyWindow` | Calcula inicio de ventana (refresh semanal los lunes) |
| `RateLimit\*` / `Infrastructure\Redis\PhpRedisSlidingWindowLimiter` | Ventana de 500 requests por integración cada 60 segundos |
| `Queue\InMemoryQueue` / `Infrastructure\Redis\PhpRedisQueue` | Cola, processing, dedup, DLQ |

## Rate limit

Cada integración tiene un máximo de **500 requests** en cualquier intervalo de **60 segundos** (`ML_RATE_LIMIT_MAX` y `ML_RATE_LIMIT_WINDOW_SECONDS`). El cupo vive en Redis y lo comparten todos los consumidores. Si la integración está al tope, el mensaje se reprograma sin sumar intento. Ante **HTTP 429** se pausa solo esa integración 5 segundos y el mensaje reintenta con backoff.

## Explicación corta del proceso

1. **Productor** (lun/diario): query de Full no actualizados desde el lunes ML → encola en Redis.  
2. **Consumidor** (continuo): saca mensaje → si fresco/inactivo skip → rate limit → GET ML → UPSERT.  
3. Fallos recuperables → retry/backoff; agotados → **DLQ**.

## Integración Contabilium

Implementar las interfaces en `Contracts\` (SQL, cliente ML, UPSERT). En producción usar `PhpRedisQueue` + `PhpRedisSlidingWindowLimiter` (extensión `phpredis`). Ver ejemplo SQL en `src/Infrastructure/Sql/SqlEligibleProductRepository.example.php`.
