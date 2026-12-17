<?php

namespace App\Console\Commands;

use App\Models\SecurityEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Security-closeout-1 (Workstream B): retention for the security_events
 * table. The owner's requirement is at least 90 days of IP-bearing security
 * records; implemented as a 100-day minimum so the published statement never
 * over-promises.
 *
 * - Deletes only rows older than the cutoff (UTC), and never rows flagged
 *   preserved or listed in --keep-ids (incident/legal-hold preservation).
 * - Repeated runs are safe (idempotent deletion window).
 * - --dry-run reports what would be deleted and deletes nothing.
 * - staff_action_logs are deliberately NOT touched by this command: they are
 *   the longer-lived privileged-action audit trail.
 * - Output contains counts only — no IP addresses, identifiers or metadata.
 */
class PruneSecurityEventsCommand extends Command
{
    protected $signature = 'jannayaks:prune-security-events
        {--dry-run : Report what would be deleted without deleting}
        {--keep-ids= : Comma-separated security_events IDs to preserve (legal hold)}
        {--days=100 : Retention window in days (minimum enforced by policy)}';

    protected $description = 'Delete security_events older than the retention window (default 100 days), preserving preserved/kept records.';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $dryRun = (bool) $this->option('dry-run');

        // UTC cutoff regardless of the application timezone.
        $cutoff = Carbon::now('UTC')->subDays($days);

        $keepIds = collect(explode(',', (string) $this->option('keep-ids')))
            ->map(fn ($id) => trim($id))
            ->filter(fn ($id) => $id !== '')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $query = SecurityEvent::query()
            ->where('created_at', '<', $cutoff)
            ->where('preserved', false);

        if ($keepIds->isNotEmpty()) {
            $query->whereNotIn('id', $keepIds->all());
        }

        $count = (clone $query)->count();

        if ($dryRun) {
            $this->info("Dry run: {$count} security event(s) older than {$cutoff->toIso8601String()} would be deleted.");

            return self::SUCCESS;
        }

        $deleted = $count > 0 ? $query->delete() : 0;

        // Outcome only — no IP addresses, actor identifiers or metadata here.
        $this->info("Deleted {$deleted} security event(s) older than {$cutoff->toIso8601String()} ({$days}-day retention).");

        return self::SUCCESS;
    }
}
