<?php

use App\Console\Commands\FailStaleAiEditorialRunsCommand;
use App\Console\Commands\ProcessMembershipLifecycleCommand;
use App\Console\Commands\ReconcilePaymentCapturesCommand;
use App\Console\Commands\VerifyProfileIntegrityCommand;
use App\Jobs\EnhanceProfilePhoto;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Membership lifecycle (Phase 15).
| Application registers the schedule here. Production still requires an external
| system cron / platform scheduler to invoke `php artisan schedule:run` regularly.
| Railway (or other) host-side cron is NOT assumed merely because this exists.
*/
$lifecycleAt = (string) config('jannayaks.membership_lifecycle.scheduler.daily_at', '01:15');
$lifecycleTz = (string) config('jannayaks.membership_lifecycle.business_timezone', 'Asia/Kolkata');

Schedule::command(ProcessMembershipLifecycleCommand::class)
    ->dailyAt($lifecycleAt)
    ->timezone($lifecycleTz !== '' ? $lifecycleTz : 'Asia/Kolkata')
    ->withoutOverlapping(120)
    ->name('membership-process-lifecycle');

/*
| Intake expiry (Day 11 erasure of incomplete Online Interview applications).
| Day 1 is the first questionnaire start; erasure becomes due on Day 11.
| InterviewSubmissionDeadline is the single date authority. Manual runs are a
| dry run unless --execute is given; the scheduled run passes it explicitly.
| Same production scheduler service requirement as the membership lifecycle above.
*/
Schedule::command(\App\Console\Commands\ProcessIntakeExpiryCommand::class, ['--execute'])
    ->dailyAt('02:15')
    ->timezone($lifecycleTz !== '' ? $lifecycleTz : 'Asia/Kolkata')
    ->withoutOverlapping(120)
    ->name('intake-expiry');

/*
| Security-closeout-1 (Workstream B): the owner's minimum retention
| requirement for IP-bearing security-event records is 90 days; implemented
| as 100 days. The command evaluates the cutoff in UTC. Preserved rows
| (incident/legal hold) and --keep-ids are never deleted. staff_action_logs
| are deliberately not pruned here.
*/
Schedule::command(\App\Console\Commands\PruneSecurityEventsCommand::class)
    ->dailyAt('02:05')
    ->timezone('UTC')
    ->withoutOverlapping(30)
    ->name('prune-security-events');

/*
| AI editorial generation runs synchronously in the HTTP request. If the process
| dies mid-run (proxy timeout, OOM, redeploy), the ai_editorial_runs row stays
| "running" forever and the per-application partial unique index blocks every
| retry. This sweeper releases those wedges; runs on the production scheduler
| service (see docs/membership-lifecycle-scheduler.md).
*/
Schedule::command(FailStaleAiEditorialRunsCommand::class)
    ->everyFifteenMinutes()
    ->withoutOverlapping(10)
    ->name('fail-stale-ai-editorial-runs');

/*
| Recover a captured Razorpay payment whose webhook retries may have stopped.
| Reads the gateway outside any row lock. Does not cancel open links.
| Runs on the existing scheduler service (php artisan schedule:work).
*/
Schedule::command(ReconcilePaymentCapturesCommand::class)
    ->everyFifteenMinutes()
    ->withoutOverlapping(10)
    ->name('reconcile-payment-captures');

/*
| Published Profile Integrity Monitor (Wave 2C) — REPORT-ONLY watchdog.
| Compares each published profile's live public state against its known-good
| snapshot; records incidents for unexplained differences. Never suspends or
| modifies content in this wave. Scans every eligible published profile; a
| mass-mismatch threshold only raises an alert (see VerifyProfileIntegrityCommand).
| Missing snapshots are reported, not auto-baselined. Runs on the scheduler service.
|
| Cadence: every four hours in Asia/Kolkata (00:00, 04:00, 08:00, 12:00, 16:00,
| 20:00 IST). App timezone remains UTC; do not rely on server local time.
| withoutOverlapping(60) is minutes and only suppresses overlap within one run.
*/
$integrityTz = (string) config('jannayaks.membership_lifecycle.business_timezone', 'Asia/Kolkata');

