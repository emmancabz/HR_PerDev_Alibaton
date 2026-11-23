<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\Auth\AccountSetupInvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccountSetupInvitationTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_send_setup_invitation(): void
    {
        Notification::fake();

        $admin = User::factory()->create([
            'role' => UserRole::SuperAdmin,
        ]);

        $recipient = User::factory()->create([
            'role' => UserRole::User,
        ]);

        $response = $this->actingAs($admin)->postJson(
            "/super-admin/api/users/{$recipient->id}/setup-invitation"
        );

        $response->assertOk()
            ->assertJsonPath('data.accepted', true);

        Notification::assertSentOnDemand(
            AccountSetupInvitationNotification::class,
            function ($notification, $channels, $notifiable) use ($recipient) {
                return $notifiable->routes['mail'] === $recipient->email
                    && $notification->accountEmail === $recipient->email;
            }
        );

        $this->assertDatabaseHas('security_audit_events', [
            'event_type' => 'ACCOUNT_SETUP_INVITATION',
            'outcome' => 'Success',
        ]);
    }

    public function test_guest_cannot_send_invitation(): void
    {
        Notification::fake();

        $recipient = User::factory()->create();

        $this->postJson(
            "/super-admin/api/users/{$recipient->id}/setup-invitation"
        )->assertUnauthorized();

        Notification::assertNothingSent();
    }

    public function test_regular_user_cannot_send_invitation(): void
    {
        Notification::fake();

        $actor = User::factory()->create([
            'role' => UserRole::User,
        ]);

        $recipient = User::factory()->create();

        $this->actingAs($actor)->postJson(
            "/super-admin/api/users/{$recipient->id}/setup-invitation"
        )->assertForbidden();

        Notification::assertNothingSent();
    }

    public function test_super_admin_cannot_invite_another_super_admin(): void
    {
        Notification::fake();

        $actor = User::factory()->create([
            'role' => UserRole::SuperAdmin,
        ]);

        // Only one Super Admin is permitted by the database.
        // Verify that even the Super Admin cannot invite their own account.
        $this->actingAs($actor)->postJson(
            "/super-admin/api/users/{$actor->id}/setup-invitation"
        )->assertForbidden();

        Notification::assertNothingSent();
    }

    public function test_archived_account_cannot_receive_invitation(): void
    {
        Notification::fake();

        $actor = User::factory()->create([
            'role' => UserRole::SuperAdmin,
        ]);

        $recipient = User::factory()->create([
            'archived_at' => now(),
        ]);

        $this->actingAs($actor)->postJson(
            "/super-admin/api/users/{$recipient->id}/setup-invitation"
        )->assertUnprocessable();

        Notification::assertNothingSent();
    }
}
