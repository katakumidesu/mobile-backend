<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TaskApplication;
use App\Services\UserStatsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private UserStatsService $stats) {}

    public function stats(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'tasks_posted' => $this->stats->tasksPosted($user),
            'tasks_completed' => $this->stats->tasksCompletedAsPoster($user),
            'average_rating' => $this->stats->averageRating($user),
        ]);
    }

    public function recentApplicants(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $applications = TaskApplication::query()
            ->with(['applicant:id,name,avatar_url', 'task:id,title,user_id'])
            ->whereHas('task', fn ($q) => $q->where('user_id', $userId))
            ->latest()
            ->limit(10)
            ->get();

        $applicants = $applications->map(function (TaskApplication $application) {
            $applicant = $application->applicant;

            return [
                'application_id' => $application->id,
                'task_id' => $application->task_id,
                'task_title' => $application->task?->title,
                'worker_id' => $applicant->id,
                'name' => $applicant->name,
                'avatar_url' => $applicant->avatar_url,
                'average_rating' => $this->stats->averageRating($applicant),
                'created_at' => $application->created_at?->toIso8601String(),
            ];
        });

        return response()->json(['applicants' => $applicants]);
    }
}
