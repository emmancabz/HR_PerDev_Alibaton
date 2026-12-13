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
            'outcome' => ['nullable', Rule::in(['Success', 'Failed', 'Blocked', 'Expired'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'actor' => ['nullable', 'string', 'max:100'],
            'severity' => ['nullable', 'string', 'max:40'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => [
                'nullable',
                'date_format:Y-m-d',
                ...($request->filled('from') ? ['after_or_equal:from'] : []),
            ],
        ]);

        $query = SecurityAuditEvent::query();

        if (!empty($filters['eventType'])) {
            $query->where('event_type', $filters['eventType']);
        }

        if (!empty($filters['outcome'])) {
            $query->where('outcome', $filters['outcome']);
        }

        if (!empty($filters['actor'])) {
            $actorName = mb_strtolower(trim($filters['actor']));

            $query->whereIn(
                'user_id',
                User::query()
                    ->select('id')
                    ->whereRaw('LOWER(name) LIKE ?', ['%'.$actorName.'%'])
            );
        }

        if (!empty($filters['severity'])) {
            $query->where('severity', $filters['severity']);
        }

        if (!empty($filters['from'])) {
            $query->whereDate('occurred_at', '>=', $filters['from']);
        }

        if (!empty($filters['to'])) {
            $query->whereDate('occurred_at', '<=', $filters['to']);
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
