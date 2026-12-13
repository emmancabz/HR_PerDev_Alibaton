<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SuperAdminSettingsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            $request->user() && app(\App\Services\Governance\RolePermissionService::class)->isAllowed(
                $request->user()->role,
                'view_system_settings'
            ),
            403
        );

        return response()->json([
            'data' => [
                'application' => [
                    'name' => config('app.name'),
                    'environment' => app()->environment(),
                    'timezone' => config('app.timezone'),
                    'debug' => (bool) config('app.debug'),
                ],
                'authentication' => [
                    'sessionLifetimeMinutes' => (int) config('session.lifetime'),
                    'sessionDriver' => config('session.driver'),
                    'passwordResetExpiryMinutes' => (int) config('auth.passwords.users.expire', 60),
                ],
                'infrastructure' => [
                    'databaseDriver' => config('database.default'),
                    'cacheDriver' => config('cache.default'),
                    'queueDriver' => config('queue.default'),
                ],
            ],
        ]);
    }
}
