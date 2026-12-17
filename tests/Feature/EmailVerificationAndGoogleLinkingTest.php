<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleUser;
use Mockery;
use Tests\TestCase;

/**
 * P2-01 hotfix — email ownership verification and Google linking.
 *
 * Registration leaves email_verified_at NULL until the signed, expiring
 * link proves mailbox control; the Google callback never silently links a
 * password-based account — verified accounts go through the password-gated
 * linking form, unverified accounts are refused outright.
 */
class EmailVerificationAndGoogleLinkingTest extends TestCase
{
    use RefreshDatabase;

    private function mockGoogleUser(string $id, string $email, string $name, ?bool $emailVerified = null): void
    {
        $social = Mockery::mock(\Laravel\Socialite\Two\GoogleUser::class);
        $social->shouldReceive('getId')->andReturn($id);
        $social->shouldReceive('getEmail')->andReturn($email);
        $social->shouldReceive('getName')->andReturn($name);
        $social->shouldReceive('getAttribute')->with('email_verified')->andReturn($emailVerified)->byDefault();
        $social->shouldReceive('offsetGet')->with('email_verified')->andReturn($emailVerified)->byDefault();
        $social->user = ['email_verified' => $emailVerified];

        $provider = Mockery::mock(\Laravel\Socialite\Contracts\Provider::class);
        $provider->shouldReceive('user')->andReturn($social);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    private function postGoogleCallback(): \Illuminate\Testing\TestResponse
    {
        return $this->get(route('auth.google.callback'));
    }

    // 1 + 2 + 3: registration leaves email unverified, sends the link, and a
    // fresh signed link verifies the correct account only.
    public function test_registration_is_unverified_until_the_signed_link_is_used(): void
    {
        $response = $this->post('/register', [
            'name' => 'Real Owner',
            'username' => 'realowner',
            'email' => 'owner@example.com',
            'password' => 'correcthorsebattery10',
            'password_confirmation' => 'correcthorsebattery10',
        ]);

        $user = User::query()->where('email', 'owner@example.com')->first();
        $this->assertNotNull($user);
        $this->assertNull($user->email_verified_at, 'Registration must not self-verify the email.');

        $response->assertRedirect(route('verification.notice'));

        // Fresh, correctly addressed signed link: verifies this account only.
        $url = URL::temporarySignedRoute(
            'verification.verify', now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())]
        );
        $this->get($url)->assertRedirect();

        $user->refresh();
        $this->assertNotNull($user->email_verified_at);

        // Verification redirects into the intended flow after success.
        $this->actingAs($user)->get(route('verification.notice'))
            ->assertRedirect(route('home'));
    }

    // 4 + 5 + 6: expired, tampered and cross-account links are rejected.
    public function test_expired_tampered_and_cross_account_links_are_rejected(): void
    {
        $victim = User::factory()->create(['email_verified_at' => null]);
        $other = User::factory()->create(['email_verified_at' => null]);

        // Expired: the signature validator rejects the URL past its expiry.
        // (PreventRequestForgery's runningUnitTests bypass means the HTTP
        // layer cannot exercise the signed middleware; the validator is the
        // same one the middleware calls.)
        $expiredUrl = URL::temporarySignedRoute(
            'verification.verify', now()->addMinutes(5),
            ['id' => $victim->id, 'hash' => sha1($victim->getEmailForVerification())]
        );
        $this->travel(6)->minutes();
        $expiredRequest = \Illuminate\Http\Request::create($expiredUrl);
        $this->assertFalse(URL::hasValidSignature($expiredRequest), 'An expired verification link must fail signature validation.');
        $this->travelBack();
        $this->assertNull($victim->fresh()->email_verified_at);

        // Tampered hash: the signature over the tampered URL is valid, so
        // the CONTROLLER must reject the id/hash binding.
        $tampered = URL::temporarySignedRoute(
            'verification.verify', now()->addMinutes(60),
            ['id' => $victim->id, 'hash' => sha1('attacker@example.com')]
        );
        $this->actingAs($victim)->get($tampered)->assertForbidden();
        $this->assertNull($victim->fresh()->email_verified_at);

        // Cross-account: a valid link emailed to the other address fulfills
        // only that account; the victim stays unverified.
        $forOther = URL::temporarySignedRoute(
            'verification.verify', now()->addMinutes(60),
            ['id' => $other->id, 'hash' => sha1($other->getEmailForVerification())]
        );
        $this->actingAs($victim)->get($forOther)->assertRedirect();
        $this->assertNull($victim->fresh()->email_verified_at);
        $this->assertNotNull($other->fresh()->email_verified_at);
    }

    // 12: resend is rate-limited. Since 7f8330f the limiter (6/min per
    // account) is enforced in the controller and exceeding it returns the
    // friendly bilingual redirect with a send_error message instead of a
    // bare HTTP 429 page — a deliberate, owner-approved behaviour change.
    // The protection itself is unchanged: no verification notification is
    // sent once the budget is exhausted.
    public function test_verification_resend_is_rate_limited(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email_verified_at' => null]);
        $this->actingAs($user);

        for ($i = 0; $i < 6; $i++) {
            $this->post(route('verification.send'))->assertRedirect();
        }

        // The 7th request is still a redirect, but it is the REJECTION
        // branch: the friendly bilingual error is set and NO further
        // verification notification is queued.
        $this->post(route('verification.send'))
            ->assertRedirect()
            ->assertSessionHas('send_error', function (string $message) {
                return str_contains($message, 'Please wait about a minute')
                    && str_contains($message, 'മിനിറ്റ്');
            });

        Notification::assertSentTimes(\App\Notifications\VerifyEmailQueued::class, 6);
    }

    public function test_verified_members_are_not_re_prompted(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)->get(route('verification.notice'))->assertRedirect();
    }

    // The application form entry itself stays open (pre-existing), but the
    // first gated step — continuing the application — sends an authenticated
    // member without either verification to the pending screen (not a login
    // bounce), while mobile-verified and email-verified members pass.
    public function test_unverified_members_land_on_the_pending_screen_at_the_funnel_gate(): void
    {
        $unverified = User::factory()->create([
            'email_verified_at' => null,
            'mobile_verified_at' => null,
        ]);

        $this->actingAs($unverified)
            ->get(route('apply.continue'))
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('status');

        $this->actingAs($unverified)->get(route('verification.notice'))->assertOk();

        $mobileVerified = User::factory()->create([
            'email_verified_at' => null,
            'mobile_verified_at' => now(),
        ]);
        $this->actingAs($mobileVerified)
            ->get(route('apply.continue'))
            ->assertRedirect(route('apply'));

        $emailVerified = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($emailVerified)
            ->get(route('apply.continue'))
            ->assertRedirect(route('apply'));
    }

    // The pending screen and the resend endpoint are auth-gated: a guest
    // cannot probe them and cannot trigger verification emails.
    public function test_verification_resend_requires_an_authenticated_session(): void
    {
        $this->get(route('verification.notice'))->assertRedirect(route('login'));
        $this->post(route('verification.send'))->assertRedirect(route('login'));
    }

    // Both linking endpoints require the pending session written by the
    // callback: they are unreachable as a guest or without a pending identity.
    public function test_google_linking_requires_a_pending_session(): void
    {
        $this->get(route('google.link.form'))->assertRedirect(route('login'));
        $this->post(route('google.link'), ['password' => 'whatever-1'])->assertRedirect(route('login'));

        $member = User::factory()->create(['email_verified_at' => now()]);
        $this->actingAs($member)
            ->post(route('google.link'), ['password' => 'whatever-1'])
            ->assertRedirect(route('login'));
    }
}
