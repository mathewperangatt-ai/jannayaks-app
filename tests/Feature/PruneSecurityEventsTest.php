<?php

namespace Tests\Feature;

use App\Models\SecurityEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Security-closeout-1 (Workstream B/D): retention command behaviour.
 * Cutoff precision, preservation, dry-run safety and idempotence, plus the
 * guarantee that staff_action_logs are untouched.
 */
class PruneSecurityEventsTest extends TestCase
{
    use RefreshDatabase;

    public function test_records_younger_than_100_days_remain(): void
    {
        $fresh = SecurityEvent::query()->create(['event_type' => 'auth.login', 'outcome' => 'success']);
        $old = SecurityEvent::query()->create(['event_type' => 'auth.login', 'outcome' => 'success']);
        $old->forceFill(['created_at' => Carbon::now('UTC')->subDays(101)])->save();

        $this->artisan('jannayaks:prune-security-events');

        $this->assertDatabaseHas('security_events', ['id' => $fresh->id]);
        $this->assertDatabaseMissing('security_events', ['id' => $old->id]);
    }

    public function test_cutoff_is_precise_at_the_100_day_boundary(): void
    {
        $justInside = SecurityEvent::query()->create(['event_type' => 'auth.login', 'outcome' => 'success']);
        $justOutside = SecurityEvent::query()->create(['event_type' => 'auth.login', 'outcome' => 'success']);

        // The deletion predicate is created_at < cutoff; a record one second
        // before the cutoff stays, a record one second after it goes.
        $justInside->forceFill(['created_at' => Carbon::now('UTC')->subDays(100)->addSecond()])->save();
        $justOutside->forceFill(['created_at' => Carbon::now('UTC')->subDays(100)->subSecond()])->save();

        $this->artisan('jannayaks:prune-security-events');

        $this->assertDatabaseHas('security_events', ['id' => $justInside->id]);
        $this->assertDatabaseMissing('security_events', ['id' => $justOutside->id]);
    }

    public function test_preserved_records_are_never_deleted(): void
    {
        $held = SecurityEvent::query()->create(['event_type' => 'auth.login', 'outcome' => 'failure', 'preserved' => true]);
        $held->forceFill(['created_at' => Carbon::now('UTC')->subDays(200)])->save();

        $this->artisan('jannayaks:prune-security-events');

        $this->assertDatabaseHas('security_events', ['id' => $held->id], );
    }

    public function test_keep_ids_survive_pruning(): void
    {
        $kept = SecurityEvent::query()->create(['event_type' => 'auth.login', 'outcome' => 'failure']);
        $kept->forceFill(['created_at' => Carbon::now('UTC')->subDays(150)])->save();

        $this->artisan('jannayaks:prune-security-events', ['--keep-ids' => (string) $kept->id]);

        $this->assertDatabaseHas('security_events', ['id' => $kept->id]);
    }

    public function test_dry_run_deletes_nothing(): void
    {
        $old = SecurityEvent::query()->create(['event_type' => 'auth.login', 'outcome' => 'success']);
        $old->forceFill(['created_at' => Carbon::now('UTC')->subDays(101)])->save();

        $this->artisan('jannayaks:prune-security-events', ['--dry-run' => true]);

        $this->assertDatabaseHas('security_events', ['id' => $old->id], );
    }

    public function test_repeated_pruning_is_safe(): void
    {
        $old = SecurityEvent::query()->create(['event_type' => 'auth.login', 'outcome' => 'success']);
        $old->forceFill(['created_at' => Carbon::now('UTC')->subDays(101)])->save();

        $this->artisan('jannayaks:prune-security-events');
        $this->artisan('jannayaks:prune-security-events');
        $this->artisan('jannayaks:prune-security-events');

        $this->assertDatabaseCount('security_events', 0);
    }

    public function test_staff_action_logs_are_untouched(): void
    {
        $staffRows = \DB::table('staff_action_logs')->count();

        $old = SecurityEvent::query()->create(['event_type' => 'auth.login', 'outcome' => 'success']);
        $old->forceFill(['created_at' => Carbon::now('UTC')->subDays(101)])->save();

        $this->artisan('jannayaks:prune-security-events');

        $this->assertSame($staffRows, \DB::table('staff_action_logs')->count(), 'staff_action_logs must never be pruned by this command');
    }
}
