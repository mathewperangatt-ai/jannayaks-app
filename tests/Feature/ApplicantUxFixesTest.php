<?php

namespace Tests\Feature;

use App\Models\MediaItem;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Applicant-UX fixes (applicant-ux-fixes-1, 18 December 2026):
 * 1.1 browser-safe username pattern, 1.2 primary-only enhancement,
 * 1.3 nameless-user guard, 1.4 payment-page guidance.
 */
class ApplicantUxFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['jannayaks.media.public_disk' => 'public']);
        Storage::fake('public');
        Storage::fake('private_uploads');
    }

    // ---- 1.1 browser-safe username pattern ----

    public function test_register_form_uses_a_browser_compilable_pattern(): void
    {
        $html = $this->get('/register')->getContent();

        // The old pattern used a non-capturing group that the modern browser
        // pattern compiler rejects, silently disabling client validation.
        $this->assertStringNotContainsString('(?:[A-Za-z0-9._-]*[A-Za-z0-9])?', $html);

        // The replacement must still be present on the username input.
        $this->assertMatchesRegularExpression(
            '/pattern="\[A-Za-z0-9\]\[A-Za-z0-9\._\\\\\-\]\*\[A-Za-z0-9\]\|\[A-Za-z0-9\]"/',
            $html,
        );
    }

    // ---- 1.2 enhancement dispatches for the primary photograph only ----

    private function seededProfileWithPhoto(): array
    {
        $member = User::factory()->create(['role' => User::ROLE_MEMBER]);
        $editor = User::factory()->editor()->create();
        $application = \App\Models\Application::factory()->historical('accomplished')->paid()->create([
            'user_id' => $member->id,
            'source_method' => 'admin_test_demo',
        ]);
        $profile = Profile::query()->create([
            'user_id' => $member->id,
            'status' => 'member_approved',
            'full_name' => 'Enhancement Fixture',
        ]);
        $application->forceFill(['profile_id' => $profile->id])->save();

        return [$member, $editor, $application, $profile];
    }

    public function test_primary_upload_dispatches_exactly_one_enhancement_run(): void
    {
        [, $editor, , $profile] = $this->seededProfileWithPhoto();
        config(['jannayaks.ai.image_enhancement.provider' => 'fake']);
        config(['jannayaks.ai.image_enhancement.enabled' => true]);

        app(\App\Services\ProfileMediaService::class)->uploadProfilePhoto(
            $profile,
            \Illuminate\Http\UploadedFile::fake()->image('primary.jpg', 400, 500),
            $editor,
        );

        $runs = \DB::table('photo_enhancement_runs')->get();
        $this->assertSame(1, $runs->count(), 'exactly ONE enhancement run for the primary upload');
        $media = MediaItem::query()->where('mediable_id', $profile->id)->first();
        $this->assertSame((int) $media->id, (int) $runs[0]->source_media_id, 'the run targets the uploaded photograph');
    }

    public function test_optional_second_upload_dispatches_no_enhancement_run(): void
    {
        [$member, $editor, , $profile] = $this->seededProfileWithPhoto();
        config(['jannayaks.ai.image_enhancement.provider' => 'fake']);
        config(['jannayaks.ai.image_enhancement.enabled' => true]);

        $service = app(\App\Services\ProfileMediaService::class);
        $service->uploadProfilePhoto($profile, \Illuminate\Http\UploadedFile::fake()->image('primary.jpg', 400, 500), $editor);
        $service->uploadProfilePhoto($profile, \Illuminate\Http\UploadedFile::fake()->image('optional2.jpg', 400, 500), $editor);
        $service->uploadProfilePhoto($profile, \Illuminate\Http\UploadedFile::fake()->image('optional3.jpg', 400, 500), $editor);

        $this->assertSame(
            1,
            \DB::table('photo_enhancement_runs')->count(),
            'optional photographs (2 and 3) must NEVER be enhanced — only the primary'
        );
    }

    // ---- 1.3 nameless-user guard ----

    public function test_nameless_user_gets_a_default_name_and_does_not_crash_filament(): void
    {
        $nameless = User::query()->create([
            'username' => 'noname.user',
            'email' => 'noname@test.invalid',
            'password' => \Illuminate\Support\Facades\Hash::make('SomeValid!Pass1'),
            'role' => User::ROLE_ADMIN,
            'account_status' => 'active',
        ]);

        $this->assertNotNull($nameless->fresh()->name, 'the creating hook must default the name');
        $this->assertSame('noname.user', $nameless->fresh()->name);

        // The admin dashboard renders without the getUserName() TypeError.
        $this->actingAs($nameless)->get('/admin')->assertOk();
    }
}
