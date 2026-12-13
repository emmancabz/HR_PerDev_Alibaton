<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ([
            'CREATE INDEX IF NOT EXISTS pd_review_events_review_occurred_idx ON performance_review_events (performance_review_id, occurred_at)',
            'CREATE INDEX IF NOT EXISTS pd_goal_events_goal_created_idx ON performance_goal_events (performance_goal_id, created_at)',
            'CREATE INDEX IF NOT EXISTS pd_goals_user_cycle_idx ON performance_goals (user_id, performance_cycle_id)',
            'CREATE INDEX IF NOT EXISTS pd_assignments_subject_cycle_active_idx ON performance_review_assignments (subject_user_id, performance_cycle_id, active)',
            'CREATE INDEX IF NOT EXISTS pd_assignments_evaluator_active_subject_idx ON performance_review_assignments (evaluator_user_id, active, subject_user_id)',
            'CREATE INDEX IF NOT EXISTS pd_relationships_report_active_supervisor_idx ON performance_reporting_relationships (direct_report_id, active, supervisor_id)',
            'CREATE INDEX IF NOT EXISTS pd_relationships_supervisor_active_report_idx ON performance_reporting_relationships (supervisor_id, active, direct_report_id)',
            'CREATE INDEX IF NOT EXISTS pd_anonymous_feedback_subject_cycle_idx ON performance_anonymous_feedback (subject_user_id, performance_cycle_id)',
        ] as $statement) {
            DB::statement($statement);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ([
            'pd_review_events_review_occurred_idx',
            'pd_goal_events_goal_created_idx',
            'pd_goals_user_cycle_idx',
            'pd_assignments_subject_cycle_active_idx',
            'pd_assignments_evaluator_active_subject_idx',
            'pd_relationships_report_active_supervisor_idx',
            'pd_relationships_supervisor_active_report_idx',
            'pd_anonymous_feedback_subject_cycle_idx',
        ] as $index) {
            DB::statement('DROP INDEX IF EXISTS '.$index);
        }
    }
};
