<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\UserRole;
use App\Models\SecurityAuditEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SecurityCenterApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_view_security_metrics(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'pnd_access_status' => 'Active',
            'mfa_enabled_at' => now(),
        ]);

        User::factory()->create([
            'role' => UserRole::User,
            'mfa_enabled_at' => null,
        ]);

        $this->actingAs($actor)
            ->getJson('/super-admin/api/security')
            ->assertOk()
            ->assertJsonPath('data.metrics.totalAccounts', 2)
            ->assertJsonPath('data.metrics.mfaEnabled', 1)
            ->assertJsonPath('data.metrics.mfaNotEnabled', 1)
            ->assertJsonStructure([
                'data' => [
                    'metrics' => [
                        'successfulLoginsToday',
                        'failedLoginsToday',
                        'flaggedEventsToday',
                        'activeTrackedSessions',
                    ],
                    'recentEvents',
                ],
            ]);
    }

    public function test_failed_login_events_are_counted(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'pnd_access_status' => 'Active',
        ]);

        SecurityAuditEvent::query()->create([
            'id' => (string) Str::uuid(),
            'user_id' => null,
            'actor_snapshot' => ['label' => 'Unrecognized account'],
            'event_type' => 'LOGIN_FAILED',
            'outcome' => 'Failed',
            'severity' => 'Warning',
            'flagged' => false,
            'metadata' => [],
            'occurred_at' => now(),
        ]);

        $this->actingAs($actor)
            ->getJson('/super-admin/api/security')
            ->assertOk()
            ->assertJsonPath('data.metrics.failedLoginsToday', 1)
            ->assertJsonCount(1, 'data.recentEvents')
            ->assertJsonPath('data.recentEvents.0.eventType', 'LOGIN_FAILED');
    }

    public function test_guest_cannot_access_security_api(): void
    {
        $this->getJson('/super-admin/api/security')
            ->assertUnauthorized();
    }

    public function test_admin_cannot_access_security_api(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::Admin,
        ]);

        $this->actingAs($actor)
            ->getJson('/super-admin/api/security')
            ->assertForbidden();
    }

    public function test_hr_cannot_access_security_api(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::HR,
        ]);

        $this->actingAs($actor)
            ->getJson('/super-admin/api/security')
            ->assertForbidden();
    }

    public function test_regular_user_cannot_access_security_api(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::User,
        ]);

        $this->actingAs($actor)
            ->getJson('/super-admin/api/security')
            ->assertForbidden();
    }
}
