<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Models\Task;
use App\Models\TaskApplication;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\TaskAuthorizationService;
use App\Services\UserStatsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class TaskController extends Controller
{
    public function __construct(
        private TaskAuthorizationService $authz,
        private UserStatsService $stats,
        private NotificationService $notifications,
    ) {}

    /**
     * List tasks. ?mine=1 returns the authenticated user's posted tasks.
     * Default: open marketplace tasks for job seekers.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Task::with('user:id,name')->latest();

        if ($request->boolean('mine')) {
            $query->where('user_id', $request->user()->id);
        } else {
            // Browse: show open and in-progress (occupied) tasks; hide only when completed
            $query->whereIn('status', ['open', 'occupied', 'in_progress']);
        }

        if ($request->filled('category')) {
            $query->where('category', $request->query('category'));
        }

        if ($request->filled('search')) {
            $term = '%'.$request->query('search').'%';
            $query->where(function ($q) use ($term) {
                $q->where('title', 'like', $term)
                    ->orWhere('description', 'like', $term)
                    ->orWhere('location', 'like', $term);
            });
        }

        $tasks = $query->paginate(20);

        return response()->json(
            $this->enrichPaginatedTasks($tasks, $request->user()),
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'location' => ['required', 'string', 'max:255'],
            'deadline' => ['nullable', 'date'],
            'category' => ['nullable', 'string', 'max:100'],
        ]);

        $task = $request->user()->tasks()->create([
            ...$validated,
            'status' => 'open',
        ]);
        $task->load('user:id,name');

        $user = $request->user();

        return response()->json([
            'task' => $task,
            'permissions' => $this->authz->permissionsFor($user, $task),
            'user_application' => null,
            'display_status' => $task->status,
        ], 201);
    }

    public function show(Request $request, Task $task): JsonResponse
    {
        $task->load('user:id,name');
        $user = $request->user();
        $userApplication = $this->authz->userApplicationFor($user, $task);

        return response()->json([
            'task' => $task,
            'permissions' => $this->authz->permissionsFor($user, $task, $userApplication),
            'user_application' => $this->authz->formatUserApplication($userApplication),
            'display_status' => $this->resolveDisplayStatus($task, $userApplication, $user),
            'hired_worker' => $this->hiredWorkerPayload($user, $task),
        ]);
    }

    /**
     * Mark task completed, rate the hired worker, and remove from browse.
     */
    public function complete(Request $request, Task $task): JsonResponse
    {
        $this->authz->assertOwner($request->user(), $task);

        if (! in_array($task->status, ['occupied', 'in_progress'], true)) {
            return response()->json([
                'message' => 'Only occupied tasks can be completed.',
            ], 422);
        }

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $hiredApplication = TaskApplication::where('task_id', $task->id)
            ->where('status', 'accepted')
            ->with('applicant')
            ->first();

        if (! $hiredApplication || ! $hiredApplication->applicant) {
            return response()->json([
                'message' => 'No hired worker found for this task.',
            ], 422);
        }

        $existingReview = Review::where('task_id', $task->id)
            ->where('reviewer_id', $request->user()->id)
            ->exists();

        if ($existingReview) {
            return response()->json([
                'message' => 'You have already completed and reviewed this task.',
            ], 422);
        }

        $review = Review::create([
            'reviewer_id' => $request->user()->id,
            'reviewee_id' => $hiredApplication->user_id,
            'task_id' => $task->id,
            'rating' => $validated['rating'],
            'comment' => $validated['comment'],
        ]);

        $task->status = 'completed';
        $task->save();

        $hiredApplication->load('applicant');
        $this->notifications->notifyTaskCompleted($task, $hiredApplication, (int) $validated['rating']);

        $user = $request->user();
        $userApplication = $this->authz->userApplicationFor($user, $task);

        return response()->json([
            'message' => 'Task completed. Thank you for your review!',
            'task' => $task->fresh(),
            'review' => [
                'id' => $review->id,
                'rating' => $review->rating,
                'comment' => $review->comment,
            ],
            'permissions' => $this->authz->permissionsFor($user, $task, $userApplication),
            'display_status' => $task->status,
        ]);
    }

    public function update(Request $request, Task $task): JsonResponse
    {
        $this->authz->assertOwner($request->user(), $task);

        if (in_array($task->status, ['occupied', 'in_progress', 'completed', 'paid'], true)) {
            return response()->json([
                'message' => 'This task is occupied and can no longer be edited.',
            ], 422);
        }

        $validated = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'string'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'location' => ['sometimes', 'string', 'max:255'],
            'deadline' => ['nullable', 'date'],
            'category' => ['nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'string', 'in:open,occupied,in_progress'],
        ]);

        if (isset($validated['status']) && in_array($validated['status'], ['completed', 'paid'], true)) {
            return response()->json([
                'message' => 'Use Complete Task to finish the job and rate your worker.',
            ], 422);
        }

        $task->update($validated);
        $task->load('user:id,name');

        $user = $request->user();
        $userApplication = $this->authz->userApplicationFor($user, $task);

        return response()->json([
            'task' => $task,
            'permissions' => $this->authz->permissionsFor($user, $task, $userApplication),
            'user_application' => $this->authz->formatUserApplication($userApplication),
            'display_status' => $this->resolveDisplayStatus($task, $userApplication, $user),
            'message' => 'Task updated successfully.',
        ]);
    }

    public function destroy(Request $request, Task $task): JsonResponse
    {
        $this->authz->assertOwner($request->user(), $task);

        if (in_array($task->status, ['occupied', 'in_progress'], true)) {
            return response()->json([
                'message' => 'Cannot delete a task that is occupied.',
            ], 422);
        }

        $task->delete();

        return response()->json([
            'message' => 'Task deleted successfully.',
        ]);
    }

    private function enrichPaginatedTasks(LengthAwarePaginator $paginator, User $user): LengthAwarePaginator
    {
        $taskIds = $paginator->getCollection()->pluck('id');
        $applications = TaskApplication::where('user_id', $user->id)
            ->whereIn('task_id', $taskIds)
            ->get()
            ->keyBy('task_id');

        return $paginator->through(function (Task $task) use ($user, $applications) {
            $userApplication = $applications->get($task->id);

            return [
                ...$task->toArray(),
                'user_application' => $this->authz->formatUserApplication($userApplication),
                'permissions' => $this->authz->permissionsFor($user, $task, $userApplication),
                'display_status' => $this->resolveDisplayStatus($task, $userApplication, $user),
            ];
        });
    }

    private function resolveDisplayStatus(
        Task $task,
        ?TaskApplication $userApplication,
        User $user,
    ): string {
        if ($this->authz->isOwner($user, $task)) {
            return $task->status === 'in_progress' ? 'occupied' : $task->status;
        }

        if ($userApplication) {
            if ($userApplication->status === 'accepted') {
                return 'hired';
            }
            if ($userApplication->status === 'declined') {
                return 'declined';
            }
            if (in_array($userApplication->status, ['applied', 'pending'], true)) {
                return 'applied';
            }
        }

        if (in_array($task->status, ['occupied', 'in_progress'], true)) {
            return 'occupied';
        }

        return $task->status;
    }

    private function hiredWorkerPayload(User $user, Task $task): ?array
    {
        if (! $this->authz->isOwner($user, $task)) {
            return null;
        }

        if (! in_array($task->status, ['occupied', 'in_progress'], true)) {
            return null;
        }

        $hired = TaskApplication::where('task_id', $task->id)
            ->where('status', 'accepted')
            ->with('applicant')
            ->first();

        if (! $hired?->applicant) {
            return null;
        }

        return [
            'application_id' => $hired->id,
            'user' => $this->stats->applicantSummary($hired->applicant),
        ];
    }
}
