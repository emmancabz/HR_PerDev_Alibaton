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

        $nonArchived = User::query()->whereNull('archived_at');

        $active = (clone $nonArchived)
            ->where(function ($query) {
                $query->whereNull('employment_status')
                    ->orWhere('employment_status', '!=', 'Inactive');
            })
            ->where(function ($query) {
                $query->whereNull('pnd_access_status')
                    ->orWhere('pnd_access_status', 'Active')
                    ->orWhere('pnd_access_status', '');
            });

        $activeCount = $active->count();
        $nonArchivedCount = $nonArchived->count();

        $roles = User::query()
            ->select('role', DB::raw('COUNT(*) as total'))
            ->whereNull('archived_at')
            ->groupBy('role')
            ->pluck('total', 'role');

        $currentMonth = now()->startOfMonth();
        $firstMonth = $currentMonth->copy()->subMonths(11);

        $registrationCounts = User::query()
            ->selectRaw("TO_CHAR(created_at, 'YYYY-MM') AS month, COUNT(*) AS total")
            ->where('created_at', '>=', $firstMonth)
            ->where('created_at', '<', $currentMonth->copy()->addMonth())
            ->groupByRaw("TO_CHAR(created_at, 'YYYY-MM')")
            ->pluck('total', 'month');

        $monthlyRegistrations = collect(range(0, 11))
            ->map(function (int $offset) use ($firstMonth, $registrationCounts) {
                $month = $firstMonth->copy()->addMonths($offset)->format('Y-m');

                return [
                    'month' => $month,
                    'total' => (int) ($registrationCounts->get($month) ?? 0),
                ];
            });

        return response()->json([
            'data' => [
                'totalAccounts' => User::count(),
                'activeAccounts' => $activeCount,
                'inactiveAccounts' => $nonArchivedCount - $activeCount,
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
