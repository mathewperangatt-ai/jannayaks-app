<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Queued variant of the standard verification-email notification.
 *
 * Delivery happens on the database queue (drained by the worker service), so
 * a mail-provider outage can never fail the registration request itself —
 * the attempt is retried by the queue and, if undeliverable, recorded in
 * failed_jobs for the operator instead of surfacing as an HTTP 500.
 */
class VerifyEmailQueued extends VerifyEmail implements ShouldQueue
{
    use Queueable;
}
