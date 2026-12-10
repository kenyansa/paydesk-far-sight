<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * GET /api/v1/health: reports whether the API can reach PostgreSQL, and Redis
 * when the queue, cache or sessions use it (a hosted demo may run on the
 * database drivers alone). 200 when all are up, 503 otherwise. Exposes no
 * versions or error details.
 */
class HealthController
{
    public function __invoke(): JsonResponse
    {
        $checks = ['database' => $this->check(fn () => DB::select('select 1'))];

        if ($this->usesRedis()) {
            $checks['redis'] = $this->check(fn () => Redis::connection()->ping());
        }

        $healthy = ! in_array('down', $checks, true);

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'checks' => $checks,
        ], $healthy ? 200 : 503);
    }

    private function usesRedis(): bool
    {
        return in_array('redis', [
            config('queue.default'),
            config('cache.default'),
            config('session.driver'),
        ], true);
    }

    /** @param callable(): mixed $probe */
    private function check(callable $probe): string
    {
        try {
            $probe();

            return 'up';
        } catch (Throwable) {
            return 'down';
        }
    }
}