Schedule::command(VerifyProfileIntegrityCommand::class)
    ->everyFourHours()
    ->timezone($integrityTz !== '' ? $integrityTz : 'Asia/Kolkata')
    ->withoutOverlapping(60)
    ->name('verify-profile-integrity');

/*
| Wave 3 fast-cycle integrity verification. The event-driven observers cover
| application-level changes; these cycles close the gap for changes that
| bypass the application:
|   content — every 5 minutes: canonical public-state diff (direct DB edits).
|   photos  — every 15 minutes: full streamed SHA-256 of primary photo objects
|             (direct R2 writes).
| Enforcement (suspend + notify) fires only on CONFIRMED mismatch while
| integrity mode is 'enforce'; infrastructure failures never suspend. The
| 4-hour watchdog above remains as the independent backup verification.
*/
Schedule::command('jannayaks:integrity-cycle --scope=content')
    ->everyFiveMinutes()
    ->timezone($integrityTz !== '' ? $integrityTz : 'Asia/Kolkata')
    ->withoutOverlapping(4)
    ->name('integrity-cycle-content');

Schedule::command('jannayaks:integrity-cycle --scope=photos')
    ->everyFifteenMinutes()
    ->timezone($integrityTz !== '' ? $integrityTz : 'Asia/Kolkata')
    ->withoutOverlapping(4)
    ->name('integrity-cycle-photos');

/*
| Independent integrity-evidence anchor: a daily out-of-band email with the
| signed-evidence digest (profile IDs, hashes, signature prefixes, incident
| counts — no content, no personal data, no secrets). Keeping successive
| digests lets the owner detect any attempt to rewrite the trusted baseline.
| Recipient: JANNAYAKS_INTEGRITY_EVIDENCE_ANCHOR_EMAIL (owner's separate
| contact address). Skips silently when unset.
*/
Schedule::command('jannayaks:integrity-evidence-digest')
    ->dailyAt('07:30')
    ->timezone($integrityTz !== '' ? $integrityTz : 'Asia/Kolkata')
    ->withoutOverlapping(15)
    ->name('integrity-evidence-digest');

/*
| TEMPORARY weekly contact-numbers export (approved while phone storage is
| being minimised): exports paid applications' contact/WhatsApp numbers to
| the owner by CSV email, then removes them from the live database. See
| ExportContactNumbersCommand for eligibility and safety rules.
*/
Schedule::command('jannayaks:export-contact-numbers')
    ->weeklyOn(1, '9:00')
    ->timezone(config('jannayaks.membership_lifecycle.business_timezone', 'Asia/Kolkata'))
    ->withoutOverlapping(30)
    ->name('export-contact-numbers');

/*
| Photo enhancement is the only queued job (EnhanceProfilePhoto, timeout
| 240 seconds, queue photo-enhancement). Production runs schedule:work and
| has no separate queue-worker service, so this drain is what processes
| that queue. It stops when empty and does not claim the default queue.
| On the sync driver the upload already runs the job inline; this command
| is then an empty drain.
|
| withoutOverlapping() is minutes, not seconds. Five minutes covers
| --max-time=230 plus artisan startup and shutdown. finish() releases the
| mutex when the command exits; the expiry is only the bound after a
| hard kill that cannot run that cleanup.
*/
Schedule::command(sprintf(
    'queue:work %s --queue=%s --stop-when-empty --max-time=230 --tries=1 --max-jobs=10',
    (string) config('queue.default', 'database'),
    EnhanceProfilePhoto::QUEUE_NAME,
))
    ->everyMinute()
    ->withoutOverlapping(5)
    ->name('process-photo-enhancement-queue');

/*
| Encrypted R2 backups (config/backup.php). The command itself checks
| BACKUP_ENABLED, so deploying or registering this schedule never starts
| backups on its own. 03:15 IST daily; the run promotes the verified
| archive to weekly/ (Sundays) and monthly/ (1st) via bucket-side copies.
| Pruning only runs when BACKUP_PRUNE_ENABLED is separately enabled.
*/
Schedule::command('backup:run')
    ->dailyAt('03:15')
    ->timezone('Asia/Kolkata')
    ->withoutOverlapping(60)
    ->name('jannayaks-backup');
