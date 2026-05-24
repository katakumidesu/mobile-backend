<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserStatsService;
use Illuminate\Http\JsonResponse;

class UserController extends Controller
{
    public function __construct(private UserStatsService $stats) {}

    public function show(User $user): JsonResponse
    {
        return response()->json([
            'user' => $this->stats->applicantSummary($user),
        ]);
    }
}
