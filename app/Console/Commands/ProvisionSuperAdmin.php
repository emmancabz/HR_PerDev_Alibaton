<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\SecurityAuditEvent;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class ProvisionSuperAdmin extends Command
{
    protected $signature = 'super-admin:provision {--from-env : Read one-time provisioning credentials from the process environment}';

    protected $description = 'Provision a new Super Admin governance account through the console or an explicit environment-based release command';

    public function handle(): int
    {
        $fromEnvironment = (bool) $this->option('from-env');

        if (! $fromEnvironment && ! $this->input->isInteractive()) {
            $this->error('Interactive terminal required.');

            return self::FAILURE;
        }

        // Only the explicit CLI option can activate environment provisioning.
        // Read process environment variables even when Laravel config is cached.
        $password = null;

        if ($fromEnvironment) {
            $name = trim((string) getenv('PND_BOOTSTRAP_ADMIN_NAME'));
            $email = Str::lower(trim((string) getenv('PND_BOOTSTRAP_ADMIN_EMAIL')));
            $password = (string) getenv('PND_BOOTSTRAP_ADMIN_PASSWORD');

            if ($name === '' && $email === '' && $password === '') {
                $this->info('No bootstrap credentials supplied. No changes made.');

                return self::SUCCESS;
            }

            if ($name === '' || $email === '' || $password === '') {
                $this->error('All three bootstrap environment variables are required.');

                return self::FAILURE;
            }
        } else {
            $name = trim((string) $this->ask('Super Admin display name'));
            $email = Str::lower(trim((string) $this->ask('Super Admin email')));
        }

        $identity = Validator::make(
            ['name' => $name, 'email' => $email],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255'],
            ],
        );

        if ($identity->fails()) {
            $this->error($identity->errors()->first());

            return self::FAILURE;
        }

        $existing = User::query()->where('role', UserRole::SuperAdmin->value)->first();

        if ($existing) {
            if ($fromEnvironment && Str::lower((string) $existing->email) === $email) {
                $this->info('The requested Super Admin already exists. No changes made.');

                return self::SUCCESS;
            }

            $this->error('A Super Admin account already exists. No changes made.');

            return self::FAILURE;
        }

        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            $this->error('Email already belongs to an account. No changes made.');

            return self::FAILURE;
        }

        if (! $fromEnvironment) {
            $password = (string) $this->secret('Initial password');
            $confirmation = (string) $this->secret('Confirm initial password');

            if (! hash_equals($password, $confirmation)) {
                $this->error('Passwords do not match.');

                return self::FAILURE;
            }
        }

        if ($fromEnvironment && strlen($password) > 72) {
            $this->error('Bootstrap password must not exceed 72 bytes.');

            return self::FAILURE;
        }

        $passwordValidation = Validator::make(
            ['password' => $password],
            [
                'password' => [
                    'required',
                    'string',
                    'min:16',
                    'max:128',
                    'regex:/[a-z]/',
                    'regex:/[A-Z]/',
                    'regex:/[0-9]/',
                    'regex:/[^a-zA-Z0-9]/',
                ],
            ],
        );

        if ($passwordValidation->fails()) {
            $this->error('Password must be 16–128 characters with uppercase, lowercase, number, and symbol.');

            return self::FAILURE;
        }

        if (! $fromEnvironment && ! $this->confirm('Create this Super Admin account?', false)) {
            $this->warn('Provisioning cancelled.');

            return self::SUCCESS;
        }

        try {
            DB::transaction(function () use ($name, $email, $password, $fromEnvironment): void {
                $user = User::query()->create([
                    'name' => $name,
                    'email' => $email,
                    'password' => Hash::make($password),
                    'role' => UserRole::SuperAdmin,
                    'mfa_enabled_at' => null,
                    'mfa_default_method' => 'totp',
                    'mfa_notification_email' => null,
                    'pnd_access_status' => 'Active',
                ]);

                SecurityAuditEvent::query()->create([
                    'user_id' => $user->id,
                    'actor_snapshot' => [
                        'label' => $fromEnvironment ? 'Release environment provisioning' : 'Local console provisioning',
                        'role' => 'system',
                    ],
                    'event_type' => 'SUPER_ADMIN_PROVISIONED',
                    'outcome' => 'Success',
                    'severity' => 'Info',
                    'flagged' => false,
                    'metadata' => [
                        'subject_user_id' => $user->id,
                        'subject_role' => UserRole::SuperAdmin->value,
                        'provisioning_method' => $fromEnvironment ? 'release_environment' : 'interactive_console',
                    ],
                    'occurred_at' => now(),
                ]);
            });
        } catch (Throwable $exception) {
            $this->error('Provisioning failed. Transaction rolled back.');

            return self::FAILURE;
        }

        $this->info('Super Admin account created successfully.');
        $this->line('Authenticator enrollment is required at first login.');

        return self::SUCCESS;
    }
}
