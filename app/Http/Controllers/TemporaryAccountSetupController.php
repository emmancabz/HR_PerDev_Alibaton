<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Services\Personnel\TemporaryAccountSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TemporaryAccountSetupController extends Controller
{
    public function store(Request $request, TemporaryAccountSetup $setup): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor?->role === UserRole::Admin, 403);

        return response()->json(['data' => ['credentials' => $setup->issue($request, $actor)]])
            ->header('Cache-Control', 'no-store, private');
    }
}
