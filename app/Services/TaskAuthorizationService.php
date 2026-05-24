<?php

namespace App\Services;

use App\Models\Task;
use App\Models\TaskApplication;
use App\Models\User;

class TaskAuthorizationService
{
    public const MSG_NOT_OWNER = 'You do not have permission to modify this task. Only the task creator can edit, update, or delete it.';

    public const MSG_CANNOT_APPLY_OWN = 'You cannot apply to a task you posted. Browse other tasks to find work.';

    public const MSG_CANNOT_APPLY_CLOSED = 'This task is no longer accepting applications.';

    public const MSG_ALREADY_APPLIED = 'You have already applied for this task.';

    public function isOwner(User $user, Task $task): bool
    {
        return (int) $task->user_id === (int) $user->id;
    }

    public function permissionsFor(
        User $user,
        Task $task,
        ?TaskApplication $userApplication = null,
    ): array {
        $isOwner = $this->isOwner($user, $task);
        $locked = in_array($task->status, ['occupied', 'in_progress', 'completed', 'paid'], true);
        $hasApplied = $userApplication !== null;
        $appStatus = $userApplication?->status;

        return [
            'is_owner' => $isOwner,
            'role' => $isOwner ? 'creator' : 'applicant',
            'can_edit' => $isOwner && ! $locked,
            'can_delete' => $isOwner && ! $locked,
            'can_update_status' => $isOwner,
            'can_view_applications' => $isOwner,
            'can_complete' => $isOwner && in_array($task->status, ['occupied', 'in_progress'], true),
            'can_apply' => ! $isOwner && $task->status === 'open' && ! $hasApplied,
            'has_applied' => $hasApplied,
            'application_status' => $appStatus,
            'is_hired' => $appStatus === 'accepted',
            'is_declined' => $appStatus === 'declined',
        ];
    }

    public function formatUserApplication(?TaskApplication $application): ?array
    {
        if (! $application) {
            return null;
        }

        return [
            'id' => $application->id,
            'status' => $application->status,
            'proposed_price' => $application->proposed_price,
            'message' => $application->message,
            'rejection_reason' => $application->rejection_reason,
            'responded_at' => $application->responded_at?->toIso8601String(),
            'created_at' => $application->created_at?->toIso8601String(),
        ];
    }

    public function userApplicationFor(User $user, Task $task): ?TaskApplication
    {
        return TaskApplication::where('task_id', $task->id)
            ->where('user_id', $user->id)
            ->first();
    }

    public function assertOwner(User $user, Task $task): void
    {
        if (! $this->isOwner($user, $task)) {
            abort(403, self::MSG_NOT_OWNER);
        }
    }
}
