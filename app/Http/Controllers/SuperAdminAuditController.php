<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\SecurityAuditEvent;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SuperAdminAuditController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            $request->user() && app(\App\Services\Governance\RolePermissionService::class)->isAllowed(
                $request->user()->role,
                'view_audit_logs'
            ),
            403
        );

        $filters = $request->validate([
            'eventType' => ['nullable', 'string', 'max:100', 'regex:/^[A-Z][A-Z0-9_]*$/'],
            'outcome' => ['nullable', Rule::in(['Success', 'Failed', 'Blocked'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);

        $query = SecurityAuditEvent::query();

        if (!empty($filters['eventType'])) {
            $query->where('event_type', $filters['eventType']);
        }

        if (!empty($filters['outcome'])) {
            $query->where('outcome', $filters['outcome']);
        }

        $events = $query
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(25, [
                'id', 'user_id', 'event_type', 'outcome',
                'severity', 'flagged', 'occurred_at',
            ]);

        $actors = User::query()
            ->whereKey(
                $events->getCollection()
                    ->pluck('user_id')
                    ->filter()
                    ->unique()
                    ->all()
            )
            ->pluck('name', 'id');

        $items = $events->getCollection()
            ->map(fn (SecurityAuditEvent $event) => [
                'id' => $event->id,
                'actor' => $actors->get(
                    $event->user_id,
                    'Unrecognized or former account'
                ),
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
                'items' => $items,
                'pagination' => [
                    'currentPage' => $events->currentPage(),
                    'lastPage' => $events->lastPage(),
                    'perPage' => $events->perPage(),
                    'total' => $events->total(),
                ],
            ],
        ]);
    }
}
