<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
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
                ],
            ],
        ]);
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
