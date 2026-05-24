<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserLogin;
use App\Models\UserRegistration;
use Illuminate\Http\Request;

class AuthActivityLogger
{
    public function logRegistration(User $user, Request $request): void
    {
        UserRegistration::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'registered_at' => now(),
        ]);
    }

    public function logLogin(
        string $email,
        Request $request,
        bool $successful,
        ?User $user = null,
    ): void {
        if ($successful && $user) {
            $user->forceFill(['last_login_at' => now()])->save();
        }

        UserLogin::create([
            'user_id' => $user?->id,
            'email' => $email,
            'successful' => $successful,
            'logged_in_at' => now(),
        ]);
    }
}
