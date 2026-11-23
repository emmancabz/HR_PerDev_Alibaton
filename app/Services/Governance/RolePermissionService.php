<?php

namespace App\Services\Governance;

use App\Enums\UserRole;
use Illuminate\Support\Facades\DB;

class RolePermissionService
{
    public const PERMISSIONS = [
        'view_security_center' => 'View Security Center',
        'view_audit_logs' => 'View Audit Logs',
        'view_system_health' => 'View System Health',
        'view_system_settings' => 'View System Settings',
        'view_module_overview' => 'View P&D Module Overview',
    ];

    public const ROLES = [
        'super_admin',
        'admin',
        'hr',
        'user',
    ];

    public function defaults(): array
    {
        return [
            'super_admin' => array_fill_keys(
                array_keys(self::PERMISSIONS),
                true
            ),
            'admin' => array_fill_keys(
                array_keys(self::PERMISSIONS),
                false
            ),
            'hr' => array_fill_keys(
                array_keys(self::PERMISSIONS),
                false
            ),
            'user' => array_fill_keys(
                array_keys(self::PERMISSIONS),
                false
            ),
        ];
    }

    public function isAllowed(UserRole|string $role, string $permission): bool
    {
        $role = $role instanceof UserRole ? $role->value : $role;

        if (!in_array($role, self::ROLES, true)) {
            return false;
        }

        if (!array_key_exists($permission, self::PERMISSIONS)) {
            return false;
        }

        // Super Admin retains all governance permissions.
        if ($role === 'super_admin') {
            return true;
        }

        // Sensitive governance data is never delegated through this matrix.
        if ($permission !== 'view_module_overview') {
            return false;
        }

        $default = $this->defaults()[$role][$permission];

        $override = DB::table('role_permission_overrides')
            ->where('role', $role)
            ->where('permission', $permission)
            ->value('allowed');

        return $override === null
            ? $default
            : (bool) $override;
    }

    public function matrix(): array
    {
        $matrix = [];

        foreach (self::ROLES as $role) {
            foreach (self::PERMISSIONS as $permission => $label) {
                $matrix[$role][$permission] = $this->isAllowed(
                    $role,
                    $permission
                );
            }
        }

        return $matrix;
    }
}
