<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class CanonicalPersonnelSeeder extends Seeder
{
    public function run(): void
    {
        $catalog = collect(config('personnel'));

        if ($catalog->isEmpty() || $catalog->pluck('personnel_key')->duplicates()->isNotEmpty()
            || $catalog->pluck('core_person_id')->duplicates()->isNotEmpty()
            || $catalog->pluck('employee_or_trainee_id')->duplicates()->isNotEmpty()
            || $catalog->pluck('email')->duplicates()->isNotEmpty()) {
            throw new RuntimeException('Canonical personnel catalog is empty or contains duplicate identity fields.');
        }

        foreach ($catalog as $person) {
            $user = User::query()->firstOrNew(['personnel_key' => $person['personnel_key']]);
            $user->fill([
                'core_person_id' => $person['core_person_id'],
                'employee_or_trainee_id' => $person['employee_or_trainee_id'],
                'name' => $person['name'],
                'email' => $person['email'],
                'role' => $person['role'],
                'position' => $person['position'],
                'department' => $person['department'],
                'person_type' => $person['person_type'],
                'evaluator_capable' => $person['evaluator_capable'],
            ]);
            if (! $user->exists) {
                $user->employment_status = $person['employment_status'];
                $active = $person['employment_status'] !== 'Inactive';
                $user->pnd_access_status = $active ? 'Active' : 'Inactive';
                $user->pnd_account_provisioned_at = $active ? now() : null;
                // New real accounts must set their own password via account setup.
                $user->password = Hash::make(Str::random(64));
            }
            $user->save();
        }

        $users = User::query()->canonicalPersonnel()->get()->keyBy('personnel_key');
        foreach ($catalog as $person) {
            $user = $users->get($person['personnel_key']);
            $manager = $person['manager_key'] ? $users->get($person['manager_key']) : null;
            $user?->forceFill(['manager_id' => $manager?->id])->save();
        }
    }
}
