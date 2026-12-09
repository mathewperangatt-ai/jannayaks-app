<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Profile;
use App\Models\User;
use App\Services\ApplicationWorkflowService;
use App\Services\ProfileQrCodeService;
use App\Services\ProfileUrlService;
use Database\Seeders\DemoProfilesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * QR cards are a standard, automatic feature of every published Jannayaks
 * profile: the approved specimen (black-and-white QR, centred JN emblem,
 * baked "SCAN OR CLICK TO VIEW MY PROFILE" line) served from the public QR
 * endpoint, clickable to the same canonical URL, with no demo-only or
 * manually activated behaviour anywhere.
 */
class ProfileQrCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('app.url', 'https://www.jannayaks.in');
        URL::forceRootUrl('https://www.jannayaks.in');
        URL::forceScheme('https');
    }

    public function test_all_fourteen_demo_profiles_receive_qr_codes_with_their_canonical_urls(): void
    {
        $this->seed(DemoProfilesSeeder::class);

        $demos = require database_path('seeders/demo-profiles-living.php');
        $this->assertCount(14, $demos);

        $service = app(ProfileQrCodeService::class);
        $payloads = [];

        foreach (array_keys($demos) as $slug) {
            $profile = Profile::query()->where('slug', $slug)->firstOrFail();

            // Public QR endpoint serves the approved card for each profile.
            $this->get('/'.$slug.'/qr')
                ->assertOk()
                ->assertHeader('Content-Type', 'image/png');

            // Encoded payload is exactly the canonical public URL.
            $payloads[$slug] = $service->encodedPayload($profile->fresh());
            $this->assertSame('https://www.jannayaks.in/'.$slug, $payloads[$slug]);

            // The public profile page shows the clickable QR card.
            $this->get('/'.$slug)
                ->assertOk()
                ->assertSee('jk-qrcard', false)
                ->assertSee('/'.$slug.'/qr', false)
                ->assertSee('href="https://www.jannayaks.in/'.$slug.'"', false);
        }

        // Unique QR payload for every profile — never a shared code.
        $this->assertCount(14, array_unique($payloads));
    }

    public function test_a_newly_published_profile_receives_its_qr_automatically(): void
    {
        // Published through the real workflow — no manual activation,
        // no curated list, no admin step. The card simply exists.
        [, , $profile] = $this->publishLiving('accomplished');
        $slug = (string) $profile->fresh()->slug;

        $this->get('/'.$slug.'/qr')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        $this->assertSame(
            'https://www.jannayaks.in/'.$slug,
            app(ProfileQrCodeService::class)->encodedPayload($profile->fresh()),
        );
        $this->get('/'.$slug)->assertOk()->assertSee('jk-qrcard', false);
    }

    public function test_slug_changes_move_the_qr_to_the_new_canonical_url(): void
    {
        [, , $profile] = $this->publishLiving('accomplished');
        $admin = User::factory()->admin()->create();
        $original = (string) $profile->fresh()->slug;

        $this->get('/'.$original.'/qr')->assertOk();

        app(ProfileUrlService::class)->selectPersonalSlug($profile->fresh(), $admin, 'arun.kumar', 'accomplished');

        // Old QR address dies with the old page; the new one encodes the new URL.
        $this->get('/'.$original.'/qr')->assertNotFound();
        $this->get('/arun.kumar/qr')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        $this->assertSame(
            'https://www.jannayaks.in/arun.kumar',
            app(ProfileQrCodeService::class)->encodedPayload($profile->fresh()),
        );
    }

    public function test_unpublished_and_unknown_profiles_expose_no_public_qr(): void
    {
        $this->get('/no-such-profile/qr')->assertNotFound();

        $member = User::factory()->create();
        $draft = Profile::query()->create([
            'user_id' => $member->id,
            'status' => 'under_editorial_review',
            'full_name' => 'Draft Person',
            'display_name' => 'Draft Person',
            'profession' => '',
            'slug' => 'draft-person',
            'display_phone_consent' => false,
            'display_email_consent' => false,
        ]);

        $this->get('/draft-person/qr')->assertNotFound();

        $this->expectException(\InvalidArgumentException::class);
        app(ProfileQrCodeService::class)->cardPngBytes($draft->fresh());
    }

    public function test_suspended_profiles_expose_no_public_qr(): void
    {
        [, , $profile] = $this->publishLiving('accomplished');
        $slug = (string) $profile->fresh()->slug;

        $profile->forceFill(['suspended_at' => now()])->save();

        $this->get('/'.$slug.'/qr')->assertNotFound();
    }

    public function test_payload_validation_still_rejects_internal_and_preview_urls(): void
    {
        // A profile whose slug collides with an internal path can never be
        // created through the application (reserved slugs), so the guard is
        // exercised directly on a raw row.
        $member = User::factory()->create();
        $profile = Profile::query()->create([
            'user_id' => $member->id,
            'status' => 'published',
            'full_name' => 'Internal Collision',
            'display_name' => 'Internal Collision',
            'profession' => '',
            'slug' => 'admin',
            'published_at' => now(),
            'display_phone_consent' => false,
            'display_email_consent' => false,
        ]);

        $this->expectException(\InvalidArgumentException::class);
        app(ProfileQrCodeService::class)->encodedPayload($profile->fresh());
    }

    public function test_the_card_carries_the_emblem_caption_and_print_quality(): void
    {
        [, , $profile] = $this->publishLiving('accomplished');
        $png = app(ProfileQrCodeService::class)->cardPngBytes($profile->fresh());

        $img = imagecreatefromstring($png);
        $this->assertNotFalse($img);
        $width = imagesx($img);
        $height = imagesy($img);

        // High-resolution card suitable for digital display and printing.
        $this->assertGreaterThan(500, $width);
        $this->assertGreaterThan($width, $height);

        // Centre region carries the emblem: gold pixels in the middle.
        $gold = 0;
        for ($x = (int) ($width / 2) - 60; $x <= (int) ($width / 2) + 60; $x += 2) {
            for ($y = (int) ($height / 2) - 60; $y <= (int) ($height / 2) + 60; $y += 2) {
                $rgb = imagecolorat($img, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                if ($r > 150 && $g > 100 && $g < 200 && $b < 110) {
                    $gold++;
                }
            }
        }
        $this->assertGreaterThan(10, $gold, 'The centred JN emblem (gold artwork) is missing.');

        // Caption strip below the QR carries navy text pixels.
        $navy = 0;
        for ($x = 0; $x < $width; $x++) {
            for ($y = (int) ($height * 0.845); $y < (int) ($height * 0.94); $y++) {
                $rgb = imagecolorat($img, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                if ($r < 90 && $g > 45 && $g < 120 && $b > 70 && $b < 150) {
                    $navy++;
                }
            }
        }
        $this->assertGreaterThan(200, $navy, 'The approved instruction line is missing under the QR.');
    }

    public function test_download_variant_serves_the_same_card_as_a_file(): void
    {
        [, , $profile] = $this->publishLiving('accomplished');
        $slug = (string) $profile->fresh()->slug;

        $this->get('/'.$slug.'/qr?download=1')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Disposition', 'attachment; filename="jannayaks-qr-'.$slug.'.png"');
    }

    public function test_qr_output_is_unique_per_profile(): void
    {
        [, , $a] = $this->publishLiving('accomplished');
        [, , $b] = $this->publishLiving('distinguished');

        $service = app(ProfileQrCodeService::class);
        $this->assertNotSame(
            $service->cardPngBytes($a->fresh()),
            $service->cardPngBytes($b->fresh()),
        );
    }

    /**
     * Lightweight published living profile with canonical slug (via real publish path).
     *
     * @return array{0: User, 1: Application, 2: Profile}
     */
    private function publishLiving(string $tier): array
    {
        $member = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $profile = Profile::query()->create([
            'user_id' => $member->id,
            'status' => 'under_editorial_review',
            'full_name' => 'Arun Kumar Nair',
            'display_name' => 'Arun Kumar Nair',
            'profession' => '',
            'display_phone_consent' => false,
            'display_email_consent' => false,
        ]);

        $application = Application::factory()->paid()->create([
            'user_id' => $member->id,
            'profile_id' => $profile->id,
            'full_name' => $profile->full_name,
            'preferred_display_name' => 'Leader',
            'package_tier' => $tier,
            'source_method' => 'admin_test_demo',
            'broad_location' => 'Kozhikode',
            'status' => Application::STATUS_AWAITING_EDITORIAL_REVIEW,
        ]);

        $published = app(ApplicationWorkflowService::class)->publish(
            $application->fresh(),
            $admin,
            false,
            'Authorised offline publication for this test.',
        );
        $profile = Profile::query()->findOrFail($published->profile_id);

        return [$member, $published->fresh(), $profile->fresh()];
    }
}
