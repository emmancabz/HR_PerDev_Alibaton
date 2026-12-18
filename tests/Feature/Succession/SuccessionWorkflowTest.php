<?php

namespace Tests\Feature\Succession;

use App\Enums\UserRole;
use App\Models\Succession\ReadinessAssessment;
use App\Models\User;
use App\Services\Succession\SuccessionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SuccessionWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $hr;
    private User $employee;
    private User $candidate;
    private SuccessionService $succession;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->person('admin-succession', UserRole::Admin, 'System Administrator', 'Administration');
        $this->hr = $this->person('hr-succession', UserRole::HR, 'HR Manager', 'Human Resources');
        $this->employee = $this->person('incumbent', UserRole::User, 'Operations Manager', 'Operations');
        $this->candidate = $this->person('candidate', UserRole::User, 'Operations Supervisor', 'Operations');
        $this->succession = app(SuccessionService::class);
    }

    public function test_only_admin_and_hr_may_access_succession_records(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->succession->state($this->candidate);
    }

    public function test_critical_position_requires_a_success_profile_before_activation(): void
    {
        $position = $this->succession->savePosition($this->admin, $this->positionPayload());
        $this->assertDatabaseHas('succession_critical_positions', ['id' => $position->id, 'status' => 'Draft']);
        $this->succession->transitionPosition($this->admin, $position, 'Active');
        $this->assertSame('Active', $position->fresh()->status);
        $this->assertDatabaseHas('succession_audit_events', ['event_type' => 'CriticalPositionStatusChanged', 'actor_id' => $this->admin->id]);
    }

    public function test_candidate_cannot_be_accepted_without_a_finalized_assessment(): void
    {
        [$position, $nomination] = $this->nomination();
        $this->succession->transitionCandidate($this->admin, $nomination, 'Under Review');
        $this->expectException(ValidationException::class);
        $this->succession->transitionCandidate($this->admin, $nomination->fresh(), 'Accepted', 'Succession review approved.');
    }

    public function test_hr_cannot_activate_positions(): void
    {
        $position = $this->succession->savePosition($this->admin, $this->positionPayload());
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $this->succession->transitionPosition($this->hr, $position, 'Active');
    }

    public function test_hr_can_prepare_but_cannot_finalize_readiness(): void
    {
        [, $nomination] = $this->nomination();
        $this->succession->transitionCandidate($this->hr, $nomination, 'Under Review');
        $draft = $this->succession->createAssessment($this->hr, $nomination->fresh(), $this->assessmentPayload());
        $this->expectException(AuthorizationException::class);
        $this->succession->finalizeAssessment($this->hr, $draft);
    }

    public function test_admin_finalizes_hr_review_without_automatic_promotion(): void
    {
        [, $nomination] = $this->nomination();
        $this->succession->transitionCandidate($this->hr, $nomination, 'Under Review');
        $assessment = $this->succession->createAssessment($this->hr, $nomination->fresh(), $this->assessmentPayload());
        $this->succession->finalizeAssessment($this->admin, $assessment);
        $this->succession->transitionCandidate($this->admin, $nomination->fresh(), 'Accepted', 'Finalized evidence supports pipeline inclusion.');

        $this->assertDatabaseHas('succession_readiness_assessments', ['id' => $assessment->id, 'status' => 'Finalized', 'finalized_by' => $this->admin->id]);
        $this->assertDatabaseHas('succession_candidates', ['id' => $nomination->id, 'status' => 'Accepted', 'decided_by' => $this->admin->id]);
        $this->assertSame('user', $this->candidate->fresh()->role->value);
        $this->assertSame('Operations Supervisor', $this->candidate->fresh()->position);
    }

    public function test_finalized_snapshot_is_immutable_and_reopen_creates_a_version(): void
    {
        [, $nomination] = $this->nomination();
        $assessment = $this->succession->createAssessment($this->hr, $nomination, $this->assessmentPayload());
        $this->succession->finalizeAssessment($this->admin, $assessment);
        try {
            $this->succession->updateAssessment($this->hr, $assessment->fresh(), $this->assessmentPayload());
            $this->fail('A finalized readiness snapshot must be immutable.');
        } catch (ValidationException) {
            $replacement = $this->succession->reopenAssessment($this->admin, $assessment->fresh(), 'New finalized source evidence became available.');
            $this->assertSame(2, $replacement->version);
            $this->assertSame($assessment->id, $replacement->supersedes_id);
            $this->assertSame('Draft', $replacement->status);
        }
    }

    public function test_reassessment_rejects_older_versions_and_preserves_finalized_history(): void
    {
        [, $nomination] = $this->nomination();

        $first = $this->succession->createAssessment(
            $this->hr,
            $nomination,
            $this->assessmentPayload()
        );

        $this->succession->finalizeAssessment(
            $this->admin,
            $first
        );

        $originalSnapshot = $first->fresh()->getAttributes();

        $second = $this->succession->reopenAssessment(
            $this->admin,
            $first->fresh(),
            'Scheduled reassessment'
        );

        $this->assertSame(2, $second->version);

        $this->succession->finalizeAssessment(
            $this->admin,
            $second
        );

        try {
            $this->succession->reopenAssessment(
                $this->admin,
                $first->fresh(),
                'Attempt to reopen an older version'
            );

            $this->fail('An older finalized assessment was reopened.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'assessment',
                $exception->errors()
            );
        }

        $third = $this->succession->reopenAssessment(
            $this->admin,
            $second->fresh(),
            'Continue the latest assessment lineage'
        );

        $this->assertSame(3, $third->version);
        $this->assertSame($second->id, $third->supersedes_id);
        $this->assertSame('Draft', $third->status);

        $this->assertSame(
            $originalSnapshot,
            $first->fresh()->getAttributes()
        );

        $this->assertSame(
            'Finalized',
            $second->fresh()->status
        );

        $this->assertSame(
            'Operations Supervisor',
            $this->candidate->fresh()->position
        );
    }

    public function test_development_action_requires_complete_source_reference(): void
    {
        [, $nomination] = $this->nomination();

        $plan = $this->succession->createPlan(
            $this->admin,
            $nomination,
            [
                'title' => 'Leadership development',
                'objective' => 'Improve operational readiness.',
                'ownerId' => $this->hr->id,
            ]
        );

        try {
            $this->succession->saveAction(
                $this->hr,
                $plan,
                [
                    'actionType' => 'Learning',
                    'title' => 'Leadership course',
                    'sourceModule' => null,
                    'sourceRecordId' => 'unidentified-record',
                    'status' => 'Planned',
                ]
            );

            $this->fail('An incomplete source reference was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'sourceModule',
                $exception->errors()
            );
        }

        $this->assertDatabaseCount(
            'succession_development_actions',
            0
        );

        $action = $this->succession->saveAction(
            $this->hr,
            $plan,
            [
                'actionType' => 'Mentoring',
                'title' => 'Supervisor mentoring',
                'status' => 'Planned',
            ]
        );

        $this->assertSame('Planned', $action->status);
        $this->assertDatabaseCount(
            'succession_development_actions',
            1
        );
    }

    public function test_certificate_evidence_remains_owned_by_learning_and_training(): void
    {
        [, $nomination] = $this->nomination();
        $assessment = $this->succession->createAssessment($this->admin, $nomination, $this->assessmentPayload());
        $this->assertSame('Learning', $assessment->learning_snapshot['certificateOwner']);
        $this->assertSame('Training', $assessment->training_snapshot['certificateOwner']);
        $this->assertDatabaseMissing('succession_audit_events', ['event_type' => 'CertificateIssued']);
    }

    private function nomination(): array
    {
        $position = $this->succession->savePosition($this->admin, $this->positionPayload());
        $this->succession->transitionPosition($this->admin, $position, 'Active');
        return [$position, $this->succession->nominate($this->hr, $position->fresh(), $this->candidate->id, 'HR Nomination', 'Candidate has verified role exposure and will undergo governed readiness review.')];
    }

    private function positionPayload(): array
    {
        return [
            'positionTitle' => 'Operations Manager', 'department' => 'Operations', 'criticality' => 'Critical',
            'incumbentId' => $this->employee->id, 'businessImpact' => 'Coordinates operational delivery and safety-sensitive decisions.',
            'vacancyRisk' => 'Single-incumbent dependency.', 'reviewCycleMonths' => 6, 'nextReviewAt' => now()->addMonths(6),
            'requirements' => [['type' => 'Competency', 'label' => 'Operational Leadership', 'targetLevel' => 4, 'required' => true, 'sourceKey' => 'COMP-LEAD', 'sourceVersion' => '1']],
        ];
    }

    private function assessmentPayload(): array
    {
        return ['readinessBand' => 'Ready Soon', 'reviewerSummary' => 'Finalized sources show strong operational readiness with a defined leadership gap.', 'developmentNeeds' => ['Complete the approved leadership intervention'], 'riskFlags' => ['Limited exposure to multi-project planning']];
    }

    private function person(string $key, UserRole $role, string $position, string $department): User
    {
        return User::factory()->create(['personnel_key' => $key, 'core_person_id' => 'CORE-'.strtoupper($key), 'employee_or_trainee_id' => 'PID-'.strtoupper($key), 'role' => $role, 'position' => $position, 'department' => $department, 'person_type' => 'Employee', 'employment_status' => 'Employee']);
    }
}
