<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Performance\PerformanceService;
use Database\Seeders\PerformanceSeeder;
use Database\Seeders\CanonicalPersonnelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HRPersonnelAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_hr_can_view_personnel_but_not_evaluator_governance(): void
    {
        $this->seed(CanonicalPersonnelSeeder::class);

        $hr = User::query()->where('personnel_key', 'user-4')->firstOrFail();
        $hr->forceFill(['role' => UserRole::HR])->save();

        $this->actingAs($hr)
            ->get(route('hr.users.index'))
            ->assertOk();

        $this->actingAs($hr)
            ->get(route('hr.performance.evaluators'))
            ->assertForbidden();
    }

    public function test_hr_cannot_change_accounts_or_send_access_links(): void
    {
        $this->seed(CanonicalPersonnelSeeder::class);

        $admin = User::query()->where('personnel_key', 'user-1')->firstOrFail();
        $admin->forceFill(['role' => UserRole::Admin])->save();

        $hr = User::query()->where('personnel_key', 'user-4')->firstOrFail();
        $hr->forceFill(['role' => UserRole::HR])->save();

        $subject = User::query()
            ->whereNotIn('id', [$admin->id, $hr->id])
            ->where('role', '!=', UserRole::Admin->value)
            ->whereNull('archived_at')
            ->firstOrFail();

        $this->assertNotSame(UserRole::Admin, $subject->role);
        $before = $subject->pnd_access_status;

        $this->actingAs($hr)->patchJson(route('admin.users.access.update', $subject), [
            'status' => 'Suspended',
            'reason' => 'Authorized HR personnel access review requires temporary suspension.',
            'reference' => 'HR-ACCESS-TEST',
            'authorizedBy' => $hr->name,
        ])->assertForbidden();

        $this->patchJson(route('admin.users.role.update', $subject), ['role' => 'admin'])->assertForbidden();
        $this->postJson(route('admin.users.access-link.send', $subject), ['purpose' => 'password_reset'])->assertForbidden();
        $this->assertSame($before, $subject->fresh()->pnd_access_status);
        $this->assertSame($subject->role, $subject->fresh()->role);

        $this->actingAs($hr)->patchJson(route('admin.users.access.update', $admin), [
            'status' => 'Suspended',
            'reason' => 'This action must remain under Administrator governance.',
            'reference' => 'HR-ADMIN-BLOCK',
            'authorizedBy' => $hr->name,
        ])->assertForbidden();
    }
    public function test_hr_can_monitor_but_not_configure_performance(): void
    {
        $this->seed(PerformanceSeeder::class);

        $hr = User::query()->where('personnel_key', 'user-4')->firstOrFail();
        $hr->forceFill(['role' => UserRole::HR])->save();

        $this->actingAs($hr)
            ->get(route('hr.dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('HRDashboard')
                ->has('dashboard.stats.activeWorkforce')
                ->has('dashboard.performance')
                ->has('dashboard.development')
                ->has('dashboard.workforceByDepartment')
            );

        $service = app(PerformanceService::class);
        $state = $service->state($hr);

        $this->assertFalse($state['actor']['capabilities']['configurePerformance']);
        $this->assertFalse($state['actor']['capabilities']['operatePerformance']);
        $this->assertTrue($state['actor']['capabilities']['monitorOrganization']);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $service->syncConfiguration($hr, [
            'goalTemplates' => $state['goalTemplates'],
        ]);
    }

}
