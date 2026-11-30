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
 * Wave 3 concurrency: recovery-code consumption is serialized with a
 * SELECT ... FOR UPDATE row lock and a transaction re-read, so the same
 * code cannot be accepted twice even when a second request's view of the
 * account predates the first request's committed consumption.
 *
 * Two genuine PostgreSQL sessions interleave: session A (a registered
 * alternate connection, with committed rows) plays the first concurrent
 * request, and session B (the application's default connection) runs the
 * real SecurityTotpService path. Data is committed rather than wrapped in
 * a transaction so the second session can see it; the class cleans up its
 * own rows in tearDown.
 */
class TotpRecoveryCodeConcurrencyTest extends TestCase
{
    private SecurityTotpService $totp;

    private ?int $adminId = null;

    protected function setUp(): void
    {
        parent::setUp();
        // Keep the schema current without touching rows (no-op when up to
        // date). This class deliberately avoids transaction-wrapping traits:
        // the second PostgreSQL session can only see committed rows.
        $this->artisan('migrate', ['--force' => true]);
        $this->app[\Illuminate\Contracts\Console\Kernel::class]->setArtisan(null);
        $this->totp = app(SecurityTotpService::class);
    }

    protected function tearDown(): void
    {
        if ($this->adminId !== null) {
            StaffActionLog::query()->where('actor_user_id', $this->adminId)->delete();
            User::query()->whereKey($this->adminId)->delete();
            $this->adminId = null;
        }

        // Close the alternate PostgreSQL session so no test failure can
        // leave an idle-in-transaction connection holding schema locks.
        DB::purge('pgsql_second');

        parent::tearDown();
    }

    /**
     * @return array{0: User, 1: array<int, string>} [enrolled admin, plaintext codes]
     */
    private function makeEnrolledAdmin(): array
    {
        $admin = User::factory()->create(['role' => User::ROLE_SECURITY_ADMIN]);
        $this->adminId = $admin->id;
        $enrolled = $this->totp->enroll($admin);
        $admin->refresh();
        $this->totp->confirmEnrollment($admin, (new TwoFactorAuth('Jannayaks'))->getCode($enrolled['secret']));

        return [$admin->refresh(), $enrolled['recovery_codes']];
    }

    /**
     * A second, independent PostgreSQL session against the same test
     * database, standing in for the concurrent HTTP request.
     */
    private function secondSession(): \Illuminate\Database\ConnectionInterface
    {
        config(['database.connections.pgsql_second' => config('database.connections.pgsql')]);
        DB::purge('pgsql_second');

        return DB::connection('pgsql_second');
    }

    /**
     * Request A: acquires the row lock on its own session, consumes the
     * given plaintext code against the locked row (mirroring the locked
     * section of verifyChallenge), and commits — or leaves the transaction
     * open when $commit is false, to model an in-flight request. The
     * finally-guard guarantees the session never leaks an open transaction
     * (a leaked one would block every later schema operation).
     */
    private function consumeAsFirstRequest(\Illuminate\Database\ConnectionInterface $second, User $admin, string $code, bool $commit): void
    {
        $second->beginTransaction();
        try {
            $lockedA = User::on('pgsql_second')->whereKey($admin->getKey())->lockForUpdate()->first();
            $codesA = $lockedA->totp_recovery_codes;
            foreach ($codesA as $index => $hashed) {
                if (is_string($hashed) && password_verify($code, $hashed)) {
                    unset($codesA[$index]);
                    $lockedA->forceFill(['totp_recovery_codes' => array_values($codesA)])->save();
                    break;
                }
            }
            if ($commit) {
                $second->commit();
            }
        } finally {
            if ($second->transactionLevel() > 0) {
                $second->rollBack();
            }
        }
    }

    /**
     * The discriminator for this fix: request B holds a pre-consumption view
     * of the account ($admin was loaded before request A committed) and must
     * be rejected by the locked re-read. The old implementation trusted the
     * stale in-memory list and accepted the code a second time.
     */
    public function test_a_stale_view_cannot_consume_a_code_already_spent_by_a_committed_request(): void
    {
        [$admin, $codes] = $this->makeEnrolledAdmin();
        $second = $this->secondSession();

        // Request A consumes codes[0] and commits.
        $this->consumeAsFirstRequest($second, $admin, $codes[0], commit: true);

        // Request B: stale view, real service path — must be rejected.
        $this->assertFalse(
            $this->totp->verifyChallenge($admin, $codes[0]),
            'A stale view must not consume a code already spent by a committed request.'
        );

        // B consumed nothing: exactly A's single use is reflected.
        $this->assertCount(7, $admin->refresh()->totp_recovery_codes);

        // The spent code stays spent for everyone; the next code works
        // independently.
        $this->assertFalse($this->totp->verifyChallenge($admin, $codes[0]));
        $this->assertTrue($this->totp->verifyChallenge($admin, $codes[1]));
        $this->assertCount(6, $admin->refresh()->totp_recovery_codes);
    }

    /**
     * While an uncommitted consumption holds the row lock, a concurrent
     * attempt either waits, is rejected after the commit (code already
     * spent), or fails on lock timeout — in every case it must not accept
     * the code a second time. A short lock_timeout keeps the test fast; the
     * exception is the timeout, not an acceptance.
     */
    public function test_an_attempt_during_an_uncommitted_consumption_window_cannot_double_accept(): void
    {
        [$admin, $codes] = $this->makeEnrolledAdmin();
        $second = $this->secondSession();

        $second->beginTransaction();
        try {
            // Request A consumes codes[0] but deliberately does NOT commit yet.
            $lockedA = User::on('pgsql_second')->whereKey($admin->getKey())->lockForUpdate()->first();
            $codesA = $lockedA->totp_recovery_codes;
            foreach ($codesA as $index => $hashed) {
                if (is_string($hashed) && password_verify($codes[0], $hashed)) {
                    unset($codesA[$index]);
                    $lockedA->forceFill(['totp_recovery_codes' => array_values($codesA)])->save();
                    break;
                }
            }

            // Request B, serialized behind A's row lock: a short lock_timeout
            // bounds the wait. The expected contention signal is PostgreSQL
            // lock timeout (SQLSTATE 55P03); any other database failure is
            // rethrown so it cannot masquerade as the expected timeout.
            DB::statement('SET lock_timeout = 200');
            $accepted = false;
            $lockTimedOut = false;
            try {
                $accepted = $this->totp->verifyChallenge($admin, $codes[0]);
            } catch (QueryException $e) {
                $errorInfo = is_array($e->errorInfo) ? $e->errorInfo : [];
                $sqlState = is_string($errorInfo[0] ?? null) && $errorInfo[0] !== '' ? $errorInfo[0] : (string) $e->getCode();
                if ($sqlState !== '55P03' && ! str_contains($e->getMessage(), '55P03')) {
                    throw $e;
                }
                $lockTimedOut = true;
            } finally {
                DB::statement('SET lock_timeout = 0');
            }

            $this->assertFalse($accepted, 'The same code cannot be accepted while another consumption holds the row.');
            $this->assertTrue(
                $lockTimedOut,
                'Request B must fail on the PostgreSQL lock timeout (SQLSTATE 55P03) while A holds the row lock.'
            );

            // A's legitimate consumption is committed after B's attempt.
            $second->commit();
        } finally {
            if ($second->transactionLevel() > 0) {
                $second->rollBack();
            }
        }

        // Once A has committed, the code is spent for every later attempt.
        $this->assertFalse($this->totp->verifyChallenge($admin, $codes[0]));
        $this->assertCount(7, $admin->refresh()->totp_recovery_codes);
    }
}
