<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Throwable;

final class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $databaseHealthy = $this->checkDatabase();
        $redisHealthy = $this->checkRedis();
        $healthy = $databaseHealthy && $redisHealthy;

        $configuredVersion = config('app.version', '0.1.0');
        $version = is_string($configuredVersion) && $configuredVersion !== ''
            ? $configuredVersion
            : '0.1.0';

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'version' => $version,
            'timestamp' => now()->toIso8601ZuluString(),
            'checks' => [
                'database' => $databaseHealthy ? 'ok' : 'error',
                'redis' => $redisHealthy ? 'ok' : 'error',
            ],
        ], $healthy ? 200 : 503);
    }

    private function checkDatabase(): bool
    {
        $configuredConnection = config('tenancy.runtime_connection', 'pgsql_app');
        $connection = is_string($configuredConnection) && $configuredConnection !== ''
            ? $configuredConnection
            : DB::getDefaultConnection();

        try {
            DB::connection($connection)->selectOne('SELECT 1 AS ok');

            return true;
        } catch (Throwable $exception) {
            Log::error('Health check database failure.', [
                'connection' => $connection,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    private function checkRedis(): bool
    {
        try {
            $pong = Redis::connection()->ping();

            return $pong === true
                || $pong === 'PONG'
                || (is_object($pong) && method_exists($pong, '__toString') && strtoupper((string) $pong) === 'PONG');
        } catch (Throwable $exception) {
            Log::error('Health check redis failure.', [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return false;
        }
    }
}
