<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleUser;
use Laravel\Socialite\Two\User as SocialiteTwoUser;
use Mockery;
use Tests\TestCase;

/**
 * P2-01 hotfix — Google account linking: the callback never silently links
 * a password-based account. Verified accounts go through the password-gated
 * linking form; unverified accounts are refused outright. Exactly one
 * Google identity can be bound per account, and the member's password
 * continues to work after linking.
 */
class GoogleAccountLinkingTest extends TestCase
{
    use RefreshDatabase;

    private function mockGoogleUser(string $id, string $email, string $name, mixed $emailVerified = null): void
    {
        $social = Mockery::mock(GoogleUser::class);
        $social->shouldReceive('getId')->andReturn($id);
        $social->shouldReceive('getEmail')->andReturn($email);
        $social->shouldReceive('getName')->andReturn($name);
        // The sentinel 'MISSING' mirrors a Google userinfo payload without
        // the email_verified key; every other value is placed as provided
        // (true, false, or a malformed representation).
        $social->user = $emailVerified === 'MISSING'
            ? ['email_verified_missing' => true]
            : ['email_verified' => $emailVerified];

        $provider = Mockery::mock(\Laravel\Socialite\Contracts\Provider::class);
        $provider->shouldReceive('user')->andReturn($social);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    private function makeVerifiedPasswordMember(string $email, string $password = 'member-password-10'): User
    {
        return User::factory()->create([
            'username' => strtolower($email).'.'.$this->toStringSuffix(),
            'email' => strtolower($email),
            'password' => Hash::make($password),
            'email_verified_at' => now(), // Legacy auto-verified member.
            'role' => User::ROLE_MEMBER,
            'account_status' => 'active',
        ]);
    }

    private function toStringSuffix(): string
    {
        static $i = 0;

        return (string) (++$i);
    }

    public function test_verified_password_account_is_not_autolinked_and_gets_the_password_form(): void
    {
        $member = $this->makeVerifiedPasswordMember('owner@example.com');

        $this->mockGoogleUser('google-owner-1', 'owner@example.com', 'Owner Example');
        $response = $this->get(route('auth.google.callback'));

        // No silent linking and no login: the member must prove account
        // control with the existing password.
        $response->assertRedirect(route('google.link.form'));
        $this->assertGuest();
        $this->assertNull($member->refresh()->google_id);

        // The password form links the identity and signs the member in.
        $this->post(route('google.link'), ['password' => 'member-password-10'])
            ->assertRedirect();
        $this->assertTrue(Auth::check());
        $this->assertSame('google-owner-1', $member->refresh()->google_id);

        // The original password continues to work after linking.
        $this->assertTrue(Auth::attempt(['username' => $member->username, 'password' => 'member-password-10']));
    }

    public function test_wrong_password_on_linking_is_refused_and_changes_nothing(): void
    {
        $member = $this->makeVerifiedPasswordMember('owner@example.com');

        $this->mockGoogleUser('google-owner-2', 'owner@example.com', 'Owner Example');
        $this->get(route('auth.google.callback'))->assertRedirect(route('google.link.form'));

        $this->from(route('google.link.form'))
            ->post(route('google.link'), ['password' => 'wrong-password-10'])
            ->assertSessionHasErrors('password');

        $member->refresh();
        $this->assertNull($member->google_id, 'A failed password attempt must not link the Google identity.');
        $this->assertGuest();
    }

    public function test_a_google_identity_cannot_be_bound_to_two_accounts(): void
    {
        $second = $this->makeVerifiedPasswordMember('second@example.com');

        $this->mockGoogleUser('google-shared-1', 'second@example.com', 'Second Example');
        $this->get(route('auth.google.callback'))->assertRedirect(route('google.link.form'));

        // The identity is bound to another account while the linking session
        // is pending: the submit must refuse atomically instead of stealing
        // the binding (the unique index would otherwise raise a 500).
        $first = $this->makeVerifiedPasswordMember('first@example.com');
        $first->forceFill(['google_id' => 'google-shared-1'])->save();

        $this->from(route('google.link.form'))
            ->post(route('google.link'), ['password' => 'member-password-10'])
            ->assertSessionHasErrors('password');

        $this->assertNull($second->refresh()->google_id, 'The second account must not capture the bound Google identity.');
        $this->assertSame('google-shared-1', $first->refresh()->google_id);
    }

    public function test_an_unverified_google_email_still_requires_the_account_password(): void
    {
        $member = $this->makeVerifiedPasswordMember('flagged@example.com');

        // Google reports this email as NOT verified: the linking form is
        // still password-gated, so an unverified Google email is never
        // trusted on its own.
        $this->mockGoogleUser('google-flagged', 'flagged@example.com', 'Flagged Example', emailVerified: false);
        $this->get(route('auth.google.callback'))->assertRedirect(route('google.link.form'));

        $this->post(route('google.link'), ['password' => 'wrong-password-10'])
            ->assertSessionHasErrors('password');
        $this->assertGuest();
        $this->assertNull($member->refresh()->google_id);
    }

    public function test_an_already_linked_account_logs_in_via_google_without_relink(): void
    {
        $member = $this->makeVerifiedPasswordMember('linked@example.com');
        $member->forceFill(['google_id' => 'google-linked-9'])->save();

        $this->mockGoogleUser('google-linked-9', 'linked@example.com', 'Linked Example');
        $this->get(route('auth.google.callback'))->assertRedirect(route('apply'));

        $this->assertTrue(Auth::check());
        $this->assertSame('google-linked-9', $member->refresh()->google_id);
    }

    public function test_a_suspended_member_cannot_complete_google_linking(): void
    {
        $member = $this->makeVerifiedPasswordMember('suspended@example.com');
        $member->forceFill(['account_status' => 'suspended'])->save();

        $this->mockGoogleUser('google-suspended', 'suspended@example.com', 'Suspended Example');
        $this->get(route('auth.google.callback'))->assertRedirect(route('google.link.form'));

        $this->post(route('google.link'), ['password' => 'member-password-10']);

        $this->assertGuest();
        $this->assertNull($member->refresh()->google_id);
    }

    // ----- New Google registrations: Google's email_verified claim -----

    public function test_new_google_registration_with_verified_email_is_created_verified(): void
    {
        $this->mockGoogleUser('google-new-verified', 'fresh.verified@example.com', 'Fresh Verified', true);

        $this->get(route('auth.google.callback'))->assertRedirect();

        $this->assertTrue(Auth::check());
        $user = User::query()->where('email', 'fresh.verified@example.com')->firstOrFail();
        $this->assertSame('google-new-verified', $user->google_id);
        $this->assertNotNull($user->email_verified_at, 'Google-confirmed verified email must populate verification.');
        $this->assertNull($user->password);
        $this->assertSame(User::ROLE_MEMBER, $user->role);
    }

    public function test_new_google_registration_with_unverified_email_creates_no_account(): void
    {
        $this->mockGoogleUser('google-new-unverified', 'fresh.unverified@example.com', 'Fresh Unverified', false);

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'fresh.unverified@example.com']);
    }

    public function test_new_google_registration_with_missing_claim_creates_no_account(): void
    {
        $this->mockGoogleUser('google-new-missing', 'fresh.missing@example.com', 'Fresh Missing', 'MISSING');

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'fresh.missing@example.com']);
    }

    public function test_new_google_registration_with_malformed_claim_creates_no_account(): void
    {
        // Google documents a boolean; a truthy non-boolean representation
        // ('1') must not be treated as a confirmation.
        $this->mockGoogleUser('google-new-malformed', 'fresh.malformed@example.com', 'Fresh Malformed', '1');

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'fresh.malformed@example.com']);
    }

    public function test_an_unverified_google_email_cannot_reach_protected_functionality(): void
    {
        $this->mockGoogleUser('google-blocked', 'blocked@example.com', 'Blocked Example', false);

        $this->get(route('auth.google.callback'))->assertRedirect(route('login'));
        $this->assertGuest();

        // No account, no session: every protected route treats the visitor
        // as a guest.
        $this->get(route('apply.continue'))->assertRedirect(route('login'));
        $this->get(route('verification.notice'))->assertRedirect(route('login'));
    }

    // ----- The actual Socialite v5.31 user class, not a Mockery stand-in -----

    /**
     * Build a genuine Laravel\Socialite\Two\User exactly as GoogleProvider
     * does: raw userinfo payload via setRaw(), mapped identity via map().
     */
    private function realSocialiteUser(array $rawPayload, string $id, string $email, string $name): SocialiteTwoUser
    {
        return (new SocialiteTwoUser)
            ->setRaw($rawPayload)
            ->map([
                'id' => $id,
                'nickname' => null,
                'name' => $name,
                'email' => $email,
                'avatar' => null,
                'avatar_original' => null,
            ]);
    }

    public function test_the_real_socialite_user_class_is_accepted_when_google_confirms_the_email(): void
    {
        $raw = [
            'sub' => 'google-real-1',
            'email' => 'real.payload@example.com',
            'name' => 'Real Payload',
            'email_verified' => true,
        ];
        $googleUser = $this->realSocialiteUser($raw, 'google-real-1', 'real.payload@example.com', 'Real Payload');

        // The vendor chain, asserted directly on the real class: setRaw()
        // exposes the payload on the public $user property with the claim
        // as a literal boolean true, and the mapped getters agree.
        $this->assertSame($raw, $googleUser->user);
        $this->assertArrayHasKey('email_verified', $googleUser->user);
        $this->assertTrue($googleUser->user['email_verified']);
        $this->assertSame('google-real-1', $googleUser->getId());
        $this->assertSame('real.payload@example.com', $googleUser->getEmail());

        // Only the provider boundary is mocked; the subject is the real class.
        $provider = Mockery::mock(\Laravel\Socialite\Contracts\Provider::class);
        $provider->shouldReceive('user')->andReturn($googleUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get(route('auth.google.callback'))->assertRedirect();

        $this->assertTrue(Auth::check());
        $user = User::query()->where('email', 'real.payload@example.com')->firstOrFail();
        $this->assertSame('google-real-1', $user->google_id);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->password);
    }

    public function test_the_real_socialite_user_class_is_rejected_when_the_claim_is_false_or_missing(): void
    {
        $falseClaim = $this->realSocialiteUser(
            ['sub' => 'google-real-false', 'email' => 'real.false@example.com', 'name' => 'Real False', 'email_verified' => false],
            'google-real-false', 'real.false@example.com', 'Real False',
        );
        $noClaim = $this->realSocialiteUser(
            ['sub' => 'google-real-missing', 'email' => 'real.missing@example.com', 'name' => 'Real Missing'],
            'google-real-missing', 'real.missing@example.com', 'Real Missing',
        );

        // On the real class: false is present and literally false; the
        // missing claim reads as null through the controller's ?? null form.
        $this->assertFalse($falseClaim->user['email_verified']);
        $this->assertArrayNotHasKey('email_verified', $noClaim->user);
        $this->assertNull($noClaim->user['email_verified'] ?? null);

        $provider = Mockery::mock(\Laravel\Socialite\Contracts\Provider::class);
        $provider->shouldReceive('user')->twice()->andReturn($falseClaim, $noClaim);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'real.false@example.com']);

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'real.missing@example.com']);
        $this->assertSame(0, User::query()->count());
    }
}
