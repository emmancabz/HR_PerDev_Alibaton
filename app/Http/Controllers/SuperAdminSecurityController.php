<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\SecurityAuditEvent;
use App\Models\SecuritySessionActivity;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SuperAdminSecurityController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            $request->user() && app(\App\Services\Governance\RolePermissionService::class)->isAllowed(
                $request->user()->role,
                'view_security_center'
            ),
            403
        );

        $todayStart = now()->startOfDay();
        $todayEnd = now()->endOfDay();

        $totalAccounts = User::query()
            ->whereNull('archived_at')
            ->whereNull('anonymized_at')
            ->count();

        $mfaEnabled = User::query()
            ->whereNull('archived_at')
            ->whereNull('anonymized_at')
            ->whereNotNull('mfa_enabled_at')
            ->count();

        $recentEvents = SecurityAuditEvent::query()
            ->orderByDesc('occurred_at')
            ->limit(25)
            ->get([
                'id',
                'event_type',
                'outcome',
                'severity',
                'flagged',
                'occurred_at',
            ])
            ->map(fn (SecurityAuditEvent $event) => [
                'id' => $event->id,
                'eventType' => $event->event_type,
                'outcome' => $event->outcome,
                'severity' => $event->severity,
                'flagged' => $event->flagged,
                'occurredAt' => $event->occurred_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return response()->json([
            'data' => [
                'metrics' => [
                    'totalAccounts' => $totalAccounts,
                    'mfaEnabled' => $mfaEnabled,
                    'mfaNotEnabled' => max(0, $totalAccounts - $mfaEnabled),
                    'successfulLoginsToday' => SecurityAuditEvent::query()
                        ->where('event_type', 'LOGIN_SUCCESS')
                        ->whereBetween('occurred_at', [$todayStart, $todayEnd])
                        ->count(),
                    'failedLoginsToday' => SecurityAuditEvent::query()
                        ->where('event_type', 'LOGIN_FAILED')
                        ->whereBetween('occurred_at', [$todayStart, $todayEnd])
                        ->count(),
                    'flaggedEventsToday' => SecurityAuditEvent::query()
                        ->where('flagged', true)
                        ->whereBetween('occurred_at', [$todayStart, $todayEnd])
                        ->count(),
                    'activeTrackedSessions' => SecuritySessionActivity::query()
                        ->whereNull('timeout_logged_at')
                        ->where('expires_at', '>', now())
                        ->count(),
                ],
                'recentEvents' => $recentEvents,
            ],
        ]);
    }
}
