<?php

namespace App\Listeners;

use App\Support\SecurityEventLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;

/**
 * Workstream A (security-closeout-1): framework authentication events →
 * durable security-event records.
 *
 * - Login (successful sign-in, including remember-me flag).
 * - Failed (failed credential check; the credentials array contains the
 *   password — ONLY the username identifier is read, never any secret).
 * - PasswordReset (successful completion of a reset; the framework event is
 *   fired inside the broker's callback at NewPasswordController).
 *
 * Unauthenticated outcomes are recorded with a null actor. The attempted
 * username is stored as an identifier for abuse investigation — it is not a
 * credential and the password field is never read.
 */
class RecordSecurityEvents
{
    public function handleLogin(Login $event): void
    {
        SecurityEventLogger::record('auth.login', 'success', $event->user?->getAuthIdentifier(), [
            'remember' => (bool) $event->remember,
        ]);
    }

    public function handleFailed(Failed $event): void
    {
        $username = $event->credentials['username'] ?? null;

        SecurityEventLogger::record(
            'auth.login',
            'failure',
            $event->user?->getAuthIdentifier(),
            [
                'attempted_username' => is_string($username) ? mb_substr($username, 0, 64) : null,
            ],
        );
    }

    public function handlePasswordReset(PasswordReset $event): void
    {
        SecurityEventLogger::record('auth.password_reset_complete', 'success', $event->user?->getAuthIdentifier());
    }
}
