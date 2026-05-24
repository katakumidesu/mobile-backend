<?php

namespace App\Services;

use App\Models\Task;
use App\Models\TaskApplication;
use App\Models\User;

class UserStatsService
{
    public function averageRating(User $user): float
    {
        $avg = $user->reviewsReceived()->avg('rating');

        return $avg ? round((float) $avg, 1) : 0.0;
    }

    public function reviewCount(User $user): int
    {
        return $user->reviewsReceived()->count();
    }

    /**
     * Earnings from completed work (accepted applications on completed tasks).
     */
    public function totalEarned(User $user): float
    {
        return (float) TaskApplication::query()
            ->where('user_id', $user->id)
            ->where('status', 'accepted')
            ->whereHas('task', fn ($q) => $q->where('status', 'completed'))
            ->with('task:id,price')
            ->get()
            ->sum(fn (TaskApplication $app) => (float) ($app->task?->price ?? 0));
    }

    public function tasksDone(User $user): int
    {
        return TaskApplication::query()
            ->where('user_id', $user->id)
            ->where('status', 'accepted')
            ->whereHas('task', fn ($q) => $q->where('status', 'completed'))
            ->count();
    }

    public function successRate(User $user): int
    {
        $total = TaskApplication::where('user_id', $user->id)->count();
        if ($total === 0) {
            return 0;
        }

        $accepted = TaskApplication::where('user_id', $user->id)
            ->whereIn('status', ['accepted'])
            ->count();

        return (int) round(($accepted / $total) * 100);
    }

    public function tasksPosted(User $user): int
    {
        return Task::where('user_id', $user->id)->count();
    }

    public function tasksCompletedAsPoster(User $user): int
    {
        return Task::where('user_id', $user->id)->where('status', 'completed')->count();
    }

    public function profilePayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'avatar_url' => $user->avatar_url,
            'phone' => $user->phone,
            'bio' => $user->bio,
            'location' => $user->location,
            'average_rating' => $this->averageRating($user),
            'review_count' => $this->reviewCount($user),
            'total_earned' => $this->totalEarned($user),
            'tasks_done' => $this->tasksDone($user),
            'success_rate' => $this->successRate($user),
            'tasks_posted' => $this->tasksPosted($user),
            'tasks_completed' => $this->tasksCompletedAsPoster($user),
        ];
    }

    public function applicantSummary(User $applicant): array
    {
        return [
            'id' => $applicant->id,
            'name' => $applicant->name,
            'avatar_url' => $applicant->avatar_url,
            'average_rating' => $this->averageRating($applicant),
            'review_count' => $this->reviewCount($applicant),
            'bio' => $applicant->bio,
            'location' => $applicant->location,
            'tasks_done' => $this->tasksDone($applicant),
            'success_rate' => $this->successRate($applicant),
            'total_earned' => $this->totalEarned($applicant),
        ];
    }
}
