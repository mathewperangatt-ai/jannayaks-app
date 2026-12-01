<?php

namespace Tests\Feature;

use App\Models\StaffActionLog;
use App\Models\User;
use App\Security\SecurityTotpService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RobThree\Auth\TwoFactorAuth;
use Tests\TestCase;

/**
 * Stage 5 — replay protection under concurrency: two genuine PostgreSQL
 * sessions race for the same TOTP time-step. Request A acquires the row
 * lock and consumes the step (uncommitted); request B runs the REAL
 * verifyChallenge path and must not accept — either it fails on the row
 * lock timeout or, once serialized behind A's commit, it is rejected as a
 * replay. Exactly one acceptance per time-step.
 *
 * Explicit migrate + targeted row cleanup (no transaction-wrapping trait):
 * session A's uncommitted state must be visible to session A's own
 * transaction, and the sessions must be independent.
 */
class TotpReplayConcurrencyTest extends TestCase
{
    private SecurityTotpService $totp;

    private TwoFactorAuth $tfa;

    private ?int $adminId = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true]);
        $this->app[\Illuminate\Contracts\Console\Kernel::class]->setArtisan(null);
        $this->totp = app(SecurityTotpService::class);
        $this->tfa = new TwoFactorAuth('Jannayaks');
    }

    protected function tearDown(): void
    {
        if ($this->adminId !== null) {
            StaffActionLog::query()->where('actor_user_id', $this->adminId)->delete();
            User::query()->whereKey($this->adminId)->delete();
            $this->adminId = null;
        }

        parent::tearDown();
    }

    private function makeEnrolledAdmin(): array
    {
        $admin = User::factory()->create(['role' => User::ROLE_SECURITY_ADMIN]);
        $this->adminId = $admin->id;
        $enrolled = $this->totp->enroll($admin);
        $admin->refresh();
        // Confirm so the account is enabled and challenge verification can run.
        $this->totp->confirmEnrollment($admin, $this->tfa->getCode($enrolled['secret']));

        return [$admin->refresh(), (string) $enrolled['secret']];
    }

    private function secondSession(): \Illuminate\Database\ConnectionInterface
    {
        config(['database.connections.pgsql_second' => config('database.connections.pgsql')]);
        DB::purge('pgsql_second');

        return DB::connection('pgsql_second');
    }

    public function test_simultaneous_attempts_cannot_both_accept_the_same_time_step(): void
    {
        [$admin, $secret] = $this->makeEnrolledAdmin();
        $second = $this->secondSession();

        $slice = intdiv(time(), 30);
        $code = $this->tfa->getCode($secret, $slice * 30);

        // Request A: acquires the row lock and consumes the time-step, but
        // does NOT commit yet — the acceptance is in flight.
        $second->beginTransaction();
        try {
            // Request A: acquires the row lock and consumes the time-step, but
            // does NOT commit yet — the acceptance is in flight.
            $lockedA = User::on('pgsql_second')->whereKey($admin->getKey())->lockForUpdate()->first();

            $this->assertTrue((bool) $this->tfa->verifyCode((string) $lockedA->totp_secret, $code, 1));
            $last = $lockedA->totp_last_timestep;
            $this->assertTrue($last === null || (int) $last < $slice, 'The step must be newer than anything consumed.');
            $lockedA->forceFill(['totp_last_timestep' => $slice])->save();

            // Request B: the real service path, serialized behind A's row lock.
            DB::statement('SET lock_timeout = 200');
            $accepted = false;
            $timedOut = false;
            try {
                $accepted = $this->totp->verifyChallenge($admin, $code);
            } catch (QueryException $e) {
                $errorInfo = is_array($e->errorInfo) ? $e->errorInfo : [];
                $sqlState = is_string($errorInfo[0] ?? null) && $errorInfo[0] !== '' ? $errorInfo[0] : (string) $e->getCode();
                if ($sqlState !== '55P03' && ! str_contains($e->getMessage(), '55P03')) {
                    throw $e; // An unrelated database failure must not pass as the expected timeout.
                }
                $timedOut = true;
            } finally {
                DB::statement('SET lock_timeout = 0');
            }

            $this->assertFalse($accepted, 'Request B must not accept the time-step request A is consuming.');
            $this->assertTrue($timedOut, 'Request B must fail on the PostgreSQL lock timeout (SQLSTATE 55P03) while A holds the row.');

            // A commits: the consumption is authoritative.
            $second->commit();

            // A later retry is rejected as a replay.
            $this->assertFalse($this->totp->verifyChallenge($admin, $code), 'The consumed time-step must be rejected after A commits.');

            $admin->refresh();
            $this->assertSame($slice, $admin->totp_last_timestep);
        } finally {
            // Never leak an open transaction: it would block every later
            // schema operation (migrate:fresh drop) on the testing database.
            if ($second->transactionLevel() > 0) {
                $second->rollBack();
            }
            DB::purge('pgsql_second');
        }
    }
}
