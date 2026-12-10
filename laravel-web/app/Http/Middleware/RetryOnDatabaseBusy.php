<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shared-hosting guard against transient MySQL connection errors.
 *
 * On MilesWeb the MySQL server's global `max_connections` pool is shared with
 * other tenants, so a request can randomly fail with
 *   1040 Too many connections / 1203 max_user_connections / 2002|2006 gone away
 * and succeed a moment later ("500 that is fixed on reload").
 *
 * For SAFE requests (GET/HEAD) we simply do the reload for the user: drop the
 * dead connection, wait a little, and run the request again (max 2 retries,
 * ~0.6 s total worst case). Writes are never retried — a POST that already
 * ran half-way must not be replayed.
 *
 * Registered globally (prepend) so it also covers failures inside the auth
 * middleware, which is where the Sanctum token lookup blew up in the logs.
 */
class RetryOnDatabaseBusy
{
    /** MySQL error numbers that are worth a retry. */
    private const TRANSIENT = [1040, 1203, 1205, 2002, 2006, 2013];

    private const MAX_RETRIES = 2;
    private const BACKOFF_MS  = [150, 400];

    public function handle(Request $request, Closure $next): Response
    {
        if (!in_array($request->method(), ['GET', 'HEAD'], true)) {
            return $next($request);
        }

        $attempt = 0;
        while (true) {
            try {
                return $next($request);
            } catch (QueryException $e) {
                if (!$this->isTransient($e) || $attempt >= self::MAX_RETRIES) {
                    throw $e;
                }
                $attempt++;
                try { DB::purge(); } catch (\Throwable $ignored) {}
                usleep((self::BACKOFF_MS[$attempt - 1] ?? 400) * 1000);
                if ($attempt === self::MAX_RETRIES) {
                    Log::info('DB busy, final retry', ['path' => $request->path(), 'code' => $this->errno($e)]);
                }
            }
        }
    }

    private function isTransient(QueryException $e): bool
    {
        if (in_array($this->errno($e), self::TRANSIENT, true)) return true;
        $m = $e->getMessage();
        return str_contains($m, 'Too many connections')
            || str_contains($m, 'max_user_connections')
            || str_contains($m, 'server has gone away')
            || str_contains($m, 'Lost connection');
    }

    private function errno(QueryException $e): int
    {
        $info = $e->errorInfo ?? null;
        if (is_array($info) && isset($info[1])) return (int) $info[1];
        return (int) $e->getCode();
    }
}
