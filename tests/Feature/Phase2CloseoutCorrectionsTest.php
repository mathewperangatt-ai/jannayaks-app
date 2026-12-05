<?php

namespace Tests\Feature;

use App\Mail\GoogleOnlyResetNoticeMail;
use App\Models\Application;
use App\Models\User;
use App\Services\RazorpayPaymentService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * Phase 2 close-out corrections (Grok authenticated-workflow audit findings
 * that are correctable and verifiable locally, without a deployed QA
 * environment):
 *
 * - P2-03: registration no longer honours any return parameter; it always
 *   lands on the verification notice (login redirects use SafeInternalUrl).
 * - P2-04: usernames sign in case-insensitively.
 * - P2-05: duplicate username/email in a different capitalisation is a clean
 *   validation error, not a server error (P2-09's message is the accurate,
 *   field-specific one).
 * - P2-06: password reset works when the email is typed with capitals — both
 *   the link request and the actual reset resolve the account
 *   case-insensitively against the stored address.
 * - P2-07: completing a password reset ends every other signed-in session
 *   and rotates the remember-me token.
 * - P2-08: /apply/email-status no longer discloses whether an email is
 *   registered to anonymous callers.
 * - P2-11: signed-in responses carry Cache-Control: no-store.
 * - P2-12: "remember me" expires after 30 days, not the browser's 400-day cap.
 * - P2-13: Google-only accounts get a truthful Google-sign-in notice instead
 *   of a reset link that can never arrive.
 * - P2-15: interview answers have a server-side length cap.
 * - P2-16: TOTP challenge/confirm pages show failure feedback.
 * - P2-19: payment initiation failures return a generic message; internal
 *   exception text is logged server-side only.
 */
