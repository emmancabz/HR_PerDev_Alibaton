<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_account_statistics_and_registration_months_are_accurate(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'employment_status' => 'Employee',
            'pnd_access_status' => 'Active',
        ]);

        User::factory()->create([
            'role' => UserRole::User,
            'employment_status' => 'Employee',
            'pnd_access_status' => 'Active',
            'created_at' => now()->startOfMonth()->subMonths(2),
        ]);

        User::factory()->create([
            'role' => UserRole::User,
            'employment_status' => 'Inactive',
            'pnd_access_status' => 'Active',
        ]);

        User::factory()->create([
            'role' => UserRole::User,
            'employment_status' => 'Employee',
            'pnd_access_status' => 'Suspended',
        ]);

        User::factory()->create([
            'role' => UserRole::User,
            'employment_status' => 'Employee',
            'pnd_access_status' => 'Inactive',
            'archived_at' => now(),
            'archive_reason' => 'Dashboard regression test',
        ]);

        $response = $this->actingAs($actor)
            ->getJson('/super-admin/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.totalAccounts', 5)
            ->assertJsonPath('data.activeAccounts', 2)
            ->assertJsonPath('data.inactiveAccounts', 2)
            ->assertJsonPath('data.archivedAccounts', 1)
            ->assertJsonCount(12, 'data.monthlyRegistrations');

        $response
            ->assertJsonPath('data.monthlyRegistrations.9.total', 1)
            ->assertJsonPath('data.monthlyRegistrations.10.total', 0)
            ->assertJsonPath('data.monthlyRegistrations.11.total', 4);
    }

    public function test_super_admin_pages_are_accessible(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'pnd_access_status' => 'Active',
        ]);

        $pages = [
            '/super-admin/dashboard',
            '/super-admin/users',
            '/super-admin/roles',
            '/super-admin/security',
            '/super-admin/audit-logs',
            '/super-admin/system-health',
            '/super-admin/system-settings',
            '/super-admin/modules',
        ];

        foreach ($pages as $page) {
            $this->actingAs($actor)
                ->get($page)
                ->assertOk();
        }
    }

    public function test_super_admin_apis_return_successful_json(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'pnd_access_status' => 'Active',
        ]);

        $apis = [
            '/super-admin/api/dashboard',
            '/super-admin/api/security',
            '/super-admin/api/audit-logs',
            '/super-admin/api/system-health',
            '/super-admin/api/system-settings',
            '/super-admin/api/modules',
        ];

        foreach ($apis as $api) {
            $this->actingAs($actor)
                ->getJson($api)
                ->assertOk()
                ->assertJsonStructure(['data']);
        }
    }

    public function test_regular_user_cannot_access_super_admin_pages(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::User,
            'pnd_access_status' => 'Active',
        ]);

        $this->actingAs($actor)
            ->get('/super-admin/dashboard')
            ->assertRedirect(route(UserRole::User->dashboardRouteName()));

        $this->actingAs($actor)
            ->getJson('/super-admin/api/modules')
            ->assertForbidden();
    }

    public function test_audit_logs_can_filter_expired_sessions(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'pnd_access_status' => 'Active',
        ]);

        app(\App\Services\Security\SecurityAuditService::class)->record(
            \Illuminate\Http\Request::create('/'),
            'SESSION_TIMEOUT',
            'Expired',
            $actor
        );

        $this->actingAs($actor)
            ->getJson('/super-admin/api/audit-logs?eventType=SESSION_TIMEOUT&outcome=Expired')
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.eventType', 'SESSION_TIMEOUT')
            ->assertJsonPath('data.items.0.outcome', 'Expired');
    }

    public function test_health_reports_disabled_microservices_without_http_requests(): void
    {
        config(['microservices.enabled' => false]);

        \Illuminate\Support\Facades\Http::fake();

        $actor = User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'pnd_access_status' => 'Active',
        ]);

        $this->actingAs($actor)
            ->getJson('/super-admin/api/system-health')
            ->assertOk()
            ->assertJsonCount(9, 'data.services')
            ->assertJsonPath('data.services.3.status', 'Not enabled')
            ->assertJsonPath('data.services.8.status', 'Not enabled');

        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_health_reports_reachable_and_unavailable_module_endpoints(): void
    {
        config(['microservices.enabled' => true]);

        foreach ([
            'performance', 'competency', 'learning',
            'training', 'succession', 'recognition',
        ] as $module) {
            config([
                "microservices.services.{$module}.url"
                    => "http://{$module}.test",
            ]);
        }

        \Illuminate\Support\Facades\Http::fake([
            'http://performance.test/up'
                => \Illuminate\Support\Facades\Http::response('', 503),
            '*' => \Illuminate\Support\Facades\Http::response('', 200),
        ]);

        $actor = User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'pnd_access_status' => 'Active',
        ]);

        $this->actingAs($actor)
            ->getJson('/super-admin/api/system-health')
            ->assertOk()
            ->assertJsonCount(9, 'data.services')
            ->assertJsonPath('data.services.3.name', 'Performance Service')
            ->assertJsonPath('data.services.3.status', 'Unavailable')
            ->assertJsonPath('data.services.4.status', 'Reachable')
            ->assertJsonPath('data.services.8.status', 'Reachable');

        \Illuminate\Support\Facades\Http::assertSentCount(6);
    }

    public function test_audit_filters_can_be_combined(): void
    {
        $actor = User::factory()->create([
            'name' => 'Governance Test Administrator',
            'role' => UserRole::SuperAdmin,
            'pnd_access_status' => 'Active',
        ]);

        $other = User::factory()->create([
            'name' => 'Other Test Account',
            'role' => UserRole::User,
        ]);

        $audit = app(\App\Services\Security\SecurityAuditService::class);
        $request = \Illuminate\Http\Request::create('/');

        $audit->record(
            $request,
            'SESSION_TIMEOUT',
            'Expired',
            $actor,
            [],
            \Carbon\CarbonImmutable::parse('2026-06-15 12:00:00')
        );

        $audit->record(
            $request,
            'SESSION_TIMEOUT',
            'Expired',
            $other,
            [],
            \Carbon\CarbonImmutable::parse('2026-06-15 12:00:00')
        );

        $audit->record(
            $request,
            'SESSION_TIMEOUT',
            'Expired',
            $actor,
            [],
            \Carbon\CarbonImmutable::parse('2026-06-01 12:00:00')
        );

        $filters = http_build_query([
            'eventType' => 'SESSION_TIMEOUT',
            'outcome' => 'Expired',
            'actor' => 'Governance Test',
            'severity' => 'Info',
            'from' => '2026-06-10',
            'to' => '2026-06-20',
        ]);

        $this->actingAs($actor)
            ->getJson('/super-admin/api/audit-logs?'.$filters)
            ->assertOk()
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath(
                'data.items.0.actor',
                'Governance Test Administrator'
            );

        $this->actingAs($actor)
            ->getJson('/super-admin/api/audit-logs?from=2026-06-20&to=2026-06-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }

    public function test_module_overview_contains_all_six_modules(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'pnd_access_status' => 'Active',
        ]);

        $this->actingAs($actor)
            ->getJson('/super-admin/api/modules')
            ->assertOk()
            ->assertJsonCount(6, 'data.modules');
    }
}
