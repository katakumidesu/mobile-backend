<?php

namespace Database\Seeders;

use App\Models\Review;
use App\Models\Task;
use App\Models\TaskApplication;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $poster = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => Hash::make('password'),
            'avatar_url' => '👤',
            'phone' => '+63 912 000 0000',
            'bio' => 'Task poster on T-Quest',
            'location' => 'Manila, Philippines',
        ]);

        $mike = User::create([
            'name' => 'Mike Reyes',
            'email' => 'mike@example.com',
            'password' => Hash::make('password'),
            'avatar_url' => '👨‍💼',
            'bio' => 'Expert in house cleaning & moving',
            'location' => 'Quezon City, Philippines',
        ]);

        $sarah = User::create([
            'name' => 'Sarah Cruz',
            'email' => 'sarah@example.com',
            'password' => Hash::make('password'),
            'avatar_url' => '👩‍💼',
            'bio' => 'Reliable delivery and errands specialist',
            'location' => 'Makati, Philippines',
        ]);

        $james = User::create([
            'name' => 'James Wilson',
            'email' => 'james@example.com',
            'password' => Hash::make('password'),
            'avatar_url' => '👨',
            'bio' => 'Tech support and handyman services',
            'location' => 'Pasig, Philippines',
        ]);

        foreach ([$mike, $sarah, $james] as $worker) {
            Review::create([
                'reviewer_id' => $poster->id,
                'reviewee_id' => $worker->id,
                'rating' => $worker->id === $mike->id ? 5 : ($worker->id === $sarah->id ? 5 : 4),
                'comment' => 'Great work!',
            ]);
            Review::create([
                'reviewer_id' => $poster->id,
                'reviewee_id' => $worker->id,
                'rating' => 5,
                'comment' => 'Highly recommended.',
            ]);
        }

        $task1 = Task::create([
            'user_id' => $poster->id,
            'title' => 'House Cleaning Service',
            'description' => 'Deep clean a 2-bedroom apartment.',
            'price' => 1500,
            'location' => 'Manila',
            'status' => 'open',
            'category' => 'Cleaning',
        ]);

        $task2 = Task::create([
            'user_id' => $poster->id,
            'title' => 'Grocery Delivery',
            'description' => 'Pick up groceries from SM Megamall.',
            'price' => 350,
            'location' => 'Mandaluyong',
            'status' => 'open',
            'category' => 'Delivery',
        ]);

        $completedTask = Task::create([
            'user_id' => $poster->id,
            'title' => 'Furniture Assembly',
            'description' => 'Assemble IKEA desk and chair.',
            'price' => 800,
            'location' => 'Manila',
            'status' => 'completed',
            'category' => 'Moving',
        ]);

        TaskApplication::create([
            'task_id' => $task1->id,
            'user_id' => $mike->id,
            'message' => 'I have 2 years of experience in house cleaning.',
            'proposed_price' => 1400,
            'status' => 'applied',
        ]);

        TaskApplication::create([
            'task_id' => $task1->id,
            'user_id' => $sarah->id,
            'message' => 'I can complete this within your timeline.',
            'proposed_price' => 1350,
            'status' => 'applied',
        ]);

        TaskApplication::create([
            'task_id' => $task2->id,
            'user_id' => $james->id,
            'message' => 'Ready to start immediately.',
            'proposed_price' => 350,
            'status' => 'applied',
        ]);

        TaskApplication::create([
            'task_id' => $completedTask->id,
            'user_id' => $mike->id,
            'message' => 'Completed similar jobs before.',
            'proposed_price' => 750,
            'status' => 'accepted',
        ]);
    }
}
