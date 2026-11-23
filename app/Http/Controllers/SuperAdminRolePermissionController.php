<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Services\Governance\RolePermissionService;
use App\Services\Security\SecurityAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SuperAdminRolePermissionController extends Controller
{
    public function index(
        Request $request,
        RolePermissionService $permissions
    ): JsonResponse {
        abort_unless($request->user()?->role === UserRole::SuperAdmin, 403);

        return response()->json([
            'data' => [
                'permissions' => RolePermissionService::PERMISSIONS,
                'roles' => RolePermissionService::ROLES,
                'matrix' => $permissions->matrix(),
                'protectedRoles' => ['super_admin'],
            ],
        ]);
    }

    public function update(
        Request $request,
        RolePermissionService $permissions,
        SecurityAuditService $audit
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor?->role === UserRole::SuperAdmin, 403);

        $validated = $request->validate([
            'role' => [
                'required',
                Rule::in(['admin', 'hr', 'user']),
            ],
            'permission' => [
                'required',
                Rule::in(['view_module_overview']),
            ],
            'allowed' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);

        $role = $validated['role'];
        $permission = $validated['permission'];
        $allowed = (bool) $validated['allowed'];

        DB::transaction(function () use (
            $request,
            $actor,
            $audit,
            $permissions,
            $role,
            $permission,
            $allowed,
            $validated
        ): void {
            $previous = $permissions->isAllowed($role, $permission);

            DB::table('role_permission_overrides')->updateOrInsert(
                [
                    'role' => $role,
                    'permission' => $permission,
                ],
                [
                    'allowed' => $allowed,
                    'updated_by' => $actor->id,
                    'updated_at' => now(),
                ]
            );

            $audit->record(
                $request,
                'ROLE_PERMISSION_CHANGED',
                'Success',
                $actor,
                [
                    'role' => $role,
                    'permission' => $permission,
                    'previous_allowed' => $previous,
                    'new_allowed' => $allowed,
                    'reason_hash' => hash('sha256', $validated['reason']),
                ]
            );
        });

        return response()->json([
            'data' => [
                'role' => $role,
                'permission' => $permission,
                'allowed' => $allowed,
                'matrix' => $permissions->matrix(),
            ],
        ]);
    }
}
