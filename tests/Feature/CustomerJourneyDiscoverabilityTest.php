<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\MediaItem;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Existing profile-URL availability and photograph upload capabilities are
 * reachable and explained from the customer journey.
 */
class CustomerJourneyDiscoverabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['jannayaks.media.public_disk' => 'public']);
        Storage::fake('public');
        Storage::fake('private_uploads');
    }

    public function test_profile_url_page_wires_suggestions_to_the_availability_check(): void
    {
        [$member, $application] = $this->application('Meera Nair');

        $html = $this->actingAs($member)->get(route('applications.profile-url', $application))
            ->assertOk()
            ->assertSee('subject to availability and formatting requirements', false)
            ->assertSee('Once your profile is published, its URL cannot be changed.', false)
            ->getContent();

        $this->assertStringContainsString('class="btn ghost js-slug-choice" data-slug="meera.nair"', $html);
        $this->assertStringContainsString('id="slug-availability"', $html);
        $this->assertStringContainsString(
            json_encode(route('applications.profile-url.availability', $application)),
            $html,
            'The page script calls the existing availability endpoint.'
        );

        $this->actingAs($member)
            ->getJson(route('applications.profile-url.availability', [$application, 'slug' => 'meera.nair']))
            ->assertOk()
            ->assertJson(['available' => true]);
        $this->actingAs($member)
            ->getJson(route('applications.profile-url.availability', [$application, 'slug' => 'admin']))
            ->assertOk()
            ->assertJson(['available' => false]);
    }

    public function test_dashboard_offers_photographs_before_a_profile_exists_and_upload_creates_the_draft(): void
    {
        [$member, $application] = $this->application('Photo Customer');
        $this->assertNull($application->profile_id);

        // Owner decision (18 December 2026): the action is "Photographs"
        // (no video) and it is offered BEFORE payment, for every applicant.
        $this->actingAs($member)->get(route('applications.show', $application))
            ->assertOk()
            ->assertSee('Photographs', false)
            ->assertSee('Primary photograph required before submission', false)
            ->assertSee(route('applications.media', $application), false)
            ->assertDontSee('Photographs &amp; video', false);

        $this->actingAs($member)->get(route('applications.media', $application))
            ->assertOk()
            // Applicant-UX: the stage is pre-payment now; the primary portrait
            // designation and pending-review wording reflect the current page.
            ->assertSee('Photographs are resized server-side and stay', false)
            ->assertSee('pending review', false)
            ->assertSee('Make the first of these the primary portrait', false);

        $application->refresh();
        $this->assertNotNull($application->profile_id);
        $profile = Profile::query()->findOrFail($application->profile_id);
        $this->assertNull($profile->slug, 'Opening photographs never assigns a profile URL.');

        $this->actingAs($member)->post(route('applications.media.store', $application), [
            'photo' => UploadedFile::fake()->image('portrait.jpg', 400, 500),
        ])->assertRedirect(route('applications.media', $application));

        $photo = MediaItem::query()->where('mediable_id', $profile->id)->sole();
        $this->assertSame(MediaItem::REVIEW_PENDING, $photo->review_status);
        $this->assertSame(MediaItem::PRIVACY_PRIVATE, $photo->privacy);
    }

    public function test_unpaid_application_still_offers_photographs(): void
    {
        // Owner decision (18 December 2026): photographs are part of the
        // application itself — reachable BEFORE payment for every applicant.
        $member = User::factory()->create(['email_verified_at' => now()]);
        $application = Application::factory()->for($member)->create([
            'package_tier' => 'distinguished',
            'source_method' => 'online_interview',
        ]);

        $this->actingAs($member)->get(route('applications.show', $application))
            ->assertOk()
            ->assertSee('Primary photograph required before submission', false);
        $this->actingAs($member)->get(route('applications.media', $application))
            ->assertOk();
        $this->assertNotNull($application->fresh()->profile_id, 'opening photographs creates the draft profile');
    }

    public function test_submission_without_a_primary_photograph_is_rejected(): void
    {
        $member = User::factory()->create(['email_verified_at' => now()]);
        $application = Application::factory()->for($member)->paid()->create([
            'package_tier' => 'distinguished',
            'source_method' => 'online_interview',
        ]);

        // All 22 questionnaire answers saved, but NO photograph uploaded.
        $rows = [];
        for ($q = 1; $q <= 22; $q++) {
            $rows[] = [
                'application_id' => $application->id,
                'user_id' => $member->id,
                'question_id' => 'q' . $q,
                'original_answer' => 'E2E answer ' . $q,
                'answered_at' => now(),
            ];
        }
        DB::table('interview_answers')->insert($rows);

        $response = $this->actingAs($member)
            ->post(route('online-interview.submit', $application), [
                'questionnaire_confirmed' => true,
                'accuracy_confirmed' => true,
            ]);

        $response->assertRedirect(route('applications.media', $application));
        $response->assertSessionHas('error', function (string $message) {
            return str_contains($message, 'primary profile photograph is required');
        });
        // A paid application rests at payment_complete_awaiting_interview;
        // the essential assertion is that it never reached the SUBMITTED state.
        $this->assertNotSame('interview_submitted', $application->fresh()->status, 'the application must NOT reach the submitted state without the primary photograph');
        $this->assertNull($application->fresh()->online_interview_completed_at, 'no submission timestamp may be recorded');
    }

    /**
     * @return array{0: User, 1: Application}
     */
    private function application(string $name): array
    {
        $member = User::factory()->create(['email_verified_at' => now()]);
        $application = Application::factory()->for($member)->paid()->create([
            'full_name' => $name,
            'package_tier' => 'distinguished',
            'source_method' => 'online_interview',
        ]);

        return [$member, $application->fresh()];
    }
}
