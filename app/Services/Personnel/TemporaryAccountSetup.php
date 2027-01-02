<?php

namespace App\Services\Personnel;

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\Auth\AccountSetupInvitationNotification;
use App\Services\Security\SecurityAuditService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TemporaryAccountSetup
{
    private function eligible(): Builder
    {
        return User::query()->activePersonnel()
            ->whereNull('anonymized_at')
            ->where('role', '!=', UserRole::SuperAdmin->value)
            ->whereNull('email_verified_at')
            ->whereNull('pnd_account_activated_at')
            ->whereNull('mfa_enabled_at')
            ->whereNull('totp_secret')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('security_audit_events')
                ->whereColumn('security_audit_events.user_id', 'users.id')
                ->whereIn('event_type', ['LOGIN_SUCCESS', 'PASSKEY_REGISTERED']))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('passkeys')
                ->whereColumn('passkeys.user_id', 'users.id'));
    }

    public function issue(Request $request, User $actor): array
    {
        abort_unless($actor->role === UserRole::Admin, 403);

        return DB::transaction(function () use ($request, $actor): array {
            $credentials = [];
            $users = $this->eligible()->where(function (Builder $query): void {
                $query->whereNull('pnd_setup_code_expires_at')->orWhere('pnd_setup_code_expires_at', '<=', now());
            })->orderBy('id')->lockForUpdate()->get();

            foreach ($users as $user) {
                if (! filter_var($user->email, FILTER_VALIDATE_EMAIL)) continue;

                $parts = preg_split('/\\s+/', trim($user->name));
                $surname = preg_replace('/[^a-z]/i', '', Str::ascii((string) end($parts)));
                $prefix = ucfirst(strtolower(str_pad(substr($surname, 0, 2), 2, 'x')));
                do {
                    $code = $prefix.str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                    $digest = $this->digest($code);
                } while (User::query()->where('pnd_setup_code_digest', $digest)->exists());

                $expiry = now()->addHour();
                $user->forceFill([
                    'pnd_setup_code_digest' => $digest,
                    'pnd_setup_code_expires_at' => $expiry,
                    'pnd_account_provisioned_at' => $user->pnd_account_provisioned_at ?? now(),
                ])->save();

                $credentials[] = ['name' => $user->name, 'email' => $user->email,
                    'temporaryPassword' => $code, 'expiresAt' => $expiry->toIso8601String()];
                app(SecurityAuditService::class)->record($request, 'TEMPORARY_SETUP_ISSUED', 'Success', $actor, [
                    'subject_user_id' => $user->id,
                ]);
            }

            return $credentials;
        }, 3);
    }

    public function matches(User $user, string $code): bool
    {
        if (! $user->pnd_setup_code_digest || ! $user->pnd_setup_code_expires_at?->isFuture()) return false;

        // A separate account-wide limiter protects the short setup code even
        // if attempts originate from more than one IP. Normal passwords still
        // use the existing login limiter and are never overwritten.
        $key = 'pnd-temporary-setup:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) return false;
        RateLimiter::hit($key, 900);

        return hash_equals($user->pnd_setup_code_digest, $this->digest($code))
            && $this->eligible()->whereKey($user->id)->exists();
    }

    public function sendSetupLink(Request $request, User $user, string $code): void
    {
        DB::transaction(function () use ($request, $user, $code): void {
            $locked = $this->eligible()->whereKey($user->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->pnd_setup_code_expires_at?->isFuture()
                || ! $locked->pnd_setup_code_digest
                || ! hash_equals($locked->pnd_setup_code_digest, $this->digest($code))) {
                throw ValidationException::withMessages(['email' => 'This temporary setup password is no longer available. Request a new setup invitation.']);
            }

            try {
                $status = Password::broker()->sendResetLink(['email' => $locked->email],
                function (User $recipient, string $token): void {
                    Notification::route('mail', $recipient->email)->notify(
                        new AccountSetupInvitationNotification($token, $recipient->email)
                    );
                });
            } catch (\Throwable $exception) {
                throw ValidationException::withMessages(['email' => 'The setup email could not be delivered. Contact the administrator.']);
            }
            if ($status !== Password::RESET_LINK_SENT) {
                throw ValidationException::withMessages(['email' => 'A setup link could not be issued. Check your registered email or contact the administrator.']);
            }

            $locked->forceFill(['pnd_setup_code_digest' => null])->save();
            app(SecurityAuditService::class)->record($request, 'TEMPORARY_SETUP_LINK_SENT', 'Success', $locked);
        });
    }

    private function digest(string $code): string
    {
        return hash_hmac('sha256', 'pnd-account-setup:'.$code, (string) config('app.key'));
    }
}
