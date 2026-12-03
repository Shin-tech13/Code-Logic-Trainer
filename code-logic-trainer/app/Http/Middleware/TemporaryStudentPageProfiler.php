<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Temporary Phase A profiling middleware.
 * Remove this middleware and its registration after the Neon timing measurements are complete.
 */
class TemporaryStudentPageProfiler
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('student/*') && ! $request->is('live/join')) {
            return $next($request);
        }

        $connection = DB::connection();
        $connectionWasAlreadyOpen = $connection->getRawPdo() !== null;
        $connection->flushQueryLog();
        $connection->enableQueryLog();
        $start = hrtime(true);
        $connectionStart = hrtime(true);
        $connectionMs = 0.0;

        try {
            if (! $connectionWasAlreadyOpen) {
                $connection->getPdo();
                $connectionMs = (hrtime(true) - $connectionStart) / 1_000_000;
            }

            return $next($request);
        } finally {
            if (! $connectionWasAlreadyOpen && $connectionMs === 0.0) {
                $connectionMs = (hrtime(true) - $connectionStart) / 1_000_000;
            }

            $totalMs = (hrtime(true) - $start) / 1_000_000;
            $queries = $connection->getQueryLog();
            $connection->disableQueryLog();
            $dbMs = array_sum(array_map(
                static fn (array $query): float => (float) ($query['time'] ?? 0),
                $queries,
            ));

            $payload = [
                'temporary_profiler' => true,
                'path' => '/'.ltrim($request->path(), '/'),
                'method' => $request->method(),
                'total_ms' => round($totalMs, 3),
                'query_count' => count($queries),
                'db_ms' => round($dbMs, 3),
                'connection_open_ms' => round($connectionMs, 3),
                'connection_was_already_open' => $connectionWasAlreadyOpen,
            ];

            if ($request->routeIs('student.challenges.*', 'student.live.join')) {
                $payload['queries'] = array_values(array_map(
                    static function (array $query): array {
                        $sql = preg_replace('/\s+/', ' ', trim((string) ($query['query'] ?? '')));

                        return [
                            'ms' => round((float) ($query['time'] ?? 0), 3),
                            'sql' => $sql,
                        ];
                    },
                    $queries,
                ));
            }

            error_log(json_encode(
                array_merge(['message' => 'temporary student page profile'], $payload),
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            ));
        }
    }
}
