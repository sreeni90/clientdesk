<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Log;

class RegisterUser
{
    /**
     * Registration creates an account only. It never grants workspace membership.
     *
     * @param  array{name: string, email: string, password: string, timezone?: ?string}  $data
     */
    public function handle(array $data): User
    {
        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'timezone' => $data['timezone'] ?? 'UTC',
        ]);

        self::sendVerification($user);

        return $user;
    }

    /** A failed verification email never undoes the saved account. */
    public static function sendVerification(User $user): bool
    {
        try {
            $user->sendEmailVerificationNotification();

            return true;
        } catch (\Throwable $e) {
            Log::warning('Verification email failed', ['user_id' => $user->getKey(), 'error' => class_basename($e)]);

            return false;
        }
    }
}
