<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\Auth\AccountSetupInvitationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class TemporaryAccountSetupTest extends TestCase
{
    use RefreshDatabase;

    private function person(string $key, array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'personnel_key' => $key,
            'name' => 'Example Santos',
            'role' => UserRole::User,
            'email_verified_at' => null,
            'employment_status' => 'Employee',
            'pnd_access_status' => 'Active',
        ], $attributes));
    }

    public function test_only_admin_issues_unique_temporary_passwords_without_overwriting_existing_passwords(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $hr = User::factory()->create(['role' => UserRole::HR]);
        $first = $this->person('first');
        $second = $this->person('second');
        $inactive = $this->person('inactive', ['employment_status' => 'Inactive']);
        $activated = $this->person('activated', ['pnd_account_activated_at' => now()]);
        $verified = $this->person('verified', ['email_verified_at' => now()]);
        $hash = $first->password;

        $session = ['auth.password_confirmed_at' => now()->timestamp];
        $this->actingAs($hr)->withSession($session)->postJson(route('admin.users.temporary-setup'))->assertForbidden();
        $response = $this->actingAs($admin)->withSession($session)
            ->postJson(route('admin.users.temporary-setup'))->assertOk()->assertJsonCount(2, 'data.credentials');
        $rows = collect($response->json('data.credentials'));
        $this->assertCount(2, $rows->pluck('temporaryPassword')->unique());
        foreach ($rows as $row) {
            $this->assertMatchesRegularExpression('/^Sa[0-9]{6}$/', $row['temporaryPassword']);
        }
        $this->assertSame($hash, $first->fresh()->password);
        $this->assertNotNull($first->fresh()->pnd_setup_code_digest);
        $this->assertNull($inactive->fresh()->pnd_setup_code_digest);
        $this->assertNull($activated->fresh()->pnd_setup_code_digest);
        $this->assertNull($verified->fresh()->pnd_setup_code_digest);
        $this->postJson(route('admin.users.temporary-setup'))->assertOk()->assertJsonCount(0, 'data.credentials');
    }

    public function test_setup_password_never_authenticates_and_requires_secure_email_then_new_password(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $person = $this->person('setup');
        $hash = $person->password;
        $response = $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->postJson(route('admin.users.temporary-setup'))->assertOk();
        $code = $response->json('data.credentials.0.temporaryPassword');
        auth()->logout();
        $this->post(route('login'), ['email' => $person->email, 'password' => $code])
            ->assertRedirect(route('password.request'));
        $this->assertGuest();
        Notification::assertSentOnDemand(AccountSetupInvitationNotification::class);
        $this->assertNull($person->fresh()->pnd_setup_code_digest);
        $this->assertSame($hash, $person->fresh()->password);
        $this->post(route('login'), ['email' => $person->email, 'password' => $code])->assertSessionHasErrors('email');
        $this->assertGuest();
        $token = Password::broker()->createToken($person);
        $this->post(route('password.store'), [
            'email' => $person->email, 'token' => $token,
            'password' => 'Personal-Strong!2027', 'password_confirmation' => 'Personal-Strong!2027',
        ])->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('Personal-Strong!2027', $person->fresh()->password));
        $this->assertNotNull($person->fresh()->pnd_account_activated_at);
    }

    public function test_expired_temporary_password_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $person = $this->person('expired');
        $response = $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => now()->timestamp])
            ->postJson(route('admin.users.temporary-setup'))->assertOk();
        $code = $response->json('data.credentials.0.temporaryPassword');
        $person->forceFill(['pnd_setup_code_expires_at' => now()->subSecond()])->save();
        auth()->logout();
        $this->post(route('login'), ['email' => $person->email, 'password' => $code])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
