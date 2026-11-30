<?php

namespace Tests\Feature\Dashboard;

use App\Enums\UserRole;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminDashboardWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_surfaces_action_oriented_governance_metrics(): void
    {
        $admin = $this->person('dashboard-admin', UserRole::Admin, 'Administration', 'System Administrator');
        $employee = $this->person('dashboard-employee', UserRole::User, 'Operations', 'Crane Operator');
        $evaluator = $this->person('dashboard-evaluator', UserRole::User, 'Operations', 'Operations Supervisor');

        $today = CarbonImmutable::today('Asia/Manila');

        // Quarterly policy migrations create canonical 2026 cycles. This test owns
        // the current-cycle fixture, so remove those empty policy rows first to
        // avoid an ambiguous overlapping quarter being selected by the dashboard.
        DB::table('performance_cycles')->delete();

        $cycleId = DB::table('performance_cycles')->insertGetId([
            'external_key' => 'dashboard-current-cycle',
            'name' => 'Dashboard Current Cycle',
            'cycle_type' => 'Quarterly',
            'performance_start_date' => $today->startOfQuarter()->toDateString(),
            'performance_end_date' => $today->endOfQuarter()->toDateString(),
            'review_open_date' => $today->toDateString(),
            'review_due_date' => $today->addDays(15)->toDateString(),
            'applicable_person_types' => json_encode(['Employee']),
            'department_scopes' => json_encode([]),
            'review_template_keys' => json_encode([]),
            'self_evaluation_enabled' => false,
            'self_rating_enabled' => false,
            'calibration_required' => true,
            'employee_acknowledgment' => 'Optional',
            'status' => 'Active',
            'lock_version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $assignmentId = DB::table('performance_review_assignments')->insertGetId([
            'external_key' => 'dashboard-review-assignment',
            'performance_cycle_id' => $cycleId,
            'subject_user_id' => $employee->id,
            'evaluator_user_id' => $evaluator->id,
            'basis' => 'Cycle Assignment',
            'active' => true,
            'assigned_by_id' => $admin->id,
            'assigned_at' => now(),
            'lock_version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('performance_reviews')->insert([
            'external_key' => 'dashboard-review',
            'performance_review_assignment_id' => $assignmentId,
            'status' => 'In Progress',
            'workflow_state' => 'Calibration Pending',
            'calibration_status' => 'Pending',
            'manager_submitted_at' => now(),
            'due_date' => $today->addDays(7)->toDateString(),
            'lock_version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // The initial page intentionally renders without blocking on metrics.
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('AdminDashboard')
                ->where('userName', $admin->name)
                ->missing('dashboard')
            );

        // Live dashboard metrics are retrieved through the asynchronous API.
        $this->actingAs($admin)
            ->getJson('/api/dashboard-state')
            ->assertOk()
            ->assertJsonPath('data.kind', 'admin')
            ->assertJsonPath('data.dashboard.stats.activeWorkforce', 3)
            ->assertJsonPath('data.dashboard.stats.performanceActions', 1)
            ->assertJsonPath('data.dashboard.performance.cycleName', 'Dashboard Current Cycle')
            ->assertJsonPath('data.dashboard.performance.calibration', 1)
            ->assertJsonStructure([
                'data' => [
                    'dashboard' => [
                        'performanceSeries',
                        'needsAttention',
                        'development',
                        'upcoming',
                        'recentActivities',
                        'workforceByDepartment',
                    ],
                ],
            ]);
    }



    public function test_dashboard_cache_is_role_separated_and_generation_aware(): void
    {
        $admin = $this->person(
            'cache-admin', UserRole::Admin,
            'Administration', 'Administrator'
        );

        $hr = $this->person(
            'cache-hr', UserRole::HR,
            'Human Resources', 'HR Officer'
        );

        $originalEnvironment = app()->environment();

        config(['cache.default' => 'array']);

        try {
            app()->instance('env', 'production');

            $controller = app(\App\Http\Controllers\DashboardController::class);
            $method = new \ReflectionMethod($controller, 'adminDashboardState');

            $adminState = $method->invoke($controller, $admin, false);
            $hrState = $method->invoke($controller, $hr, true);

            $adminCount = $adminState['stats']['activeWorkforce'];
            $hrCount = $hrState['stats']['activeWorkforce'];

            $this->assertGreaterThan($hrCount, $adminCount);

            $this->person(
                'cache-new-employee', UserRole::User,
                'Operations', 'Crane Operator'
            );

            $cachedAdmin = $method->invoke($controller, $admin, false);
            $cachedHr = $method->invoke($controller, $hr, true);

            $this->assertSame(
                $adminCount, $cachedAdmin['stats']['activeWorkforce']
            );
            $this->assertSame(
                $hrCount, $cachedHr['stats']['activeWorkforce']
            );

            \App\Support\ReadModelCache::bump('dashboard');

            $freshAdmin = $method->invoke($controller, $admin, false);
            $freshHr = $method->invoke($controller, $hr, true);

            $this->assertSame(
                $adminCount + 1, $freshAdmin['stats']['activeWorkforce']
            );
            $this->assertSame(
                $hrCount + 1, $freshHr['stats']['activeWorkforce']
            );
        } finally {
            app()->instance('env', $originalEnvironment);
        }
    }

    private function person(string $key, UserRole $role, string $department, string $position): User
    {
        return User::factory()->create([
            'personnel_key' => $key,
            'core_person_id' => strtoupper($key),
            'employee_or_trainee_id' => 'EMP-'.strtoupper(substr(md5($key), 0, 6)),
            'name' => ucwords(str_replace('-', ' ', $key)),
            'email' => "{$key}@alibaton.test",
            'role' => $role,
            'position' => $position,
            'department' => $department,
            'person_type' => 'Employee',
            'employment_status' => 'Employee',
            'pnd_access_status' => 'Active',
        ]);
    }
}
