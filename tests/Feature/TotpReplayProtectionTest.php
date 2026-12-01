<?php

namespace Tests\Feature;

use App\Models\User;
use App\Security\SecurityTotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RobThree\Auth\TwoFactorAuth;
use Tests\TestCase;

/**
 * Stage 5 — TOTP replay protection: once a time-step has authenticated an
 * account, the same time-step (and anything older) is rejected, an invalid
 * code consumes nothing, and drift tolerance keeps working. Deterministic:
 * codes are generated for explicit time-slices via getCode($secret, $slice*30),
 * so no test waits for a real 30-second interval.
 */
class TotpReplayProtectionTest extends TestCase
{
    use RefreshDatabase;

    private SecurityTotpService $totp;

    private TwoFactorAuth $tfa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->totp = app(SecurityTotpService::class);
        $this->tfa = new TwoFactorAuth('Jannayaks');
    }

    /**
     * An enrolled + confirmed administrator and the current time-slice.
     *
     * @return array{0: User, 1: string, 2: array<int, string>, 3: int} [admin, secret, plaintext codes, current slice]
     */
    private function makeConfirmedAdmin(): array
    {
        $admin = User::factory()->create(['role' => User::ROLE_SECURITY_ADMIN]);
        $enrolled = $this->totp->enroll($admin);
        $admin->refresh();
        $this->totp->confirmEnrollment($admin, $this->tfa->getCode($enrolled['secret']));

        return [$admin->refresh(), (string) $enrolled['secret'], $enrolled['recovery_codes'], intdiv(time(), 30)];
    }

    public function test_a_valid_totp_code_is_accepted_once_and_stores_the_matched_time_step(): void
    {
        [$admin, $secret, , $slice] = $this->makeConfirmedAdmin();

        $code = $this->tfa->getCode($secret, $slice * 30);
        $this->assertTrue($this->totp->verifyChallenge($admin, $code));

        $admin->refresh();
        $this->assertSame($slice, $admin->totp_last_timestep, 'The matched time-step must be stored.');
        $this->assertNotSame($code, (string) $admin->totp_last_timestep, 'The raw six-digit code must never be stored.');
    }

    public function test_replaying_the_same_code_is_rejected_without_remarking_the_session(): void
    {
        [$admin, $secret, , $slice] = $this->makeConfirmedAdmin();

        $code = $this->tfa->getCode($secret, $slice * 30);
        $this->assertTrue($this->totp->verifyChallenge($admin, $code));

        // Simulate the per-login reset (PR #45): the session is no longer
        // verified and the administrator re-challenges with the same code
        // their authenticator still shows.
        $this->totp->clearSessionVerification();
        $this->assertFalse(
            $this->totp->verifyChallenge($admin, $code),
            'A replayed time-step must be rejected.'
        );
        $this->assertFalse(
            $this->totp->isSessionVerified(),
            'A rejected replay must not mark the session as verified.'
        );

        $admin->refresh();
        $this->assertSame($slice, $admin->totp_last_timestep, 'A replay must not change the stored time-step.');
    }

    public function test_a_later_time_step_is_accepted_and_older_or_equal_ones_are_not(): void
    {
        [$admin, $secret, , $slice] = $this->makeConfirmedAdmin();

        // Drift-earlier code (slice - 1) is accepted (clock-drift tolerance).
        $earlier = $this->tfa->getCode($secret, ($slice - 1) * 30);
        $this->assertTrue($this->totp->verifyChallenge($admin, $earlier));
        $this->assertSame($slice - 1, $admin->refresh()->totp_last_timestep);

        // Replaying the drift-earlier code is rejected even though it is
        // still temporally valid.
        $this->assertFalse($this->totp->verifyChallenge($admin, $earlier));

        // The current step is strictly newer: accepted.
        $current = $this->tfa->getCode($secret, $slice * 30);
        $this->assertTrue($this->totp->verifyChallenge($admin, $current));
        $this->assertSame($slice, $admin->refresh()->totp_last_timestep);

        // Drift-forward code (slice + 1): accepted.
        $later = $this->tfa->getCode($secret, ($slice + 1) * 30);
        $this->assertTrue($this->totp->verifyChallenge($admin, $later));
        $this->assertSame($slice + 1, $admin->refresh()->totp_last_timestep);

        // Replay of the forward-drift code: rejected.
        $this->assertFalse($this->totp->verifyChallenge($admin, $later));
    }

    public function test_an_invalid_code_does_not_consume_a_time_step(): void
    {
        [$admin, $secret, , $slice] = $this->makeConfirmedAdmin();

        $code = $this->tfa->getCode($secret, $slice * 30);
        $this->assertTrue($this->totp->verifyChallenge($admin, $code));
        $this->assertSame($slice, $admin->refresh()->totp_last_timestep);

        // A valid-format code from a DIFFERENT secret: never matches, must
        // not move the stored time-step.
        $otherSecret = (new TwoFactorAuth('Jannayaks'))->createSecret();
        $wrongCode = $this->tfa->getCode($otherSecret, $slice * 30);
        $this->assertFalse($this->totp->verifyChallenge($admin, $wrongCode));
        $this->assertSame($slice, $admin->refresh()->totp_last_timestep);

        // Non-numeric junk: rejected, nothing consumed.
        $this->assertFalse($this->totp->verifyChallenge($admin, 'abc123'));
        $this->assertSame($slice, $admin->refresh()->totp_last_timestep);
    }

    public function test_recovery_code_authentication_is_unaffected_by_time_step_tracking(): void
    {
        [$admin, $secret, $recoveryCodes, $slice] = $this->makeConfirmedAdmin();

        $code = $this->tfa->getCode($secret, $slice * 30);
        $this->assertTrue($this->totp->verifyChallenge($admin, $code));
        $this->assertSame($slice, $admin->refresh()->totp_last_timestep);

        // A recovery code works after TOTP use and does not touch the
        // time-step tracking.
        $this->assertTrue($this->totp->verifyChallenge($admin, $recoveryCodes[0]));
        $this->assertSame($slice, $admin->refresh()->totp_last_timestep);

        // The recovery code remains single-use (PR #47 unchanged).
        $this->assertFalse($this->totp->verifyChallenge($admin, $recoveryCodes[0]));
        $this->assertCount(7, $admin->refresh()->totp_recovery_codes);
    }

    public function test_first_time_enrollment_and_replacement_start_with_clean_replay_tracking(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SECURITY_ADMIN]);

        // First-time enrollment over HTTP: begin → confirm → tracking is
        // clean (null) for the new secret.
        $this->actingAs($admin)->post(route('security.totp.begin'))->assertOk();
        $beginContent = $this->post(route('security.totp.begin'))->getContent();
        preg_match('/<code>([A-Z2-7]{16,})<\/code>/', $beginContent, $m);
        $secret = $m[1];
        $this->assertNotSame('', $secret);

        $this->post(route('security.totp.confirm'), ['code' => $this->tfa->getCode($secret)])
            ->assertRedirect('/admin');
        $admin->refresh();
        $this->assertNotNull($admin->totp_enabled_at);
        $this->assertNull($admin->totp_last_timestep, 'Promotion must reset replay tracking for the new secret.');

        // Replacement: begin (password) → confirm → tracking reset again.
        $this->post(route('security.totp.begin'), ['password' => 'password'])->assertOk();
        $replaceContent = $this->post(route('security.totp.begin'), ['password' => 'password'])->getContent();
        preg_match('/<code>([A-Z2-7]{16,})<\/code>/', $replaceContent, $m2);
        $replacementSecret = $m2[1];

        $this->post(route('security.totp.confirm'), ['code' => $this->tfa->getCode($replacementSecret)])
            ->assertRedirect('/admin');
        $admin->refresh();
        $this->assertSame($replacementSecret, (string) $admin->totp_secret);
        $this->assertNull($admin->totp_last_timestep, 'Replacement must reset replay tracking for the new secret.');
    }

    /**
     * Stage 5 review: the promotion's replay-tracking reset must reach the
     * database even when the confirming request's user model carries a
     * stale in-memory original (the dirty check would skip the null write).
     * A challenge consumption happens BEFORE the promotion; the promotion
     * must still reset the stored step, and the new secret's code must
     * verify fresh afterwards.
     */
    public function test_promotion_resets_tracking_consumed_before_promotion(): void
    {
        [$admin, $secret, , $slice] = $this->makeConfirmedAdmin();

        // A challenge consumption occurs first: last = current slice.
        $code = $this->tfa->getCode($secret, $slice * 30);
        $this->assertTrue($this->totp->verifyChallenge($admin, $code));
        $this->assertSame($slice, $admin->refresh()->totp_last_timestep);

        // Begin a replacement (pending secret in the session; DB untouched)
        // and confirm it with the pending secret's code. The confirming
        // request's user model carries a stale in-memory original, so the
        // reset must be forced at the query level.
        $this->actingAs($admin)->post(route('security.totp.begin'), ['password' => 'password'])->assertOk();
        $beginContent = $this->post(route('security.totp.begin'), ['password' => 'password'])->getContent();
        preg_match('/<code>([A-Z2-7]{16,})<\/code>/', $beginContent, $m);
        $newSecret = $m[1];
        $this->assertNotSame('', $newSecret);

        $this->assertTrue($this->totp->confirmEnrollment($admin, $this->tfa->getCode($newSecret)));

        $admin->refresh();
        $this->assertSame($newSecret, (string) $admin->totp_secret);
        $this->assertNull($admin->totp_last_timestep, 'Promotion must reset the consumed step even with a stale model original.');

        // The new secret verifies fresh: consumption restarts cleanly.
        $newSlice = intdiv(time(), 30);
        $this->assertTrue($this->totp->verifyChallenge($admin, $this->tfa->getCode($newSecret, $newSlice * 30)));
        $this->assertGreaterThanOrEqual($newSlice, $admin->refresh()->totp_last_timestep);
    }

    /**
     * Stage 5 review: the no-pending fallback is only for fresh/reset
     * secrets (totp_enabled_at null). An already-enabled account must not
     * be able to reset its replay tracking through the fallback — not even
     * with a previously consumed code.
     */
    public function test_an_enabled_account_cannot_reset_replay_tracking_via_the_fallback(): void
    {
        [$admin, $secret, , $slice] = $this->makeConfirmedAdmin();

        // Consume the current step at the challenge.
        $code = $this->tfa->getCode($secret, $slice * 30);
        $this->assertTrue($this->totp->verifyChallenge($admin, $code));
        $this->assertSame($slice, $admin->refresh()->totp_last_timestep);

        // The no-pending fallback must refuse to confirm an enabled account.
        $this->assertFalse($this->totp->confirmEnrollment($admin, $code));

        // The consumption survived: the same code cannot be replayed, and
        // the stored step is unchanged.
        $this->assertFalse($this->totp->verifyChallenge($admin, $code), 'The consumed step must stay consumed.');
        $this->assertSame($slice, $admin->refresh()->totp_last_timestep);

        // A later, valid time-step is still accepted (normal operation).
        $later = $this->tfa->getCode($secret, ($slice + 1) * 30);
        $this->assertTrue($this->totp->verifyChallenge($admin, $later));
        $this->assertSame($slice + 1, $admin->refresh()->totp_last_timestep);
    }

    public function test_emergency_reset_totp_resets_replay_tracking(): void
    {
        config([
            'jannayaks.security.integrity.published_profile_admin.email' => 'jannayaks@protonmail.com',
            'jannayaks.security.integrity.recovery_key' => str_repeat('k', 32),
        ]);
        $key = str_repeat('k', 32);

        $this->artisan('jannayaks:security-admin')
            ->expectsQuestion('Enter JANNAYAKS_SECURITY_RECOVERY_KEY', $key)->assertExitCode(0);

        $admin = User::query()->where('email', 'jannayaks@protonmail.com')->firstOrFail();
        $enrolled = $this->totp->enroll($admin);
        $admin->refresh();
        $this->assertTrue($this->totp->confirmEnrollment($admin, $this->tfa->getCode($enrolled['secret'])));
        $admin->refresh();

        $slice = intdiv(time(), 30);
        $code = $this->tfa->getCode($enrolled['secret'], $slice * 30);
        $this->assertTrue($this->totp->verifyChallenge($admin, $code));
        $this->assertSame($slice, $admin->refresh()->totp_last_timestep);

        $this->artisan('jannayaks:security-admin', ['--action' => 'reset-totp'])
            ->expectsQuestion('Enter JANNAYAKS_SECURITY_RECOVERY_KEY', $key)->assertExitCode(0);

        $admin->refresh();
        $this->assertNull($admin->totp_last_timestep, 'Emergency reset must clear replay tracking.');
        $this->assertNull($admin->totp_enabled_at);
        $this->assertCount(8, $admin->totp_recovery_codes);
    }
}
