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
    protected $signature = 'super-admin:provision';

    protected $description = 'Interactively provision a new Super Admin governance account';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Interactive terminal required.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Super Admin display name'));
        $email = Str::lower(trim((string) $this->ask('Super Admin email')));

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

        if (User::query()->where('role', UserRole::SuperAdmin->value)->exists()) {
            $this->error('A Super Admin account already exists. No changes made.');

            return self::FAILURE;
        }

        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            $this->error('Email already belongs to an account. No changes made.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Initial password');
        $confirmation = (string) $this->secret('Confirm initial password');

        if (! hash_equals($password, $confirmation)) {
            $this->error('Passwords do not match.');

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

        if (! $this->confirm('Create this Super Admin account?', false)) {
            $this->warn('Provisioning cancelled.');

            return self::SUCCESS;
        }

        try {
            DB::transaction(function () use ($name, $email, $password): void {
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
                        'label' => 'Local console provisioning',
                        'role' => 'system',
                    ],
                    'event_type' => 'SUPER_ADMIN_PROVISIONED',
                    'outcome' => 'Success',
                    'severity' => 'Info',
                    'flagged' => false,
                    'metadata' => [
                        'subject_user_id' => $user->id,
                        'subject_role' => UserRole::SuperAdmin->value,
                        'provisioning_method' => 'interactive_console',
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
