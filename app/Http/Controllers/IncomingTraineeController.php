<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\MfaLoginChallenge;
use App\Models\MfaTrustedDevice;
use App\Models\User;
use App\Services\Security\SecurityAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class IncomingTraineeController extends Controller
{
    public function __construct(private readonly SecurityAuditService $audit) {}

    public function store(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor?->role === UserRole::Admin, 403);

        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
            'employeeId' => trim((string) $request->input('employeeId')),
        ]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'employeeId' => ['required', 'string', 'max:120', Rule::unique('users', 'employee_or_trainee_id')],
            'position' => ['required', 'string', 'max:160'],
            'department' => ['required', 'string', 'max:160'],
            'startDate' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['required', Rule::in(['Active', 'Inactive'])],
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        if (User::query()->whereRaw('LOWER(email) = ?', [$data['email']])->exists()) {
            throw ValidationException::withMessages(['email' => 'An identity with this email already exists.']);
        }

        $user = DB::transaction(function () use ($request, $actor, $data): User {
            $active = $data['status'] === 'Active';
            $id = (string) Str::uuid();
            $user = new User();
            $user->forceFill([
                'personnel_key' => 'incoming-'.$id,
                'core_person_id' => 'PND-'.$id,
                'employee_or_trainee_id' => $data['employeeId'],
                'name' => $data['name'],
                'email' => $data['email'],
                'position' => $data['position'],
                'department' => $data['department'],
                'role' => UserRole::User,
                'person_type' => 'Trainee',
                'employment_status' => $active ? 'Incoming' : 'Inactive',
                'incoming_status' => $data['status'],
                'incoming_start_date' => $data['startDate'] ?? null,
                'pnd_account_provisioned_at' => $active ? now() : null,
                // The users table also holds personnel identities. Inactive records
                // have an unusable random secret, no provisioned account and no invitation.
                'password' => Hash::make(Str::random(64)),
                'email_verified_at' => null,
                'pnd_access_status' => $data['status'],
                'pnd_access_reason' => $data['reason'],
                'pnd_access_authorized_by' => $actor->name,
                'pnd_access_changed_at' => now(),
                'pnd_access_changed_by' => $actor->id,
            ])->save();
            $this->audit->record($request, 'INCOMING_TRAINEE_CREATED', 'Success', $actor, [
                'subject_user_id' => $user->id,
                'new_status' => $data['status'],
                'account_provisioned' => $active,
                'reason_hash' => hash('sha256', $data['reason']),
            ]);
            return $user;
        });

        return response()->json(['data' => ['databaseId' => $user->id, 'status' => $user->incoming_status]], 201);
    }

    public function updateStatus(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor?->role === UserRole::Admin, 403);
        $data = $request->validate([
            'status' => ['required', Rule::in(['Active', 'Inactive'])],
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $actor, $user, $data): void {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($user->role === UserRole::User && $user->hasPersonnelIdentity()
                && ($user->incoming_status !== null || $user->employment_status === 'Incoming')
                && ! $user->archived_at && ! $user->anonymized_at, 404);

            $previous = $user->incoming_status ?? 'Active';
            $next = $data['status'];
            if ($previous === $next) return;

            $active = $next === 'Active';
            $attributes = [
                'incoming_status' => $next,
                'employment_status' => $active ? 'Incoming' : 'Inactive',
                'pnd_access_status' => $next,
                'pnd_access_reason' => $data['reason'],
                'pnd_access_authorized_by' => $actor->name,
                'pnd_access_changed_at' => now(),
                'pnd_access_changed_by' => $actor->id,
            ];
            if ($active && ! $user->pnd_account_provisioned_at) {
                $attributes['pnd_account_provisioned_at'] = now();
                $attributes['password'] = Hash::make(Str::random(64));
                $attributes['email_verified_at'] = null;
            }
            if (! $active) {
                $attributes['remember_token'] = Str::random(60);
                $attributes['pnd_setup_code_digest'] = null;
                $attributes['pnd_setup_code_expires_at'] = null;
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
                MfaLoginChallenge::query()->where('user_id', $user->id)
                    ->whereIn('status', ['pending', 'approved'])->update(['status' => 'expired']);
                MfaTrustedDevice::query()->where('user_id', $user->id)
                    ->whereNull('revoked_at')->update(['revoked_at' => now()]);
                Password::broker()->deleteToken($user);
            }
            $user->forceFill($attributes)->save();
            $this->audit->record($request, 'INCOMING_TRAINEE_STATUS_CHANGED', 'Success', $actor, [
                'subject_user_id' => $user->id,
                'previous_status' => $previous,
                'new_status' => $next,
                'account_provisioned' => $user->pnd_account_provisioned_at !== null,
                'reason_hash' => hash('sha256', $data['reason']),
            ]);
        });

        return response()->json(['data' => ['databaseId' => $user->id, 'status' => $data['status']]]);
    }
}
