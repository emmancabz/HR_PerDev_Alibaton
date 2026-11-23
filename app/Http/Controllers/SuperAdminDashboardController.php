<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SuperAdminDashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()?->role === UserRole::SuperAdmin, 403);

        $active = User::query()
            ->whereNull('archived_at')
            ->where(function ($query) {
                $query->whereNull('pnd_access_status')
                    ->orWhere('pnd_access_status', 'Active');
            });

        $roles = User::query()
            ->select('role', DB::raw('COUNT(*) as total'))
            ->whereNull('archived_at')
            ->groupBy('role')
            ->pluck('total', 'role');

        $monthlyRegistrations = User::query()
            ->selectRaw("TO_CHAR(created_at, 'YYYY-MM') AS month, COUNT(*) AS total")
            ->whereNotNull('created_at')
            ->groupByRaw("TO_CHAR(created_at, 'YYYY-MM')")
            ->orderBy('month')
            ->get()
            ->map(fn ($row) => [
                'month' => $row->month,
                'total' => (int) $row->total,
            ]);

        return response()->json([
            'data' => [
                'totalAccounts' => User::count(),
                'activeAccounts' => (clone $active)->count(),
                'inactiveAccounts' => User::query()
                    ->whereNull('archived_at')
                    ->whereNotNull('pnd_access_status')
                    ->where('pnd_access_status', '!=', 'Active')
                    ->count(),
                'archivedAccounts' => User::query()
                    ->whereNotNull('archived_at')
                    ->count(),
                'monthlyRegistrations' => $monthlyRegistrations,
                'roles' => [
                    'superAdmin' => (int) ($roles->get(UserRole::SuperAdmin->value) ?? 0),
                    'admin' => (int) ($roles->get(UserRole::Admin->value) ?? 0),
                    'hr' => (int) ($roles->get(UserRole::HR->value) ?? 0),
                    'user' => (int) ($roles->get(UserRole::User->value) ?? 0),
                ],
            ],
        ]);
    }
}
