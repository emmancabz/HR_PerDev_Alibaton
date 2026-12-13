<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Http;
use Throwable;

class SuperAdminHealthController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            $request->user() && app(\App\Services\Governance\RolePermissionService::class)->isAllowed(
                $request->user()->role,
                'view_system_health'
            ),
            403
        );

        $database = $this->check(fn () =>
            DB::connection()->select('SELECT 1')
        );

        $redis = $this->check(fn () =>
            Redis::connection()->ping()
        );

        $moduleServices = [];

        foreach ([
            'performance',
            'competency',
            'learning',
            'training',
            'succession',
            'recognition',
        ] as $module) {
            $moduleServices[] = [
                'name' => ucfirst($module).' Service',
                'status' => $this->moduleStatus($module),
            ];
        }

        return response()->json([
            'data' => [
                'application' => [
                    'status' => 'Operational',
                    'environment' => app()->environment(),
                    'framework' => app()->version(),
                    'phpVersion' => PHP_VERSION,
                    'serverTime' => now()->toIso8601String(),
                ],
                'services' => [
                    [
                        'name' => 'Laravel Application',
                        'status' => 'Operational',
                    ],
                    [
                        'name' => 'PostgreSQL Database',
                        'status' => $database,
                    ],
                    [
                        'name' => 'Redis Cache',
                        'status' => $redis,
                    ],
                    ...$moduleServices,
                ],
            ],
        ]);
    }

    private function moduleStatus(string $module): string
    {
        if (! config('microservices.enabled')) {
            return 'Not enabled';
        }

        $url = trim((string) config(
            "microservices.services.{$module}.url"
        ));

        if ($url === '') {
            return 'Not configured';
        }

        try {
            $response = Http::connectTimeout(1)
                ->timeout(2)
                ->withoutRedirecting()
                ->get(rtrim($url, '/').'/up');

            return $response->successful()
                ? 'Reachable'
                : 'Unavailable';
        } catch (Throwable $exception) {
            return 'Unavailable';
        }
    }

    private function check(callable $callback): string
    {
        try {
            $callback();

            return 'Operational';
        } catch (Throwable $exception) {
            report($exception);

            return 'Unavailable';
        }
    }
}
