<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\Auth\AccountSetupInvitationNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Throwable;
use App\Services\Security\SecurityAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SuperAdminUserController extends Controller
{

    public function store(Request $request, SecurityAuditService $audit): JsonResponse
    {
        abort_unless($request->user()?->role === UserRole::SuperAdmin, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'string', 'email', 'max:255',
                Rule::unique('users', 'email'),
            ],
            'role' => [
                'required',
                Rule::in([
                    UserRole::User->value,
                    UserRole::HR->value,
                    UserRole::Admin->value,
                ]),
            ],
            'department' => ['nullable', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
        ]);

        $email = Str::lower(trim($validated['email']));

        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'email' => 'An account with this email already exists.',
            ]);
        }

        $user = DB::transaction(function () use ($request, $audit, $validated, $email): User {
            $user = User::query()->create([
                'name' => trim($validated['name']),
                'email' => $email,
                'password' => Hash::make(Str::random(64)),
                'role' => $validated['role'],
                'position' => $validated['position'] ?? null,
                'department' => $validated['department'] ?? null,
                'person_type' => 'Administrative account',
                'pnd_access_status' => 'Active',
            ]);

            $audit->record($request, 'ACCOUNT_CREATED', 'Success', $request->user(), [
                'subject_user_id' => $user->id,
                'subject_role' => $user->role->value,
                'creation_source' => 'super_admin',
            ]);

            return $user;
        });

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'setupRequired' => true,
            ],
        ], 201);
    }


    public function sendSetupInvitation(
        Request $request,
        User $user,
        SecurityAuditService $audit
    ): JsonResponse {
        abort_unless($request->user()?->role === UserRole::SuperAdmin, 403);
        abort_if($user->role === UserRole::SuperAdmin, 403);

        if ($user->archived_at !== null || $user->anonymized_at !== null) {
            throw ValidationException::withMessages([
                'account' => 'Archived or anonymized accounts cannot receive invitations.',
            ]);
        }

        if ($user->employment_status === 'Inactive'
            || in_array((string) $user->pnd_access_status, ['Inactive', 'Suspended'], true)) {
            throw ValidationException::withMessages([
                'account' => 'Inactive or suspended accounts cannot receive invitations.',
            ]);
        }

        try {
            $status = Password::broker()->sendResetLink(
                ['email' => $user->email],
                function (User $recipient, string $token): void {
                    Notification::route('mail', $recipient->email)
                        ->notify(new AccountSetupInvitationNotification(
                            $token,
                            $recipient->email,
                        ));
                },
            );
        } catch (Throwable $exception) {
            report($exception);

            $audit->record($request, 'ACCOUNT_SETUP_INVITATION', 'Failed', $request->user(), [
                'subject_user_id' => $user->id,
                'delivery_status' => 'failed',
            ]);

            throw ValidationException::withMessages([
                'email' => 'Invitation could not be sent. Check email delivery configuration.',
            ]);
        }

        if ($status !== Password::RESET_LINK_SENT) {
            $audit->record($request, 'ACCOUNT_SETUP_INVITATION', 'Failed', $request->user(), [
                'subject_user_id' => $user->id,
                'delivery_status' => 'not_sent',
            ]);

            throw ValidationException::withMessages([
                'email' => __($status),
            ]);
        }

        $audit->record($request, 'ACCOUNT_SETUP_INVITATION', 'Success', $request->user(), [
            'subject_user_id' => $user->id,
            'delivery_status' => 'accepted',
        ]);

        return response()->json([
            'data' => [
                'accepted' => true,
                'message' => 'Setup invitation accepted by the configured mail transport.',
            ],
        ]);
    }

    public function update(Request $request, User $user, SecurityAuditService $audit): JsonResponse
    {
        abort_unless($request->user()?->role === UserRole::SuperAdmin, 403);
        abort_if($user->role === UserRole::SuperAdmin, 403);

        if ($user->archived_at !== null || $user->anonymized_at !== null) {
            throw ValidationException::withMessages([
                'account' => 'Archived or anonymized accounts cannot be edited.',
            ]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'department' => ['nullable', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
        ]);

        $email = Str::lower(trim($validated['email']));

        if (User::query()
            ->whereKeyNot($user->id)
            ->whereRaw('LOWER(email) = ?', [$email])
            ->exists()) {
            throw ValidationException::withMessages([
                'email' => 'An account with this email already exists.',
            ]);
        }

        $updated = DB::transaction(function () use ($request, $audit, $user, $validated, $email): User {
            $before = $user->only(['name', 'email', 'department', 'position']);

            $user->fill([
                'name' => trim($validated['name']),
                'email' => $email,
                'department' => $validated['department'] ?? null,
                'position' => $validated['position'] ?? null,
            ]);

            $changes = array_keys($user->getDirty());
            $user->save();

            $audit->record($request, 'ACCOUNT_UPDATED', 'Success', $request->user(), [
                'subject_user_id' => $user->id,
                'changed_fields' => $changes,
                'previous_values' => $before,
            ]);

            return $user->refresh();
        });

        return response()->json([
            'data' => [
                'id' => $updated->id,
                'name' => $updated->name,
                'email' => $updated->email,
                'department' => $updated->department,
                'position' => $updated->position,
            ],
        ]);
    }

    public function changeAccess(
        Request $request,
        User $user,
        SecurityAuditService $audit
    ): JsonResponse {
        $actor = $request->user();

        abort_unless($actor?->role === UserRole::SuperAdmin, 403);
        abort_if($user->role === UserRole::SuperAdmin, 403);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['Active', 'Inactive'])],
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);

        if ($user->archived_at !== null || $user->anonymized_at !== null) {
            throw ValidationException::withMessages([
                'account' => 'Archived or anonymized accounts cannot be changed.',
            ]);
        }

        $previous = (string) ($user->pnd_access_status ?: 'Active');
        $next = $validated['status'];

        if ($next === 'Active' && $user->employment_status === 'Inactive') {
            throw ValidationException::withMessages([
                'account' => 'Inactive personnel cannot receive active P&D access.',
            ]);
        }

        if ($previous === $next) {
            return response()->json([
                'data' => [
                    'id' => $user->id,
                    'status' => $next,
                    'changed' => false,
                ],
            ]);
        }

        DB::transaction(function () use (
            $request, $actor, $user, $audit, $validated, $previous, $next
        ): void {
            $user->forceFill([
                'pnd_access_status' => $next,
                'pnd_access_reason' => $validated['reason'],
                'pnd_access_authorized_by' => $actor->name,
                'pnd_access_changed_at' => now(),
                'pnd_access_changed_by' => $actor->id,
            ])->save();

            if ($next !== 'Active') {
                DB::table('sessions')
                    ->where('user_id', $user->id)
                    ->delete();
            }

            $event = $next === 'Active'
                ? 'ACCOUNT_ACCESS_RESTORED'
                : 'ACCOUNT_ACCESS_DEACTIVATED';

            $audit->record($request, $event, 'Success', $actor, [
                'subject_user_id' => $user->id,
                'previous_status' => $previous,
                'new_status' => $next,
                'reason_hash' => hash('sha256', $validated['reason']),
                'change_source' => 'super_admin',
            ]);
        });

        return response()->json([
            'data' => [
                'id' => $user->id,
                'status' => $next,
                'changed' => true,
            ],
        ]);
    }

    public function changeRole(
        \Illuminate\Http\Request $request,
        \App\Models\User $user,
        \App\Services\Security\SecurityAuditService $audit,
        \App\Support\CanonicalWorkforceReference $workforceReference
    ): \Illuminate\Http\JsonResponse {
        $actor = $request->user();

        abort_unless($actor?->role === \App\Enums\UserRole::SuperAdmin, 403);
        abort_if($user->role === \App\Enums\UserRole::SuperAdmin, 403);

        $validated = $request->validate([
            'role' => [
                'required',
                \Illuminate\Validation\Rule::in(['user', 'hr', 'admin']),
            ],
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);

        if ($user->archived_at || $user->anonymized_at) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'account' => 'Archived or anonymized accounts cannot receive role changes.',
            ]);
        }

        $next = \App\Enums\UserRole::from($validated['role']);
        $previous = $user->role;
        $reference = $workforceReference->person($user->personnel_key);

        $authorizedRole = is_array($reference) && isset($reference['role'])
            ? \App\Enums\UserRole::tryFrom(strtolower((string) $reference['role']))
            : null;

        if (! $authorizedRole || $next !== $authorizedRole) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'role' => 'The requested role must match the authorized canonical workforce record.',
            ]);
        }

        if ($previous === $next) {
            return response()->json([
                'data' => ['id' => $user->id, 'role' => $next->value, 'changed' => false],
            ]);
        }

        \Illuminate\Support\Facades\DB::transaction(function () use (
            $request, $actor, $user, $audit, $previous, $next, $validated
        ): void {
            if ($previous === \App\Enums\UserRole::Admin
                && $next !== \App\Enums\UserRole::Admin) {
                $otherAdmins = \App\Models\User::query()
                    ->whereKeyNot($user->id)
                    ->where('role', \App\Enums\UserRole::Admin->value)
                    ->whereNull('archived_at')
                    ->where('pnd_access_status', 'Active')
                    ->count();

                if ($otherAdmins < 1) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'role' => 'At least one other active Administrator must remain.',
                    ]);
                }
            }

            $user->forceFill(['role' => $next])->save();

            $audit->record($request, 'ACCOUNT_ROLE_CHANGED', 'Success', $actor, [
                'subject_user_id' => $user->id,
                'previous_role' => $previous->value,
                'new_role' => $next->value,
                'reason_hash' => hash('sha256', $validated['reason']),
            ]);
        });

        return response()->json([
            'data' => ['id' => $user->id, 'role' => $next->value, 'changed' => true],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()?->role === UserRole::SuperAdmin,
            403
        );

        $users = User::query()
            ->select([
                'id',
                'name',
                'email',
                'role',
                'position',
                'department',
                'employment_status',
                'pnd_access_status',
                'email_verified_at',
                'mfa_enabled_at',
                'archived_at',
                'created_at',
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'position' => $user->position,
                'department' => $user->department,
                'employmentStatus' => $user->employment_status,
                'accessStatus' => $user->pnd_access_status ?: 'Active',
                'emailVerified' => $user->email_verified_at !== null,
                'mfaEnabled' => $user->mfa_enabled_at !== null,
                'archived' => $user->archived_at !== null,
                'createdAt' => $user->created_at?->toIso8601String(),
            ]);

        return response()->json([
            'data' => [
                'users' => $users,
                'total' => $users->count(),
            ],
        ]);
    }
}
