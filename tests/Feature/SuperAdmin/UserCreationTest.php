<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\UserRole;
use App\Models\SecurityAuditEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserCreationTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'New Test Account',
            'email' => 'new.account@example.test',
            'role' => UserRole::User->value,
            'department' => 'Operations',
            'position' => 'Staff',
        ], $overrides);
    }

    public function test_super_admin_can_create_audited_account(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::SuperAdmin,
        ]);

        $response = $this->actingAs($actor)
            ->postJson('/super-admin/api/users', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.setupRequired', true)
            ->assertJsonPath('data.role', 'user');

        $response->assertDontSee('password', false)
            ->assertDontSee('remember_token');

        $created = User::query()
            ->where('email', 'new.account@example.test')
            ->firstOrFail();

        $this->assertSame('Administrative account', $created->person_type);
        $this->assertNull($created->personnel_key);
        $this->assertNull($created->email_verified_at);

        $this->assertTrue(
            SecurityAuditEvent::query()
                ->where('event_type', 'ACCOUNT_CREATED')
                ->where('user_id', $actor->id)
                ->where('metadata->subject_user_id', $created->id)
                ->exists()
        );
    }

    public function test_guest_cannot_create_account(): void
    {
        $this->postJson('/super-admin/api/users', $this->payload())
            ->assertUnauthorized();
    }

    public function test_other_roles_cannot_create_accounts(): void
    {
        foreach ([UserRole::Admin, UserRole::HR, UserRole::User] as $role) {
            $actor = User::factory()->create(['role' => $role]);

            $this->actingAs($actor)
                ->postJson('/super-admin/api/users', $this->payload([
                    'email' => $role->value.'@example.test',
                ]))
                ->assertForbidden();
        }
    }

    public function test_super_admin_role_cannot_be_created(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::SuperAdmin,
        ]);

        $this->actingAs($actor)
            ->postJson('/super-admin/api/users', $this->payload([
                'role' => UserRole::SuperAdmin->value,
            ]))
            ->assertUnprocessable();
    }

    public function test_duplicate_email_is_rejected(): void
    {
        $actor = User::factory()->create([
            'role' => UserRole::SuperAdmin,
        ]);

        User::factory()->create([
            'email' => 'new.account@example.test',
        ]);

        $this->actingAs($actor)
            ->postJson('/super-admin/api/users', $this->payload())
            ->assertUnprocessable();
    }
}
