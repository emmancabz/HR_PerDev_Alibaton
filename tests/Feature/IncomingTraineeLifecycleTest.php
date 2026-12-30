<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\Auth\AccountSetupInvitationNotification;
use Database\Seeders\CanonicalPersonnelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class IncomingTraineeLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function trainee(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Test Trainee',
            'employeeId' => 'TRN-TEST-001',
            'email' => 'trainee@example.test',
            'department' => 'Operations',
            'position' => 'Incoming Trainee',
            'startDate' => '2027-01-15',
            'status' => 'Active',
            'reason' => 'Approved local P&D onboarding.',
        ], $overrides);
    }

    public function test_active_trainee_receives_individual_secure_setup_and_persistent_identity(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $response = $this->actingAs($admin)->postJson(route('admin.users.incoming.store'), $this->trainee([
            'role' => 'admin',
        ]))->assertCreated();
        $user = User::findOrFail($response->json('data.databaseId'));
        $this->assertSame(UserRole::User, $user->role);
        $this->assertSame('Incoming', $user->employment_status);
        $this->assertSame('Active', $user->incoming_status);
        $this->assertNotNull($user->pnd_account_provisioned_at);
        $this->assertNull($user->email_verified_at);
        $this->assertFalse(Hash::check('password', $user->password));
        $this->assertTrue($user->isActivePersonnel());
        $this->assertSame('2027-01-15', $user->incoming_start_date->toDateString());
        Notification::assertNothingSent();
        $this->postJson(route('admin.users.incoming.store'), $this->trainee())->assertUnprocessable();

        $this->postJson(route('admin.users.access-link.send', $user), ['purpose' => 'account_setup'])->assertOk();
        Notification::assertSentOnDemand(AccountSetupInvitationNotification::class);
        $token = Password::broker()->createToken($user);
        auth()->logout();
        $this->post(route('password.store'), [
            'email' => $user->email, 'token' => $token,
            'password' => 'New-Unique-Password!2027', 'password_confirmation' => 'New-Unique-Password!2027',
        ])->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('New-Unique-Password!2027', $user->fresh()->password));
        $this->assertNotNull($user->fresh()->pnd_account_activated_at);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_inactive_record_is_not_provisioned_and_reactivation_is_governed(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $id = $this->actingAs($admin)->postJson(route('admin.users.incoming.store'), $this->trainee([
            'status' => 'Inactive',
        ]))->assertCreated()->json('data.databaseId');
        $user = User::findOrFail($id);
        $this->assertSame('Inactive', $user->employment_status);
        $this->assertNull($user->pnd_account_provisioned_at);
        $this->assertFalse($user->isActivePersonnel());
        $this->postJson(route('admin.users.access-link.send', $user), ['purpose' => 'account_setup'])->assertUnprocessable();
        $this->patchJson(route('admin.users.access.update', $user), [
            'status' => 'Active', 'reason' => 'Attempt to bypass lifecycle.',
        ])->assertUnprocessable();
        Notification::assertNothingSent();

        $this->patchJson(route('admin.users.incoming.status', $user), [
            'status' => 'Active', 'reason' => 'Approved trainee start date.',
        ])->assertOk();
        $user->refresh();
        $this->assertTrue($user->isActivePersonnel());
        $this->assertNotNull($user->pnd_account_provisioned_at);
        $hash = $user->password;
        $token = Password::broker()->createToken($user);
        $this->patchJson(route('admin.users.incoming.status', $user), [
            'status' => 'Inactive', 'reason' => 'Approved onboarding deferral.',
        ])->assertOk();
        $user->refresh();
        $this->assertFalse($user->isActivePersonnel());
        $this->assertNotNull($user->pnd_account_provisioned_at);
        $this->assertSame($hash, $user->password);
        $this->assertFalse(Password::broker()->tokenExists($user, $token));
        $this->assertDatabaseHas('security_audit_events', ['event_type' => 'INCOMING_TRAINEE_STATUS_CHANGED', 'user_id' => $admin->id]);
        $this->assertSame(2, User::query()->count());
    }

    public function test_hr_and_user_cannot_create_or_change_trainees(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $id = $this->actingAs($admin)->postJson(route('admin.users.incoming.store'), $this->trainee())->assertCreated()->json('data.databaseId');
        foreach ([UserRole::HR, UserRole::User] as $role) {
            $actor = User::factory()->create(['role' => $role]);
            $this->actingAs($actor)->postJson(route('admin.users.incoming.store'), $this->trainee())->assertForbidden();
            $this->patchJson(route('admin.users.incoming.status', $id), [
                'status' => 'Inactive', 'reason' => 'Unauthorized lifecycle change.',
            ])->assertForbidden();
            $this->postJson(route('admin.users.access-link.send', $id), ['purpose' => 'account_setup'])->assertForbidden();
        }
        $this->assertSame('Active', User::findOrFail($id)->incoming_status);
    }

    public function test_incoming_directory_reports_both_lifecycle_states_after_reload(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin)->postJson(route('admin.users.incoming.store'), $this->trainee())->assertCreated();
        $this->postJson(route('admin.users.incoming.store'), $this->trainee([
            'status' => 'Inactive', 'employeeId' => 'TRN-TEST-002',
            'email' => 'inactive@example.test', 'name' => 'Inactive Trainee',
        ]))->assertCreated();

        $response = $this->get(route('admin.users.index'))->assertOk();
        $version = $response->viewData('page')['version'] ?? '';
        $rows = $this->get(route('admin.users.index'), [
            'X-Inertia' => 'true', 'X-Inertia-Version' => $version,
            'X-Inertia-Partial-Component' => 'UserManagement',
            'X-Inertia-Partial-Data' => 'directoryPayload',
        ])->assertOk()->assertJsonCount(2, 'props.directoryPayload.initialUserDirectoryState.incomingRecords')
            ->json('props.directoryPayload.initialUserDirectoryState.incomingRecords');
        $this->assertSame('Not Provisioned', collect($rows)->firstWhere('lifecycleStatus', 'Inactive')['accountStatus']);
        $this->assertSame('Pending Activation', collect($rows)->firstWhere('lifecycleStatus', 'Active')['accountStatus']);
    }

    public function test_canonical_seeder_preserves_existing_credentials_and_inactive_status(): void
    {
        $this->seed(CanonicalPersonnelSeeder::class);
        $user = User::where('personnel_key', 'user-6')->firstOrFail();
        $this->assertFalse(Hash::check('password', $user->password));
        $password = $user->password;
        $user->forceFill(['employment_status' => 'Inactive', 'pnd_access_status' => 'Inactive'])->save();
        $this->seed(CanonicalPersonnelSeeder::class);
        $this->assertSame('Inactive', $user->fresh()->employment_status);
        $this->assertSame('Inactive', $user->fresh()->pnd_access_status);
        $this->assertSame($password, $user->fresh()->password);
    }
}
