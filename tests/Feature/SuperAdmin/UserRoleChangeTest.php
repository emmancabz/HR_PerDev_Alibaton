<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\CanonicalWorkforceReference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserRoleChangeTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'role' => 'hr',
            'reason' => 'Approved workforce role alignment.',
        ], $overrides);
    }

    private function canonicalPersonWithRole(string $role): ?array
    {
        $reference = app(CanonicalWorkforceReference::class);

        foreach ($reference->allPeople() as $person) {
            if (strtolower((string) ($person['role'] ?? '')) === $role) {
                return $person;
            }
        }

        return null;
    }

    public function test_super_admin_can_apply_canonical_role(): void
    {
        $person = $this->canonicalPersonWithRole('hr');

        if (! $person) {
            $this->markTestSkipped('No HR canonical workforce record available.');
        }

        $admin = User::factory()->create([
            'role' => UserRole::SuperAdmin,
        ]);

        $target = User::factory()->create([
            'role' => UserRole::User,
            'personnel_key' => $person['personnel_key'],
        ]);

        $this->actingAs($admin)
            ->patchJson(
                "/super-admin/api/users/{$target->id}/role",
                $this->payload()
            )
            ->assertOk()
            ->assertJsonPath('data.role', 'hr')
            ->assertJsonPath('data.changed', true);

        $this->assertSame(UserRole::HR, $target->fresh()->role);
    }

    public function test_guest_cannot_change_role(): void
    {
        $target = User::factory()->create();

        $this->patchJson(
            "/super-admin/api/users/{$target->id}/role",
            $this->payload()
        )->assertUnauthorized();
    }

    public function test_regular_user_cannot_change_role(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::User,
        ]);

        $target = User::factory()->create();

        $this->actingAs($actor)
            ->patchJson(
                "/super-admin/api/users/{$target->id}/role",
                $this->payload()
            )
            ->assertForbidden();
    }

    public function test_super_admin_role_is_protected(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::SuperAdmin,
        ]);

        $this->actingAs($admin)
            ->patchJson(
                "/super-admin/api/users/{$admin->id}/role",
                $this->payload(['role' => 'user'])
            )
            ->assertForbidden();
    }

    public function test_cannot_assign_super_admin_role(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::SuperAdmin,
        ]);

        $target = User::factory()->create();

        $this->actingAs($admin)
            ->patchJson(
                "/super-admin/api/users/{$target->id}/role",
                $this->payload(['role' => 'super_admin'])
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');
    }

    public function test_reason_is_required(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::SuperAdmin,
        ]);

        $target = User::factory()->create();

        $this->actingAs($admin)
            ->patchJson(
                "/super-admin/api/users/{$target->id}/role",
                ['role' => 'hr']
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');
    }

    public function test_account_without_canonical_record_cannot_change_role(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::SuperAdmin,
        ]);

        $target = User::factory()->create([
            'role' => UserRole::User,
            'personnel_key' => null,
        ]);

        $this->actingAs($admin)
            ->patchJson(
                "/super-admin/api/users/{$target->id}/role",
                $this->payload()
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');

        $this->assertSame(UserRole::User, $target->fresh()->role);
    }

    public function test_archived_account_cannot_change_role(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::SuperAdmin,
        ]);

        $target = User::factory()->create([
            'archived_at' => now(),
        ]);

        $this->actingAs($admin)
            ->patchJson(
                "/super-admin/api/users/{$target->id}/role",
                $this->payload()
            )
            ->assertUnprocessable();
    }
}
