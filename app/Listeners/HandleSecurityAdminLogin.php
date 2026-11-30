<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\StaffAuditLogger;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Wave 3 security scaffolding for the Security Administrator:
 *  - every login is audit-logged,
 *  - the TOTP session verification is cleared so each new login requires a
 *    fresh challenge,
 *  - a new-sign-in notification is queued to the account itself.
 *
 * This listener MUST run synchronously inside the login request: it mutates
 * the user's browser session, which a queued worker cannot reach. Only the
 * notification is asynchronous, and a notification (or queue) failure must
 * never fail the login itself — audit failures are deliberately NOT
 * suppressed.
 */
class HandleSecurityAdminLogin
{
    public function __construct(private StaffAuditLogger $audit) {}

    public function handle(Login $event): void
    {
        $user = $event->user;

        if (! $user instanceof User || ! $user->isSecurityAdmin()) {
            return;
        }

        app(\App\Security\SecurityTotpService::class)->clearSessionVerification();

        $this->audit->log(
            action: 'security.security_admin_login',
            subject: $user,
            after: [
                'guard' => $event->guard,
                'remember' => (bool) $event->remember,
            ],
            actor: $user,
        );

        $recipient = trim((string) $user->email);
        if ($recipient !== '') {
            try {
                Mail::to($recipient)->queue(new \App\Mail\SecurityAdminLoginMail(
                    $recipient,
                    now()->timezone('Asia/Kolkata')->format('Y-m-d H:i:s'),
                ));
            } catch (\Throwable $e) {
                Log::error('security_admin_login_notification_not_queued', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
