<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class SuperAdminModulesController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(
            $request->user() && app(\App\Services\Governance\RolePermissionService::class)->isAllowed(
                $request->user()->role,
                'view_module_overview'
            ),
            403
        );

        $modules = [
            'Performance' => [
                'performance.performance_reviews' => 'Reviews',
                'performance.performance_goals' => 'Goals',
                'performance.performance_cycles' => 'Cycles',
            ],
            'Competency' => [
                'competency.competency_assessments' => 'Assessments',
                'competency.competency_cycles' => 'Cycles',
                'competency.competency_definitions' => 'Definitions',
            ],
            'Learning' => [
                'learning.learning_courses' => 'Courses',
                'learning.learning_assignments' => 'Assignments',
                'learning.learning_completions' => 'Completions',
            ],
            'Training' => [
                'training.training_programs' => 'Programs',
                'training.training_sessions' => 'Sessions',
                'training.training_enrollments' => 'Enrollments',
            ],
            'Succession' => [
                'succession.succession_critical_positions' => 'Critical Positions',
                'succession.succession_candidates' => 'Candidates',
                'succession.succession_development_plans' => 'Development Plans',
            ],
            'Recognition' => [
                'recognition.recognition_records' => 'Records',
                'recognition.recognition_categories' => 'Categories',
                'recognition.recognition_decisions' => 'Decisions',
            ],
        ];

        $results = [];

        foreach ($modules as $name => $tables) {
            $metrics = [];

            foreach ($tables as $table => $label) {
                try {
                    $metrics[] = [
                        'label' => $label,
                        'count' => DB::table($table)->count(),
                        'available' => true,
                    ];
                } catch (Throwable $exception) {
                    report($exception);

                    $metrics[] = [
                        'label' => $label,
                        'count' => null,
                        'available' => false,
                    ];
                }
            }

            $results[] = [
                'name' => $name,
                'metrics' => $metrics,
            ];
        }

        return response()->json([
            'data' => [
                'modules' => $results,
                'checkedAt' => now()->toIso8601String(),
            ],
        ]);
    }
}
