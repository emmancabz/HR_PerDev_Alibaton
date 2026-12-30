<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeClassificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_classification_uses_actual_hire_date_and_six_month_threshold(): void
    {
        $this->travelTo(now('Asia/Manila')->setDate(2027, 1, 15)->setTime(12, 0));
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $employee = User::factory()->create([
            'role' => UserRole::User, 'personnel_key' => 'test-employee',
            'person_type' => 'Employee', 'employment_status' => 'Employee',
        ]);
        $this->assertSame('Hire date not recorded', $employee->employeeClassification());

        $this->actingAs($admin)->patchJson(route('admin.users.hire-date.update', $employee), [
            'hireDate' => '2026-07-16', 'reason' => 'Verified original hire record.',
        ])->assertOk()->assertJsonPath('data.employeeClassification', 'New Employee');
        $this->assertSame('2026-07-16', $employee->fresh()->pnd_hire_date->toDateString());
        $this->assertDatabaseHas('security_audit_events', ['event_type' => 'PERSONNEL_HIRE_DATE_UPDATED', 'user_id' => $admin->id]);
        $this->patchJson(route('admin.users.hire-date.update', $employee), [
            'hireDate' => '2028-01-16', 'reason' => 'Attempted future hire date.',
        ])->assertUnprocessable();
        $this->travel(1)->days();
        $this->assertSame('Existing Employee', $employee->fresh()->employeeClassification());
    }

    public function test_hr_and_ordinary_users_cannot_edit_actual_hire_date(): void
    {
        $employee = User::factory()->create(['role' => UserRole::User, 'personnel_key' => 'test-employee', 'person_type' => 'Employee']);
        foreach ([UserRole::HR, UserRole::User] as $role) {
            $actor = User::factory()->create(['role' => $role]);
            $this->actingAs($actor)->patchJson(route('admin.users.hire-date.update', $employee), [
                'hireDate' => '2026-01-01', 'reason' => 'Unauthorized personnel change.',
            ])->assertForbidden();
        }
        $this->assertNull($employee->fresh()->pnd_hire_date);
    }
}
