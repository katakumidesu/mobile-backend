<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\Task;
use App\Models\TaskApplication;
use App\Models\User;

class NotificationService
{
    public function notifyApplicationSubmitted(Task $task, TaskApplication $application): AppNotification
    {
        /** @var User $poster */
        $poster = $task->user;
        $applicant = $application->applicant;

        return AppNotification::create([
            'user_id' => $poster->id,
            'type' => 'application_submitted',
            'title' => 'New application received',
            'body' => "{$applicant->name} applied to your task: {$task->title}",
            'data' => [
                'task_id' => $task->id,
                'application_id' => $application->id,
                'applicant_id' => $applicant->id,
            ],
        ]);
    }

    public function notifyApplicantHired(Task $task, TaskApplication $application): AppNotification
    {
        $applicant = $application->applicant;

        return AppNotification::create([
            'user_id' => $applicant->id,
            'type' => 'application_hired',
            'title' => 'You were hired!',
            'body' => "You were hired for: {$task->title}",
            'data' => [
                'task_id' => $task->id,
                'application_id' => $application->id,
            ],
        ]);
    }

    public function notifyApplicantRejected(Task $task, TaskApplication $application): AppNotification
    {
        $applicant = $application->applicant;
        $reason = trim((string) $application->rejection_reason);

        return AppNotification::create([
            'user_id' => $applicant->id,
            'type' => 'application_rejected',
            'title' => 'Application rejected',
            'body' => $reason !== ''
                ? "Reason: {$reason}"
                : "Your application for {$task->title} was rejected.",
            'data' => [
                'task_id' => $task->id,
                'application_id' => $application->id,
            ],
        ]);
    }

    public function notifyTaskCompleted(
        Task $task,
        TaskApplication $application,
        int $rating,
    ): AppNotification {
        $worker = $application->applicant;

        return AppNotification::create([
            'user_id' => $worker->id,
            'type' => 'task_completed',
            'title' => 'Task completed',
            'body' => "“{$task->title}” was marked complete. You received a {$rating}-star review.",
            'data' => [
                'task_id' => $task->id,
                'application_id' => $application->id,
            ],
        ]);
    }
}

