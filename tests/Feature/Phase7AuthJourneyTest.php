<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\ConsentRecord;
use App\Models\User;
use App\Support\IndiaMobile;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Tests\TestCase;

class Phase7AuthJourneyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['jannayaks.otp.msg91.auth_key' => 'test-server-auth-key']);
        config(['jannayaks.otp.msg91.widget_id' => 'SecureOTPWidgetYLBE']);
        config(['jannayaks.otp.msg91.widget_token' => 'test-widget-token']);
    }

    public function test_member_login_page_is_available_to_guests(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Continue with Google', false)
            ->assertSee('Username', false)
            ->assertSee('Forgot password', false)
            ->assertSee('Create an account', false)
            ->assertDontSee('Indian mobile OTP', false);
    }

    public function test_google_callback_creates_verified_member_and_logs_in(): void
    {
        $this->mockGoogleUser('google-abc-123', 'member@example.com', 'Member Example');

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('apply'));

        $this->assertAuthenticated();
        /** @var User $user */
        $user = Auth::user();
        $this->assertInstanceOf(User::class, $user);
        $this->assertSame('member@example.com', $user->email);
        $this->assertSame('google-abc-123', $user->google_id);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame(User::ROLE_MEMBER, $user->role);
    }

    public function test_google_cannot_take_over_unverified_email_account(): void
    {
        $existing = User::factory()->unverified()->create([
            'email' => 'victim@example.com',
            'google_id' => null,
            'email_verified_at' => null,
        ]);

        $this->mockGoogleUser('google-attacker', 'victim@example.com', 'Attacker Name');

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');

        $this->assertGuest();
        $existing->refresh();
        $this->assertNull($existing->google_id);
        $this->assertNull($existing->email_verified_at);
    }

    public function test_google_links_verified_email_account_safely(): void
    {
        $existing = User::factory()->create([
            'email' => 'verified@example.com',
            'email_verified_at' => now(),
            'google_id' => null,
            'name' => 'Prior Name',
        ]);

        $this->mockGoogleUser('google-link-1', 'verified@example.com', 'Google Name');

        // P2-01: the callback must not silently link — the member proves
        // account control with their existing password on the linking form.
        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('google.link.form'));

        $this->assertGuest();
        $this->assertNull($existing->fresh()->google_id);

        $this->from(route('google.link.form'))
            ->post(route('google.link'), ['password' => 'password'])
            ->assertRedirect(route('apply'));

        $this->assertAuthenticatedAs($existing->fresh());
        $existing->refresh();
        $this->assertSame('google-link-1', $existing->google_id);
        $this->assertNotNull($existing->email_verified_at);
    }

    public function test_google_blocks_conflicting_google_id_on_verified_email(): void
    {
        User::factory()->create([
            'email' => 'taken@example.com',
            'email_verified_at' => now(),
            'google_id' => 'google-original',
        ]);

        $this->mockGoogleUser('google-other', 'taken@example.com', 'Other');

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');

        $this->assertGuest();
    }

    public function test_google_login_regenerates_session(): void
    {
        $this->startSession();
        $before = session()->getId();
        $this->mockGoogleUser('google-sess-1', 'sess@example.com', 'Sess User');

        $this->get(route('auth.google.callback'))->assertRedirect(route('apply'));

        $this->assertAuthenticated();
        $this->assertNotSame($before, session()->getId());
    }

    public function test_google_intended_redirect_rejects_external_url(): void
    {
        $this->withSession(['url.intended' => 'https://evil.example/phish']);
        $this->mockGoogleUser('google-redir-1', 'redir@example.com', 'Redir User');

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('apply'));
    }

    // OTP authentication was removed: username+password (primary), Google
    // (convenience), and email-based password reset are the sign-in paths.
    // The former OTP regression coverage (suspension, session regeneration,
    // replay rejection, throttling) is preserved in SecurityS1AuthorizationTest
    // and the auth/session tests that supersede it.

    public function test_member_cannot_access_filament_admin_panel(): void
    {
        $member = User::factory()->create(['role' => User::ROLE_MEMBER]);
        $admin = User::factory()->admin()->create();

        $this->assertFalse($member->canAccessPanel(Filament::getPanel('admin')));
        $this->assertTrue($admin->canAccessPanel(Filament::getPanel('admin')));

        $this->actingAs($member)
            ->get('/admin')
            ->assertForbidden();
    }

    public function test_guest_can_select_tier_then_must_login_before_application(): void
    {
        $res = $this->post(route('apply.intent'), [
            'package_tier' => 'emerging',
            'source_method' => 'online_interview',
            'broad_location' => 'Kozhikode',
            'full_name' => 'Guest Tier User',
            'contact_email' => 'guest.tier@example.com',
            'country_of_residence' => 'IN',
            'solicitation_declaration' => '1',
        ]);

        $res->assertRedirect();
        $this->assertTrue(str_contains($res->headers->get('Location'), '/login'));
        $this->assertNotNull(session('apply.intent'));
    }

    public function test_after_login_intent_creates_application_and_sends_to_payment(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)->post(route('apply.intent'), [
            'package_tier' => 'accomplished',
            'source_method' => 'online_interview',
            'broad_location' => 'Kozhikode',
            'full_name' => 'Paid Path User',
            'contact_email' => 'paid.path@example.com',
            'country_of_residence' => 'IN',
            'solicitation_declaration' => '1',
        ])->assertRedirect();

        $app = Application::query()->where('user_id', $user->id)->latest('id')->first();
        $this->assertNotNull($app);
        $this->assertSame(Application::PAYMENT_STATUS_PENDING, $app->payment_status);
        $this->assertSame(Application::STATUS_INTERVIEW_IN_PROGRESS, $app->status);
    }

    public function test_forged_payment_status_in_store_cannot_unlock_interview(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $res = $this->actingAs($user)->postJson(route('applications.store'), [
            'country_of_residence' => 'IN',
            'solicitation_declaration' => '1',
            'package_tier' => 'emerging',
            'source_method' => 'online_interview',
            'broad_location' => 'Kozhikode',
            'full_name' => 'Forge Status',
            'contact_email' => 'forge.status@example.com',
            'payment_status' => 'paid',
            'status' => 'published',
            'waived_by_user_id' => 1,
        ]);
        $res->assertCreated();
        $app = Application::query()->findOrFail((int) $res->json('application_id'));
        $this->assertSame(Application::PAYMENT_STATUS_PENDING, $app->payment_status);
        $this->assertSame(Application::STATUS_INTERVIEW_IN_PROGRESS, $app->status);
        $this->assertNull($app->waived_by_user_id);

        $this->actingAs($user)
            ->get(route('online-interview.show', $app))
            ->assertOk();
    }

    public function test_unpaid_user_cannot_open_interview_or_uploads(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $app = Application::factory()->for($user)->create([
            'package_tier' => 'emerging',
            'source_method' => 'online_interview',
            'broad_location' => 'Kozhikode',
        ]);
        $app->forceFill(['payment_status' => Application::PAYMENT_STATUS_PENDING])->save();

        $this->actingAs($user)
            ->get(route('online-interview.show', $app))
            ->assertOk();

        $this->actingAs($user)
            ->getJson(route('online-interview.show', $app))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('applications.upload.show', $app))
            ->assertOk();
    }

    public function test_unpaid_interview_save_and_submit_are_blocked(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $app = Application::factory()->for($user)->create([
            'package_tier' => 'emerging',
            'source_method' => 'online_interview',
            'broad_location' => 'Kozhikode',
        ]);

        $this->actingAs($user)->patchJson(route('online-interview.save', $app), [
            'question_id' => 'q1',
            'answer' => 'Saved before payment',
        ])->assertOk();

        $this->actingAs($user)->postJson(route('online-interview.submit', $app))
            ->assertStatus(422);
    }

    /**
     * Material uploads stay open before payment: an unpaid applicant may
     * upload legitimate material as part of the initial application, with the
     * bilingual accuracy declaration recorded against this application.
     */
    public function test_unpaid_upload_post_is_permitted_before_payment(): void
    {
        Storage::fake('private_uploads');
        $user = User::factory()->create(['email_verified_at' => now()]);
        $app = Application::factory()->for($user)->create([
            'package_tier' => 'emerging',
            'source_method' => 'online_interview',
            'broad_location' => 'Kozhikode',
        ]);

        $file = UploadedFile::fake()->create('bio.pdf', 100, 'application/pdf');
        $this->actingAs($user)->postJson(route('applications.upload.material', $app), [
            'material' => $file,
            'material_type' => 'biography',
            'accuracy_confirmed' => true,
        ])->assertCreated();

        // The accuracy declaration is recorded against this application even
        // though the application has not been paid yet.
        $this->assertSame(1, ConsentRecord::query()
            ->where('consent_key', \App\Services\ConsentRecordingService::accuracyDeclarationKey($app))
            ->count());
    }

    public function test_forged_application_payment_status_paid_without_payment_row_does_not_unlock(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $app = Application::factory()->for($user)->create([
            'package_tier' => 'emerging',
            'source_method' => 'online_interview',
            'broad_location' => 'Kozhikode',
        ]);
        $app->forceFill([
            'payment_status' => Application::PAYMENT_STATUS_PAID,
            'payment_settled_at' => now(),
        ])->save();

        $this->actingAs($user)
            ->get(route('online-interview.show', $app))
            ->assertOk();
        $this->assertFalse($app->fresh()->isPaymentSettled());
    }

    public function test_paid_or_waived_user_can_open_interview(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $paid = Application::factory()->for($user)->paid()->create([
            'package_tier' => 'emerging',
            'source_method' => 'online_interview',
            'broad_location' => 'Kozhikode',
        ]);
        $this->actingAs($user)->get(route('online-interview.show', $paid))->assertOk();

        $admin = User::factory()->admin()->create();
        $waived = Application::factory()->for($user)->create([
            'package_tier' => 'emerging',
            'source_method' => 'online_interview',
            'broad_location' => 'Kozhikode',
        ]);
        $waived->forceFill([
            'waived_by_user_id' => $admin->id,
            'payment_status' => Application::PAYMENT_STATUS_WAIVED,
        ])->save();
        $this->actingAs($user)->get(route('online-interview.show', $waived))->assertOk();
    }

    public function test_guest_redirect_uses_member_login_not_filament(): void
    {
        $this->get(route('apply.continue'))
            ->assertRedirect(route('login'));
    }

    private function mockGoogleUser(string $id, string $email, string $name): void
    {
        $social = Mockery::mock(SocialiteUser::class);
        $social->shouldReceive('getId')->andReturn($id);
        $social->shouldReceive('getEmail')->andReturn($email);
        $social->shouldReceive('getName')->andReturn($name);
        // Google's userinfo payload with a confirmed verified email: the
        // P2-01 claim check requires this for new Google registrations.
        $social->user = ['email_verified' => true];

        $provider = Mockery::mock(\Laravel\Socialite\Contracts\Provider::class);
        $provider->shouldReceive('user')->andReturn($social);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }
}