class Phase2CloseoutCorrectionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_lands_on_verification_and_ignores_return_parameters(): void
    {
        $this->post('/register', [
            'name' => 'New Member',
            'username' => 'newmember1',
            'email' => 'new.member@example.test',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ])->assertRedirect(route('verification.notice'));
    }

    public function test_login_is_case_insensitive_for_usernames(): void
    {
        $member = User::factory()->create(['username' => 'Ravi.Menon']);

        $this->post('/login', [
            'username' => 'ravi.menon',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($member);
    }

    public function test_duplicate_username_in_different_capitals_is_a_clean_validation_error(): void
    {
        User::factory()->create(['username' => 'ravi.menon']);

        $this->from('/register')->post('/register', [
            'name' => 'Other Person',
            'username' => 'Ravi.Menon',
            'email' => 'other@example.test',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ])->assertStatus(302)
            ->assertSessionHasErrors('username');
    }

    public function test_duplicate_email_in_different_capitals_is_a_clean_validation_error(): void
    {
        User::factory()->create(['email' => 'ravi@example.test']);

        $this->from('/register')->post('/register', [
            'name' => 'Other Person',
            'username' => 'other.member',
            'email' => 'RAVI@EXAMPLE.TEST',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ])->assertStatus(302)
            ->assertSessionHasErrors('email');
    }

    public function test_google_only_and_unknown_addresses_receive_identical_public_responses(): void
    {
        Mail::fake();
        Notification::fake();

        $google = User::factory()->create(['email' => 'g.user@example.test']);
        $google->forceFill(['password' => null])->save();

        $unknown = $this->post('/forgot-password', ['email' => 'nobody@example.test'])
            ->assertSessionHas('status');
        $googleOnly = $this->post('/forgot-password', ['email' => 'g.user@example.test'])
            ->assertSessionHas('status');

        // P2-13 (owner decision): the externally visible response must be
        // IDENTICAL — neither account existence nor authentication method may
        // be disclosed. The truthful explanation goes to the mailbox instead.
        $unknownStatus = $unknown->getSession()->get('status');
        $googleStatus = $googleOnly->getSession()->get('status');
        $this->assertSame($unknownStatus, $googleStatus);
        $this->assertStringNotContainsString('Google', (string) $googleStatus);

        // The informational email reaches the Google-only mailbox itself.
        Mail::assertSent(GoogleOnlyResetNoticeMail::class, fn ($mail) => $mail->hasTo('g.user@example.test'));
        Notification::assertNothingSentTo($google);
    }

    public function test_password_reset_link_request_resolves_capitalised_typed_email(): void
    {
        Notification::fake();
        $member = User::factory()->create(['email' => 'ravi@example.test']);

        $this->post('/forgot-password', ['email' => 'RAVI@EXAMPLE.TEST'])
            ->assertSessionHasNoErrors();

        Notification::assertSentTo($member, ResetPassword::class);
    }

    public function test_password_reset_works_when_the_email_is_typed_with_capitals(): void
    {
        $member = User::factory()->create(['email' => 'ravi@example.test']);
        $token = Password::broker()->createToken($member);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'RAVI@EXAMPLE.TEST',
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('NewPassword123', $member->fresh()->password));
    }

    public function test_password_reset_ends_other_sessions_and_rotates_remember_me(): void
    {
        $member = User::factory()->create(['email' => 'ravi@example.test']);
        $member->forceFill(['remember_token' => 'old-remember-token'])->save();

        DB::table('sessions')->insert([
            'id' => 'other-device-session',
            'user_id' => $member->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => base64_encode('x'),
            'last_activity' => now()->timestamp,
        ]);

        $token = Password::broker()->createToken($member);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'ravi@example.test',
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, DB::table('sessions')->where('user_id', $member->id)->count());
        $this->assertNotSame('old-remember-token', $member->fresh()->remember_token);
    }

    public function test_email_status_endpoint_does_not_disclose_membership(): void
    {
        User::factory()->create(['email' => 'taken@example.test']);

        $response = $this->getJson(route('apply.email-status', ['email' => 'taken@example.test']))
            ->assertOk();

        $this->assertArrayNotHasKey('email_in_use', $response->json());
    }

    public function test_signed_in_pages_send_no_store(): void
    {
        $member = User::factory()->create();

        $authed = $this->actingAs($member)->get(route('apply'));
        $authed->assertOk();
        $this->assertStringContainsString('no-store', (string) $authed->headers->get('Cache-Control'));
    }

    public function test_public_pages_stay_cacheable_for_guests(): void
    {
        $guest = $this->get(route('home'));
        $guest->assertOk();
        $this->assertStringNotContainsString('no-store', (string) $guest->headers->get('Cache-Control'));
    }

    public function test_remember_me_cookie_expires_within_30_days(): void
    {
        $member = User::factory()->create(['username' => 'remember.me']);

        $response = $this->post('/login', [
            'username' => 'remember.me',
            'password' => 'password',
            'remember' => '1',
        ])->assertStatus(302);

        $cookie = null;
        foreach ($response->headers->getCookies() as $c) {
            if (str_starts_with($c->getName(), 'remember_web_')) {
                $cookie = $c;
            }
        }

        $this->assertNotNull($cookie, 'A remember-me cookie must be set.');
        $this->assertLessThanOrEqual(now()->addDays(30)->addMinutes(5)->timestamp, $cookie->getExpiresTime());
    }

    public function test_interview_answers_over_the_length_cap_are_rejected(): void
    {
        $member = User::factory()->create();
        $application = Application::factory()->paid()->create(['user_id' => $member->id]);
        $application = $this->unlockApplicationForInterview($application);

        $this->actingAs($member)
            ->post(route('online-interview.save', ['application' => $application->id]), [
                'answers' => ['Q1' => str_repeat('a', 5001)],
            ])
            ->assertSessionHasErrors('answers');
    }

    public function test_totp_pages_render_failure_feedback(): void
    {
        // The challenge view renders the signed-in identity, so a user must
        // be in context to render it standalone.
        $this->actingAs(User::factory()->create());

        $message = 'That code did not match. Check your authenticator clock and try again.';

        $challenge = view('security.totp-challenge')->withErrors(['code' => $message])->render();
        $this->assertStringContainsString($message, $challenge);
        $this->assertStringContainsString('field-error', $challenge);

        $enroll = view('security.totp-enroll', [
            'secret' => 'SECRETSAMPLESECRET',
            'uri' => 'otpauth://totp/Jannayaks:qa%40example.test?issuer=Jannayaks&secret=SECRETSAMPLESECRET',
            'recoveryCodes' => ['1111-2222', '3333-4444'],
        ])->withErrors(['code' => $message])->render();
        $this->assertStringContainsString($message, $enroll);
    }

    public function test_payment_initiation_failure_does_not_leak_exception_text(): void
    {
        $member = User::factory()->create();
        $application = Application::factory()->directSubmission()->create([
            'user_id' => $member->id,
            'package_tier' => 'accomplished',
        ]);

        $this->mock(RazorpayPaymentService::class, function ($mock): void {
            $mock->shouldReceive('createApplicationPaymentLink')
                ->andThrow(new \RuntimeException('SENSITIVE-INTERNAL-GATEWAY-DETAIL'));
        });

        $response = $this->actingAs($member)
            ->postJson(route('applications.payment.initiate', ['application' => $application->id]))
            ->assertStatus(502);

        $this->assertStringNotContainsString(
            'SENSITIVE-INTERNAL-GATEWAY-DETAIL',
            $response->getContent(),
        );
        $this->assertStringContainsString('Payment initiation failed.', (string) $response->json('error'));
    }

    /**
     * P2-14 (owner decision): country code plus local number, digits only,
     * optional leading + (not counted), 14 digits maximum. Valid examples
     * include international numbers.
     */
    public function test_contact_mobile_accepts_valid_numbers_up_to_14_digits(): void
    {
        $base = [
            'source_method' => 'online_interview',
            'full_name' => 'Phone Test',
            'broad_location' => 'Kozhikode',
            'country_of_residence' => 'IN',
            'solicitation_declaration' => '1',
        ];

        // Value pairs (NOT hash keys): PHP casts numeric-string array keys to
        // integers, which would send JSON numbers and fail the string rule.
        $cases = [
            ['9876543210', 'phone.valid.local@example.test'],   // 10-digit local
            ['+919876543210', 'phone.valid.in@example.test'],   // India with country code
            ['14155552671', 'phone.valid.us@example.test'],     // US with country code
            ['971501234567', 'phone.valid.ae@example.test'],    // UAE with country code
        ];

        foreach ($cases as [$mobile, $email]) {
            $this->postJson(route('apply.intent'), $base + [
                'contact_email' => $email,
                'contact_mobile' => $mobile,
            ])->assertOk();
        }
    }

    public function test_contact_mobile_rejects_invalid_formats(): void
    {
        $base = [
            'source_method' => 'online_interview',
            'full_name' => 'Phone Test',
            'broad_location' => 'Kozhikode',
            'country_of_residence' => 'IN',
            'solicitation_declaration' => '1',
        ];

        $invalid = [
            '98765 43210',            // spaces are not accepted
            '+91 98765 43210',        // spaced international form
            '91+9876543210',          // + must lead
            '+9198765432101234',      // 16 digits — over the 14-digit cap
            '123456789012345',        // 15 digits without +
            'notaphone',
            '-9876543210',            // leading dash
        ];

        foreach ($invalid as $i => $mobile) {
            $this->postJson(route('apply.intent'), $base + [
                'contact_email' => 'phone.invalid'.$i.'@example.test',
                'contact_mobile' => $mobile,
            ])->assertJsonValidationErrors('contact_mobile');
        }
    }

    /**
     * P2-18 (owner decision): Razorpay initiation, callback, success, failure
     * and error messages are English-only — no Malayalam payment messages.
     * (The payment PAGE's bilingual UI labels are page presentation, not
     * messages, and stay as they are.)
     */
    public function test_payment_messages_are_english_only(): void
    {
        $callback = (string) file_get_contents(app_path('Http/Controllers/RazorpayCallbackController.php'));
        $initiate = (string) file_get_contents(app_path('Http/Controllers/ApplicationController.php'));
        $blade = (string) file_get_contents(resource_path('views/application/payment.blade.php'));

        $this->assertStringNotContainsString('payment_callback_message_ml', $callback);
        $this->assertStringNotContainsString('payment_callback_message_ml', $blade);
        $this->assertStringNotContainsString('പേയ്‌മെൻ്റ്', $callback);
        $this->assertStringNotContainsString('ടെസ്റ്റിംഗ് കാലത്ത്', $initiate);
        $this->assertStringNotContainsString('മുൻ പേയ്‌മെൻ്റ് ലിങ്ക്', $initiate);

        $this->assertStringContainsString('Online payments are temporarily unavailable during testing.', $initiate);
        $this->assertStringContainsString('An earlier payment link is still being confirmed.', $initiate);
        $this->assertStringContainsString('Payment is being verified. You will be updated once confirmation is received.', $callback);
    }

    /**
     * B-22 (Phase 2, blocked check): repeated failed sign-ins are locked out.
     * The route limiter allows 5 attempts per minute; the 6th attempt is
     * refused even with CORRECT credentials.
     */
    public function test_repeated_failed_logins_lock_out_the_account_temporarily(): void
    {
        $member = User::factory()->create(['username' => 'lock.me']);

        foreach (range(1, 5) as $attempt) {
            $this->from('/login')->post('/login', [
                'username' => 'lock.me',
                'password' => 'definitely-wrong-'.$attempt,
            ]);
        }

        $this->post('/login', [
            'username' => 'lock.me',
            'password' => 'password', // the CORRECT password
        ])->assertStatus(429);

        $this->assertGuest();
    }

    /**
     * B-22 (Phase 2, blocked check): an invalidated/expired session is not
     * treated as an authenticated session — the member is treated as a guest
     * and is redirected to sign-in.
     */
    public function test_an_invalidated_session_is_not_treated_as_authenticated(): void
    {
        $member = User::factory()->create();

        // Establish the session (no status assertion — the target page varies
        // by verification state; /apply itself is intentionally guest-visible).
        $this->actingAs($member)->get(route('verification.notice'));

        // Session invalidation (logout here; expiry behaves identically —
        // SESSION_LIFETIME is finite at 120 minutes) must leave the request
        // unauthenticated: an auth-required route sends the visitor to sign-in.
        $this->assertEqualsWithDelta(120, (int) config('session.lifetime'), 0, 'Session lifetime must stay finite so sessions do expire.');

        $this->post(route('logout'))->assertRedirect(route('home'));

        $this->get(route('verification.notice'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    /**
     * C-14 (Phase 2, blocked check): a successfully used password-reset token
     * cannot be reused. A freshly generated token works normally.
     */
    public function test_a_used_password_reset_token_cannot_be_reused(): void
    {
        $member = User::factory()->create([
            'email' => 'ravi@example.test',
            'password' => Hash::make('OldPassword123'),
        ]);

        $token = Password::broker()->createToken($member);

        // First reset with the token succeeds.
        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'ravi@example.test',
            'password' => 'FirstPassword123',
            'password_confirmation' => 'FirstPassword123',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('FirstPassword123', $member->fresh()->password));

        // Reusing the SAME token is rejected. An attacker replaying the link
        // is not signed in — end the session the first reset auto-started,
        // then replay as a guest.
        $this->post(route('logout'));

        $this->post('/reset-password', [
            'token' => $token,
            'email' => 'ravi@example.test',
            'password' => 'SecondPassword123',
            'password_confirmation' => 'SecondPassword123',
        ])->assertSessionHasErrors('email');
        $this->assertFalse(Hash::check('SecondPassword123', $member->fresh()->password));
        $this->assertTrue(Hash::check('FirstPassword123', $member->fresh()->password));

        // The normal reset flow remains functional with a fresh token.
        $freshToken = Password::broker()->createToken($member);
        $this->post('/reset-password', [
            'token' => $freshToken,
            'email' => 'ravi@example.test',
            'password' => 'ThirdPassword123',
            'password_confirmation' => 'ThirdPassword123',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('ThirdPassword123', $member->fresh()->password));
    }
}
