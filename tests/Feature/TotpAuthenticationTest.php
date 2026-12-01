<?php

namespace Tests\Feature;

use App\Models\StaffActionLog;
use App\Models\User;
use App\Security\SecurityTotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RobThree\Auth\TwoFactorAuth;
use Tests\TestCase;

/**
 * Wave 3 — mandatory TOTP for the Jannayaks Security Administrator:
 * enrollment gate, per-login challenge, single-use recovery codes,
 * brute-force throttling, and login notifications.
 */
class TotpAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function makeSecurityAdmin(): User
    {
        return User::factory()->create(['role' => User::ROLE_SECURITY_ADMIN]);
    }

    public function test_security_admin_must_enroll_before_panel_access(): void
    {
        $admin = $this->makeSecurityAdmin();

        // The panel is gated until enrollment; the gate points at the
        // read-only enrollment page (no redirect loop).
        $this->actingAs($admin)->get('/admin')->assertRedirect(route('security.totp.enroll'));
        $this->get(route('security.totp.enroll'))->assertOk();

        // The status page is read-only: opening it created no credentials.
        $admin->refresh();
        $this->assertSame('', (string) $admin->totp_secret);
        $this->assertNull($admin->totp_recovery_codes);
        $this->assertNull($admin->totp_enabled_at);

        // Begin (CSRF-protected POST) generates the secret and recovery codes.
        $beginResponse = $this->post(route('security.totp.begin'))->assertOk();
        $secret = $this->parseEnrollmentSecret($beginResponse->getContent());
        $this->assertNotSame('', $secret, 'The begin response must display the setup key.');

        // …as a PENDING enrollment: the account stays untouched until confirm.
        $admin->refresh();
        $this->assertSame('', (string) $admin->totp_secret);
        $this->assertNull($admin->totp_enabled_at);

        // Confirm with the code from the pending secret → enabled.
        $this->post(route('security.totp.confirm'), ['code' => (new TwoFactorAuth('Jannayaks'))->getCode($secret)])
            ->assertRedirect('/admin');
        $admin->refresh();
        $this->assertNotNull($admin->totp_enabled_at);
        $this->assertSame($secret, (string) $admin->totp_secret);
        $this->assertCount(8, $admin->totp_recovery_codes);

        // The panel is now reachable.
        $this->get('/admin')->assertOk();
    }

    public function test_challenge_requires_a_valid_code(): void
    {
        $admin = $this->makeSecurityAdmin();
        $enrolled = $this->totp()->enroll($admin);
        $admin->refresh();
        $this->totp()->confirmEnrollment($admin, (new \RobThree\Auth\TwoFactorAuth('Jannayaks'))->getCode($enrolled['secret']));
        $admin->refresh(); // Sync the instance after the atomic confirm.

        // Enrollment confirms the session; the panel is reachable.
        $this->actingAs($admin)->get('/admin')->assertOk();

        // A new login resets the per-session verification → challenge again.
        auth()->login($admin);
        $this->actingAs($admin)->get('/admin')->assertRedirect(route('security.totp.challenge'));

        $this->actingAs($admin)->post(route('security.totp.verify'), ['code' => '000000'])
            ->assertSessionHasErrors();
        $this->assertFalse($this->totp()->isSessionVerified());

        $code = (new \RobThree\Auth\TwoFactorAuth('Jannayaks'))->getCode((string) $admin->totp_secret);
        $this->actingAs($admin)->post(route('security.totp.verify'), ['code' => $code])
            ->assertRedirect('/admin');
        $this->assertTrue($this->totp()->isSessionVerified());
    }

    public function test_recovery_codes_are_single_use(): void
    {
        $admin = $this->makeSecurityAdmin();
        $enrolled = $this->totp()->enroll($admin);
        $admin->refresh();
        $code = (new \RobThree\Auth\TwoFactorAuth('Jannayaks'))->getCode($enrolled['secret']);
        $this->totp()->confirmEnrollment($admin, $code);
        $admin->refresh(); // Sync the instance after the atomic confirm.

        $recovery = $enrolled['recovery_codes'][0];
        $this->assertTrue($this->totp()->verifyChallenge($admin, $recovery), 'First use works.');
        $this->assertFalse($this->totp()->verifyChallenge($admin, $recovery), 'Second use is rejected.');

        $admin->refresh();
        $this->assertCount(7, $admin->totp_recovery_codes);
    }

    public function test_non_security_admin_roles_are_not_forced(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/admin')->assertOk();
    }

    public function test_new_login_notifies_the_account_and_resets_the_challenge(): void
    {
        $admin = $this->makeSecurityAdmin();
        $enrolled = $this->totp()->enroll($admin);
        $admin->refresh();
        $code = (new \RobThree\Auth\TwoFactorAuth('Jannayaks'))->getCode($enrolled['secret']);
        $this->totp()->confirmEnrollment($admin, $code);
        $admin->refresh(); // Sync the instance after the atomic confirm.
        $this->assertTrue($this->totp()->isSessionVerified());

        // A fresh sign-in (event) resets the per-session verification…
        auth()->login($admin);
        $this->assertFalse($this->totp()->isSessionVerified(), 'Each login must re-challenge.');

        // …and emails a new-sign-in notice to the account itself.
        Mail::assertQueued(\App\Mail\SecurityAdminLoginMail::class, 1);
    }

    /**
     * Regression: the login-time TOTP reset must run inside the login
     * request itself, never on a queue worker. With Queue::fake() the queue
     * never executes anything, so ONLY in-request work can clear the flag —
     * this holds no matter which QUEUE_CONNECTION is configured.
     */
    public function test_a_new_login_clears_totp_verification_synchronously_regardless_of_queue(): void
    {
        Queue::fake();

        $admin = $this->makeSecurityAdmin();
        $enrolled = $this->totp()->enroll($admin);
        $admin->refresh();
        $this->totp()->confirmEnrollment($admin, (new \RobThree\Auth\TwoFactorAuth('Jannayaks'))->getCode($enrolled['secret']));
        $admin->refresh(); // Sync the instance after the atomic confirm.

        // The verified session reaches the panel.
        $this->actingAs($admin)->get('/admin')->assertOk();

        // A new sign-in occurs through the real auth guard, dispatching the
        // real Login event to the registered listener (not a direct listener
        // invocation).
        auth()->login($admin);

        $this->assertFalse(
            $this->totp()->isSessionVerified(),
            'TOTP verification must be cleared synchronously during login, independent of the queue.'
        );

        // A real HTTP request must now be re-challenged by the panel gate.
        $this->actingAs($admin)->get('/admin')->assertRedirect(route('security.totp.challenge'));

        // The audit entry is recorded synchronously with the login…
        $this->assertTrue(
            StaffActionLog::query()
                ->where('action', 'security.security_admin_login')
                ->where('actor_user_id', $admin->id)
                ->exists(),
            'Login audit entry must be recorded synchronously.'
        );

        // …and the notification is dispatched through the queued-mail path.
        Mail::assertQueued(\App\Mail\SecurityAdminLoginMail::class, 1);
    }

    /**
     * Stage 4: GET /security/totp/enroll is read-only for an enrolled
     * administrator — repeated visits never rotate the secret, never touch
     * the recovery codes, never disable the authenticator, and never reveal
     * the active secret or the recovery codes in the response.
     */
    public function test_enrollment_get_is_read_only_for_an_enrolled_admin(): void
    {
        $admin = $this->makeSecurityAdmin();
        $enrolled = $this->totp()->enroll($admin);
        $admin->refresh();
        $this->totp()->confirmEnrollment($admin, (new TwoFactorAuth('Jannayaks'))->getCode($enrolled['secret']));

        $before = $this->credentialState($admin);

        foreach ([1, 2, 3] as $visit) {
            $response = $this->actingAs($admin)->get(route('security.totp.enroll'))->assertOk();

            $admin->refresh();
            $this->assertSame($before, $this->credentialState($admin), "Visit {$visit} must not change credentials.");

            // The status page reveals neither the active secret nor any
            // recovery code.
            $content = $response->getContent();
            $this->assertStringNotContainsString($before['secret'], $content, 'The active secret must not be rendered.');
            foreach ($enrolled['recovery_codes'] as $plainCode) {
                $this->assertStringNotContainsString($plainCode, $content, 'Recovery codes must not be rendered.');
            }
        }
    }

    /**
     * Stage 4: GET /security/totp/enroll is read-only for an administrator
     * who never enrolled: no secret, no codes, no enabled flag — the page
     * only offers the explicit Begin Enrollment action.
     */
    public function test_enrollment_get_is_read_only_for_an_unenrolled_admin(): void
    {
        $admin = $this->makeSecurityAdmin();

        $response = $this->actingAs($admin)->get(route('security.totp.enroll'))->assertOk();

        $admin->refresh();
        $this->assertSame('', (string) $admin->totp_secret);
        $this->assertNull($admin->totp_recovery_codes);
        $this->assertNull($admin->totp_enabled_at);

        $content = $response->getContent();
        $this->assertStringContainsString('Begin enrollment', $content);
        $this->assertStringContainsString(route('security.totp.begin'), $content);
        $this->assertStringNotContainsString('name="code"', $content, 'No confirm form without a begun enrollment.');
    }

    /**
     * Stage 4: replacing an enabled authenticator requires the current
     * password; invalid attempts change nothing.
     */
    public function test_replacement_requires_the_current_password(): void
    {
        [$admin, $enrolled] = $this->makeConfirmedEnrollment();
        $before = $this->credentialState($admin);

        $this->actingAs($admin)->post(route('security.totp.begin'))
            ->assertSessionHasErrors('password');

        $this->post(route('security.totp.begin'), ['password' => 'definitely-not-the-password'])
            ->assertSessionHasErrors('password');

        $admin->refresh();
        $this->assertSame($before, $this->credentialState($admin), 'Failed attempts must not change credentials.');

        // The old authenticator still verifies through the real challenge path.
        $oldCode = (new TwoFactorAuth('Jannayaks'))->getCode($before['secret']);
        $this->assertTrue($this->totp()->verifyChallenge($admin, $oldCode));
    }

    /**
     * Stage 4: a valid replacement is two-phase — beginning never touches
     * the active credentials; the old authenticator keeps verifying until
     * the new secret confirms; after confirmation the new authenticator
     * works, the old codes are invalidated, and the panel is reachable.
     */
    public function test_replacement_keeps_the_old_authenticator_until_the_new_one_confirms(): void
    {
        [$admin, $enrolled] = $this->makeConfirmedEnrollment();
        $oldSecret = (string) $admin->totp_secret;
        $oldCodes = $enrolled['recovery_codes'];
        $before = $this->credentialState($admin);

        $beginResponse = $this->actingAs($admin)
            ->post(route('security.totp.begin'), ['password' => 'password'])
            ->assertOk();
        $newSecret = $this->parseEnrollmentSecret($beginResponse->getContent());
        $this->assertNotSame('', $newSecret);

        // Beginning must not touch the active credentials.
        $admin->refresh();
        $this->assertSame($before, $this->credentialState($admin), 'Beginning a replacement must not change credentials.');

        // The old authenticator still verifies through the real challenge path.
        $oldTotpCode = (new TwoFactorAuth('Jannayaks'))->getCode($oldSecret);
        $r = $this->totp()->verifyChallenge($admin, $oldTotpCode);
        $this->assertTrue($r, 'old authenticator verification failed');

        // Confirming the new secret promotes it and replaces the codes.
        $newTotpCode = (new TwoFactorAuth('Jannayaks'))->getCode($newSecret);
        $this->post(route('security.totp.confirm'), ['code' => $newTotpCode])->assertRedirect('/admin');

        $admin->refresh();
        $this->assertNotNull($admin->totp_enabled_at);
        $this->assertSame($newSecret, (string) $admin->totp_secret);
        $this->assertNotSame($oldSecret, (string) $admin->totp_secret);
        $this->assertCount(8, $admin->totp_recovery_codes);

        // The new authenticator works… (a fresh code, generated at
        // verification time, so a slow test cannot age it out of the window)
        $newTotpCode = (new TwoFactorAuth('Jannayaks'))->getCode((string) $admin->totp_secret);
        $this->assertTrue($this->totp()->verifyChallenge($admin, $newTotpCode));
        // …and the old secret plus the old recovery codes are gone.
        $this->assertFalse($this->totp()->verifyChallenge($admin, $oldTotpCode));
        foreach ($oldCodes as $oldRecoveryCode) {
            $this->assertFalse($this->totp()->verifyChallenge($admin, $oldRecoveryCode));
        }

        $this->get('/admin')->assertOk();
    }

    /**
     * Stage 4: the begin route must run inside the web group so the CSRF
     * middleware (and session/auth middleware) apply to it exactly like the
     * confirm route. Note: PreventRequestForgery short-circuits under
     * APP_ENV=testing, so a live 419 cannot be exercised in feature tests —
     * production always enforces the token.
     */
    public function test_the_begin_route_is_registered_inside_the_csrf_protected_web_group(): void
    {
        $route = app('router')->getRoutes()->getByName('security.totp.begin');

        $this->assertNotNull($route, 'The begin route must exist.');
        $middleware = $route->gatherMiddleware();
        $this->assertContains('web', $middleware, 'The begin route must run inside the web group (CSRF-protected).');
        $this->assertContains('auth', $middleware, 'The begin route must require authentication.');
    }

    /**
     * Stage 4 amendment: even while a replacement is pending, the GET page
     * must not reveal the pending secret, the active secret, or any recovery
     * code — repeated visits included — and must not change credentials. A
     * lost pending setup key requires an explicit new begin.
     */
    public function test_enrollment_get_with_a_pending_replacement_reveals_no_secrets_or_codes(): void
    {
        [$admin, $enrolled] = $this->makeConfirmedEnrollment();
        $before = $this->credentialState($admin);

        $beginResponse = $this->actingAs($admin)
            ->post(route('security.totp.begin'), ['password' => 'password'])
            ->assertOk();
        $pendingSecret = $this->parseEnrollmentSecret($beginResponse->getContent());
        preg_match('/class="codes">([^<]+)</', $beginResponse->getContent(), $codeMatches);
        $pendingCodes = preg_split('/\s+/', trim($codeMatches[1]));

        foreach ([1, 2] as $visit) {
            $response = $this->actingAs($admin)->get(route('security.totp.enroll'))->assertOk();
            $content = $response->getContent();

            $this->assertStringNotContainsString($pendingSecret, $content, "Visit {$visit} must not reveal the pending secret.");
            $this->assertStringNotContainsString($before['secret'], $content, "Visit {$visit} must not reveal the active secret.");
            foreach ($pendingCodes as $plain) {
                $this->assertStringNotContainsString($plain, $content, "Visit {$visit} must not reveal pending recovery codes.");
            }
            foreach ($enrolled['recovery_codes'] as $oldPlain) {
                $this->assertStringNotContainsString($oldPlain, $content, "Visit {$visit} must not reveal old recovery codes.");
            }

            $admin->refresh();
            $this->assertSame($before, $this->credentialState($admin), "Visit {$visit} must not change credentials.");

            // Status and actions remain available: the pending confirm form
            // and the password-gated re-begin.
            $this->assertStringContainsString('name="code"', $content);
            $this->assertStringContainsString('name="password"', $content);
        }

        // The pending enrollment is retained for confirmation.
        $pending = $this->totp()->pendingEnrollment();
        $this->assertNotNull($pending);
        $this->assertSame($pendingSecret, $pending['secret']);
    }

    /**
     * Stage 4 amendment: while a replacement is pending, the old
     * authenticator's code must NOT confirm it (no fallback to the stored
     * secret). The pending enrollment is retained, the active credentials
     * are untouched, and the old authenticator remains usable.
     */
    public function test_an_old_authenticator_code_cannot_confirm_a_pending_replacement(): void
    {
        [$admin, $enrolled] = $this->makeConfirmedEnrollment();
        $before = $this->credentialState($admin);

        $beginResponse = $this->actingAs($admin)
            ->post(route('security.totp.begin'), ['password' => 'password'])
            ->assertOk();
        $pendingSecret = $this->parseEnrollmentSecret($beginResponse->getContent());

        $oldTotpCode = (new TwoFactorAuth('Jannayaks'))->getCode($before['secret']);
        $this->post(route('security.totp.confirm'), ['code' => $oldTotpCode])
            ->assertSessionHasErrors('code');

        // The pending enrollment is retained…
        $pending = $this->totp()->pendingEnrollment();
        $this->assertNotNull($pending);
        $this->assertSame($pendingSecret, $pending['secret']);

        // …the active credentials are untouched…
        $admin->refresh();
        $this->assertSame($before, $this->credentialState($admin));

        // …and the old authenticator remains usable.
        $this->assertTrue($this->totp()->verifyChallenge($admin, $oldTotpCode));
    }

    /**
     * Stage 4 amendment: an invalid pending code retains the pending
     * enrollment and the working old authenticator; the correct pending
     * code then promotes the new credentials and invalidates the old codes.
     */
    public function test_an_invalid_pending_code_retains_the_pending_enrollment_until_a_valid_one_confirms(): void
    {
        [$admin, $enrolled] = $this->makeConfirmedEnrollment();
        $before = $this->credentialState($admin);

        $beginResponse = $this->actingAs($admin)
            ->post(route('security.totp.begin'), ['password' => 'password'])
            ->assertOk();
        $pendingSecret = $this->parseEnrollmentSecret($beginResponse->getContent());
        preg_match('/class="codes">([^<]+)</', $beginResponse->getContent(), $codeMatches);
        $newCodes = preg_split('/\s+/', trim($codeMatches[1]));

        // Invalid pending code: rejected, pending retained, nothing changed.
        $this->post(route('security.totp.confirm'), ['code' => '000000'])
            ->assertSessionHasErrors('code');
        $admin->refresh();
        $this->assertSame($before, $this->credentialState($admin));
        $this->assertNotNull($this->totp()->pendingEnrollment());

        // The old authenticator still works while the replacement is pending.
        $this->assertTrue($this->totp()->verifyChallenge(
            $admin, (new TwoFactorAuth('Jannayaks'))->getCode($before['secret'])
        ));

        // The correct pending code promotes the new credentials.
        $newTotpCode = (new TwoFactorAuth('Jannayaks'))->getCode($pendingSecret);
        $this->post(route('security.totp.confirm'), ['code' => $newTotpCode])->assertRedirect('/admin');

        $admin->refresh();
        $this->assertSame($pendingSecret, (string) $admin->totp_secret);
        $this->assertCount(8, $admin->totp_recovery_codes);

        // New codes work; the old recovery codes are invalidated.
        foreach ($enrolled['recovery_codes'] as $oldPlain) {
            // The promoted codes are fresh hashes: no old code may verify,
            // and none may match any stored hash.
            $this->assertFalse($this->totp()->verifyChallenge($admin, $oldPlain));
            $this->assertFalse(collect($admin->totp_recovery_codes)
                ->contains(fn (string $h): bool => password_verify($oldPlain, $h)));
        }
    }

    private function credentialState(User $admin): array
    {
        return [
            'secret' => (string) $admin->totp_secret,
            'codes' => $admin->totp_recovery_codes,
            'enabled_at' => $admin->totp_enabled_at?->toString(),
        ];
    }

    private function parseEnrollmentSecret(string $content): string
    {
        $content = str_replace("\r\n", "\n", $content);
        preg_match('/<code>([A-Z2-7]{16,})<\/code>/', $content, $matches);

        return $matches[1] ?? '';
    }

    /**
     * An enrolled administrator with confirmed TOTP: [admin, begin payload].
     */
    private function makeConfirmedEnrollment(): array
    {
        $admin = $this->makeSecurityAdmin();
        $enrolled = $this->totp()->enroll($admin);
        $admin->refresh();
        $this->totp()->confirmEnrollment($admin, (new TwoFactorAuth('Jannayaks'))->getCode($enrolled['secret']));

        return [$admin->refresh(), $enrolled];
    }

    public function test_totp_challenge_is_throttled(): void
    {
        $admin = $this->makeSecurityAdmin();
        $enrolled = $this->totp()->enroll($admin);
        $admin->refresh();
        $this->totp()->confirmEnrollment($admin, (new \RobThree\Auth\TwoFactorAuth('Jannayaks'))->getCode($enrolled['secret']));

        $this->actingAs($admin);
        // Warm up the session so the rate-limit key is stable across posts.
        $this->get(route('security.totp.challenge'));
        for ($i = 0; $i < 6; $i++) {
            $this->post(route('security.totp.verify'), ['code' => '000000']);
        }

        $response = $this->post(route('security.totp.verify'), ['code' => '000000']);
        $response->assertSessionHasErrors(['code' => 'Too many attempts. Wait a minute and try again.']);
    }

    private function totp(): SecurityTotpService
    {
        return app(SecurityTotpService::class);
    }
}
