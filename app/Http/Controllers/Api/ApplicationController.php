<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\Task;
use App\Models\TaskApplication;
use App\Services\NotificationService;
use App\Services\TaskAuthorizationService;
use App\Services\UserStatsService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApplicationController extends Controller
{
    public function __construct(
        private UserStatsService $stats,
        private TaskAuthorizationService $authz,
        private NotificationService $notifications,
    ) {}

    public function index(Request $request, Task $task): JsonResponse
    {
        $this->authz->assertOwner($request->user(), $task);

        $applications = $task->applications()
            ->with('applicant:id,name,avatar_url')
            ->latest()
            ->get()
            ->map(fn (TaskApplication $app) => [
                'id' => $app->id,
                'task_id' => $app->task_id,
                'message' => $app->message,
                'proposed_price' => $app->proposed_price,
                'status' => $app->status,
                'rejection_reason' => $app->rejection_reason,
                'responded_at' => $app->responded_at?->toIso8601String(),
                'created_at' => $app->created_at?->toIso8601String(),
                'applicant' => $this->stats->applicantSummary($app->applicant),
            ]);

        return response()->json([
            'task' => [
                'id' => $task->id,
                'title' => $task->title,
                'status' => $task->status,
            ],
            'applications' => $applications,
        ]);
    }

    public function store(Request $request, Task $task): JsonResponse
    {
        $user = $request->user();

        if ($this->authz->isOwner($user, $task)) {
            return response()->json([
                'message' => TaskAuthorizationService::MSG_CANNOT_APPLY_OWN,
            ], 403);
        }

        if ($task->status !== 'open') {
            return response()->json([
                'message' => TaskAuthorizationService::MSG_CANNOT_APPLY_CLOSED,
            ], 422);
        }

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'proposed_price' => ['required', 'numeric', 'min:0'],
        ]);

        $existing = $this->authz->userApplicationFor($user, $task);

        if ($existing) {
            return response()->json([
                'message' => TaskAuthorizationService::MSG_ALREADY_APPLIED,
            ], 422);
        }

        $application = TaskApplication::create([
            'task_id' => $task->id,
            'user_id' => $user->id,
            'message' => $validated['message'],
            'proposed_price' => $validated['proposed_price'],
            'status' => 'applied',
        ]);

        $task->load('user:id,name');
        $application->load('applicant:id,name');
        $this->notifications->notifyApplicationSubmitted($task, $application);

        return response()->json([
            'application' => $this->authz->formatUserApplication($application),
            'task' => $task,
            'permissions' => $this->authz->permissionsFor($user, $task, $application),
            'display_status' => 'applied',
            'message' => 'Your application was submitted. Waiting for the poster to review.',
        ], 201);
    }

    /**
     * Hire an applicant for a task (task creator only).
     * - marks application accepted
     * - marks task occupied
     * - rejects other applications as "Position filled"
     */
    public function hire(Request $request, TaskApplication $application): JsonResponse
    {
        $application->load(['task', 'applicant', 'task.user']);
        $task = $application->task;

        $this->authz->assertOwner($request->user(), $task);

        if ($task->status !== 'open') {
            return response()->json(['message' => 'This task is no longer open for hiring.'], 422);
        }

        if (in_array($application->status, ['accepted'], true)) {
            return response()->json(['message' => 'This applicant is already hired.'], 422);
        }

        $now = Carbon::now();

        // Accept chosen application
        $application->status = 'accepted';
        $application->responded_at = $now;
        $application->rejection_reason = null;
        $application->save();

        // Reject everyone else and notify them
        $others = TaskApplication::where('task_id', $task->id)
            ->where('id', '!=', $application->id)
            ->whereNotIn('status', ['declined'])
            ->get();

        foreach ($others as $other) {
            $other->status = 'declined';
            $other->rejection_reason = 'Position filled — another applicant was hired.';
            $other->responded_at = $now;
            $other->save();
            $other->load('applicant');
            $this->notifications->notifyApplicantRejected($task, $other);
        }

        // Mark task as occupied (no longer accepting applicants)
        $task->status = 'occupied';
        $task->save();

        $application->refresh();
        $application->load('applicant');
        $this->notifications->notifyApplicantHired($task, $application);

        return response()->json([
            'message' => 'Applicant hired. Task is now occupied.',
            'task' => $task->fresh(),
        ]);
    }

    /**
     * Reject an applicant (task creator only) with a required reason.
     */
    public function reject(Request $request, TaskApplication $application): JsonResponse
    {
        $application->load(['task', 'applicant', 'task.user']);
        $task = $application->task;

        $this->authz->assertOwner($request->user(), $task);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        if (in_array($application->status, ['accepted'], true)) {
            return response()->json(['message' => 'You cannot reject an accepted applicant.'], 422);
        }

        $application->status = 'declined';
        $application->rejection_reason = $validated['reason'];
        $application->responded_at = Carbon::now();
        $application->save();

        $this->notifications->notifyApplicantRejected($task, $application);

        return response()->json([
            'message' => 'Applicant rejected.',
        ]);
    }

    public function show(Request $request, TaskApplication $application): JsonResponse
    {
        $application->load(['applicant', 'task']);

        $this->authz->assertOwner($request->user(), $application->task);

        return response()->json([
            'application' => [
                'id' => $application->id,
                'message' => $application->message,
                'proposed_price' => $application->proposed_price,
                'status' => $application->status,
                'rejection_reason' => $application->rejection_reason,
                'responded_at' => $application->responded_at?->toIso8601String(),
                'created_at' => $application->created_at?->toIso8601String(),
                'task' => [
                    'id' => $application->task->id,
                    'title' => $application->task->title,
                    'price' => $application->task->price,
                    'status' => $application->task->status,
                ],
                'applicant' => $this->stats->applicantSummary($application->applicant),
            ],
        ]);
    }
}
