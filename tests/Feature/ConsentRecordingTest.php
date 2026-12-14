<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\ConsentRecord;
use App\Models\EditorialCustomerApproval;
use App\Models\User;
use App\Services\ConsentRecordingService;
use App\Services\CustomerEditorialWorkflowService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class ConsentRecordingTest extends TestCase
{
    use RefreshDatabase;

    public function test_interview_submission_records_ai_processing_and_accuracy_consents(): void
    {
        [$user, $application] = $this->seedPaidApplicationWithRequiredAnswers();
        config(['online_interview.submission.prevent_duplicate_within_seconds' => 0]);

        $this->actingAs($user)->postJson(route('online-interview.submit', ['application' => $application->id]), ['questionnaire_confirmed' => true, 'accuracy_confirmed' => true])
            ->assertOk();

        $this->assertSame(2, ConsentRecord::query()->count());
        $accuracyKey = ConsentRecordingService::accuracyDeclarationKey($application);
        $keys = ConsentRecord::query()->orderBy('consent_key')->pluck('consent_key')->all();
        $this->assertSame([
            $accuracyKey,
            ConsentRecordingService::KEY_INTERVIEW_AI_PROCESSING,
        ], $keys);

        $accuracy = ConsentRecord::query()
            ->where('consent_key', $accuracyKey)
            ->firstOrFail();
        $this->assertSame($user->id, (int) $accuracy->user_id);
        $this->assertSame($application->id, (int) $accuracy->application_id);
        $this->assertTrue((bool) $accuracy->consented);
        $this->assertNotNull($accuracy->action_at);
        // The recorded version pins the exact bilingual wording presented.
        $this->assertSame(
            ConsentRecordingService::ACCURACY_DECLARATION_VERSION,
            (string) $accuracy->notice_version,
        );
    }

    public function test_submission_is_rejected_without_the_accuracy_declaration(): void
    {
        [$user, $application] = $this->seedPaidApplicationWithRequiredAnswers();
        config(['online_interview.submission.prevent_duplicate_within_seconds' => 0]);

        $this->actingAs($user)
            // Deliberately omits accuracy_confirmed: the declaration must be mandatory.
            ->postJson(route('online-interview.submit', ['application' => $application->id]), ['questionnaire_confirmed' => true])
            ->assertStatus(422)
            ->assertJsonValidationErrors('accuracy_confirmed');

        // Nothing is submitted or recorded when the declaration is missing.
        $this->assertSame(0, ConsentRecord::query()->count());
        $this->assertNull($application->fresh()->online_interview_completed_at);
    }

    public function test_accuracy_declaration_is_recorded_per_application(): void
    {
        config(['online_interview.submission.prevent_duplicate_within_seconds' => 0]);
        [$user, $firstApplication] = $this->seedPaidApplicationWithRequiredAnswers();

        $this->actingAs($user)->postJson(route('online-interview.submit', ['application' => $firstApplication->id]), ['questionnaire_confirmed' => true, 'accuracy_confirmed' => true])
            ->assertOk();

        // A returning applicant's new application gets its own consent record.
        $secondApplication = Application::factory()->paid()->create([
            'user_id' => $user->id,
            'package_tier' => 'emerging',
            'source_method' => 'direct_submission',
            'broad_location' => 'Kozhikode',
            'full_name' => 'Consent Leader',
        ]);
        $file = \Illuminate\Http\UploadedFile::fake()->create('materials.pdf', 40, 'application/pdf');
        $this->actingAs($user)->postJson(route('applications.upload.material', ['application' => $secondApplication->id]), [
            'material_type' => 'biography',
            'material' => $file,
            'accuracy_confirmed' => true,
        ])->assertStatus(201);

        $records = ConsentRecord::query()
            ->where('consent_key', 'like', ConsentRecordingService::KEY_ACCURACY_DECLARATION.'%')
            ->orderBy('consent_key')
            ->get();
        $this->assertSame(2, $records->count());
        $this->assertSame(
            [ConsentRecordingService::accuracyDeclarationKey($firstApplication), ConsentRecordingService::accuracyDeclarationKey($secondApplication)],
            $records->pluck('consent_key')->all(),
        );
        $this->assertSame(
            [$firstApplication->id, $secondApplication->id],
            $records->pluck('application_id')->map(fn ($id) => (int) $id)->all(),
        );
    }

    public function test_direct_submission_upload_requires_the_accuracy_declaration(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $application = Application::factory()->paid()->create([
            'user_id' => $user->id,
            'package_tier' => 'emerging',
            'source_method' => 'direct_submission',
            'broad_location' => 'Kozhikode',
            'full_name' => 'Direct Submission Leader',
        ]);
        $file = \Illuminate\Http\UploadedFile::fake()->create('materials.pdf', 40, 'application/pdf');

        $this->actingAs($user)
            ->postJson(route('applications.upload.material', ['application' => $application->id]), [
                'material_type' => 'biography',
                'material' => $file,
                // Deliberately omits accuracy_confirmed.
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('accuracy_confirmed');

        // Material is rejected and no consent is recorded.
        $this->assertSame(0, $application->fresh()->sourceMaterials()->count());
        $this->assertSame(0, ConsentRecord::query()->count());
    }

    public function test_direct_submission_upload_records_the_accuracy_declaration(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $application = Application::factory()->paid()->create([
            'user_id' => $user->id,
            'package_tier' => 'emerging',
            'source_method' => 'direct_submission',
            'broad_location' => 'Kozhikode',
            'full_name' => 'Direct Submission Leader',
        ]);
        $file = \Illuminate\Http\UploadedFile::fake()->create('materials.pdf', 40, 'application/pdf');

        $this->actingAs($user)->postJson(route('applications.upload.material', ['application' => $application->id]), [
            'material_type' => 'biography',
            'material' => $file,
            'accuracy_confirmed' => true,
        ])->assertStatus(201);

        $this->assertSame(1, $application->fresh()->sourceMaterials()->count());
        $consent = ConsentRecord::query()
            ->where('consent_key', ConsentRecordingService::accuracyDeclarationKey($application))
            ->firstOrFail();
        $this->assertSame($user->id, (int) $consent->user_id);
        $this->assertSame($application->id, (int) $consent->application_id);
        $this->assertTrue((bool) $consent->consented);
        $this->assertNotNull($consent->action_at);
        $this->assertSame(
            ConsentRecordingService::ACCURACY_DECLARATION_VERSION,
            (string) $consent->notice_version,
        );

        // The upload flow must not touch the separate solicitation declaration.
        $this->assertSame(0, ConsentRecord::query()
            ->where('consent_key', ConsentRecordingService::KEY_APPLICATION_SOLICITATION_DECLARATION)
            ->count());
    }

    public function test_accuracy_notice_version_pins_the_exact_wording(): void
    {
        $wording = ConsentRecordingService::accuracyNoticeWording(
            ConsentRecordingService::ACCURACY_DECLARATION_VERSION,
        );

        $this->assertNotNull($wording);
        $this->assertStringContainsString('true and accurate to the best of my knowledge', $wording['en']);
        $this->assertStringContainsString('does not independently verify them', $wording['en']);
        $this->assertStringContainsString('സ്വതന്ത്രമായി സ്ഥിരീകരിക്കുന്നില്ല', $wording['ml']);
        // An unknown version must not resolve to a wording.
        $this->assertNull(ConsentRecordingService::accuracyNoticeWording('does-not-exist'));
    }

    public function test_direct_submission_upload_page_shows_the_declaration(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $application = Application::factory()->paid()->create([
            'user_id' => $user->id,
            'package_tier' => 'emerging',
            'source_method' => 'direct_submission',
            'broad_location' => 'Kozhikode',
            'full_name' => 'Direct Submission Leader',
        ]);

        $this->actingAs($user)->get(route('applications.upload.show', ['application' => $application->id]))
            ->assertOk()
            ->assertSee('accuracy_confirmed', false)
            ->assertSee('true and accurate to the best of my knowledge', false)
            ->assertSee('സ്വതന്ത്രമായി സ്ഥിരീകരിക്കുന്നില്ല', false);
    }

    public function test_repeated_recording_is_idempotent_per_user_and_key(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $service = app(ConsentRecordingService::class);

        $first = $service->recordOnce($user, ConsentRecordingService::KEY_INTERVIEW_AI_PROCESSING, '203.0.113.9', 'UA');
        $second = $service->recordOnce($user, ConsentRecordingService::KEY_INTERVIEW_AI_PROCESSING, '198.51.100.1', 'Other');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, ConsentRecord::query()->where('user_id', $user->id)->count());
    }

    public function test_distinct_consent_keys_get_distinct_rows(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $service = app(ConsentRecordingService::class);

        $service->recordOnce($user, ConsentRecordingService::KEY_INTERVIEW_AI_PROCESSING);
        $service->recordOnce($user, ConsentRecordingService::KEY_EDITORIAL_APPROVAL_PUBLICATION);

        $this->assertSame(2, ConsentRecord::query()->where('user_id', $user->id)->count());
    }

    public function test_customer_approval_records_publication_consent(): void
    {
        [$member, $application, $englishId] = $this->seedApprovablePreview();

        $this->actingAs($member)->post(route('applications.preview.approve', ['application' => $application->id]), [
            'english_editorial_content_id' => $englishId,
            'confirm_approval' => true,
        ])->assertRedirect();

        $consent = ConsentRecord::query()
            ->where('consent_key', ConsentRecordingService::KEY_EDITORIAL_APPROVAL_PUBLICATION)
            ->firstOrFail();
        $this->assertSame($member->id, (int) $consent->user_id);
        // Durable linkage: the consent names the exact application and profile approved.
        $this->assertSame($application->id, (int) $consent->application_id);
        $this->assertSame($application->fresh()->profile_id, (int) $consent->profile_id);
        $this->assertTrue((bool) $consent->consented);
        $this->assertNotNull($consent->action_at);
        $this->assertSame(ConsentRecordingService::NOTICE_VERSION, (string) $consent->notice_version);

        // Approval itself succeeded.
        $this->assertSame(Application::STATUS_AWAITING_PUBLICATION, $application->fresh()->status);
    }

    public function test_approval_requires_explicit_confirmation(): void
    {
        [$member, $application, $englishId] = $this->seedApprovablePreview();

        $this->actingAs($member)->post(route('applications.preview.approve', ['application' => $application->id]), [
            'english_editorial_content_id' => $englishId,
        ])->assertSessionHasErrors('confirm_approval');

        $this->assertSame(0, ConsentRecord::query()->count());
        $this->assertNull($application->fresh()->customer_approved_at);
        $this->assertSame(0, EditorialCustomerApproval::query()->count());
    }

    public function test_publication_approval_consent_is_atomic_with_approval(): void
    {
        [$member, $application, $englishId] = $this->seedApprovablePreview();

        // Simulate a consent-write failure inside the approval transaction.
        $this->app->bind(ConsentRecordingService::class, fn () => new class
        {
            public function recordPublicationApproval(): void
            {
                throw new RuntimeException('consent write failed');
            }
        });

        $service = app(CustomerEditorialWorkflowService::class);

        $thrown = null;
        try {
            $service->approvePreview($application->fresh(), $member, $englishId);
        } catch (RuntimeException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown, 'Consent failure must abort the approval.');

        // Rolled back: no approval, no status change, no consent row.
        $this->assertSame(0, EditorialCustomerApproval::query()->count());
        $this->assertSame(0, ConsentRecord::query()->count());
        $this->assertSame(Application::STATUS_EDITORIAL_APPROVED, $application->fresh()->status);
        $this->assertNull($application->fresh()->customer_approved_at);
    }

    public function test_duplicate_publication_consent_records_are_rejected_at_database_level(): void
    {
        [$member, $application, $englishId] = $this->seedApprovablePreview();

        $this->actingAs($member)->post(route('applications.preview.approve', ['application' => $application->id]), [
            'english_editorial_content_id' => $englishId,
            'confirm_approval' => true,
        ])->assertRedirect();

        $this->assertSame(1, ConsentRecord::query()->count());

        // A concurrent duplicate insert violates the (user_id, consent_key) unique index.
        // Nested transaction: contains the Postgres transaction abort to a savepoint.
        $duplicateRejected = false;
        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($member) {
                ConsentRecord::query()->create([
                    'user_id' => $member->id,
                    'consent_key' => ConsentRecordingService::KEY_EDITORIAL_APPROVAL_PUBLICATION,
                    'consented' => true,
                    'action_at' => now(),
                    'notice_version' => ConsentRecordingService::NOTICE_VERSION,
                ]);
            });
        } catch (QueryException) {
            $duplicateRejected = true;
        }

        $this->assertTrue($duplicateRejected, 'Database must reject duplicate publication-consent records.');
        $this->assertSame(1, ConsentRecord::query()->count());
    }

    public function test_repeated_publication_approval_reuses_the_same_consent_record(): void
    {
        [$member, $application, $englishId] = $this->seedApprovablePreview();
        $service = app(ConsentRecordingService::class);

        $first = $service->recordPublicationApproval($application, $member, '203.0.113.5', 'UA');
        $second = $service->recordPublicationApproval($application, $member, '198.51.100.7', 'UA2');

        $this->assertSame($first->id, $second->id);
        $this->assertSame($application->id, (int) $second->application_id);
        $this->assertSame(1, ConsentRecord::query()->count());
    }

    /**
     * @return array{0: User, 1: Application}
     */
    private function seedPaidApplicationWithRequiredAnswers(): array
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'mobile_verified_at' => now()]);
        $application = Application::factory()->paid()->create([
            'user_id' => $user->id,
            'package_tier' => 'emerging',
            'source_method' => 'online_interview',
            'broad_location' => 'Kozhikode',
            'full_name' => 'Consent Leader',
        ]);

        $ids = \App\Support\OnlineInterviewCatalog::progress('emerging', [])['missing_required'];
        $answers = [];
        foreach ($ids as $id) {
            $answers[$id] = 'A consented answer.';
        }
        $this->actingAs($user)->patchJson(route('online-interview.save', ['application' => $application->id]), ['answers' => $answers])
            ->assertOk();

        return [$user, $application->fresh()];
    }

    /**
     * Seed the full editorial state machine up to an approvable released preview.
     *
     * @return array{0: User, 1: Application, 2: int}
     */
    private function seedApprovablePreview(): array
    {
        config(['jannayaks.ai.provider' => 'fake']);
        $editor = User::factory()->editor()->create();
        $member = User::factory()->create();
        $application = Application::factory()->paid()->create([
            'user_id' => $member->id,
            'full_name' => 'Approval Consent Leader',
            'package_tier' => 'emerging',
            'source_method' => 'online_interview',
            'broad_location' => 'Kozhikode',
            'status' => Application::STATUS_AWAITING_EDITORIAL_REVIEW,
        ]);
        \App\Models\InterviewAnswer::query()->create([
            'application_id' => $application->id,
            'user_id' => $member->id,
            'question_id' => 'q1',
            'original_answer' => 'Served the community since 2005.',
            'answered_at' => now(),
        ]);

        app(\App\Services\EditorialGenerationService::class)->generateForApplication($application->fresh(), $editor);

        $english = \App\Models\EditorialContent::query()
            ->where('profile_id', $application->fresh()->profile_id)
            ->where('language', \App\Models\EditorialContent::LANGUAGE_EN)
            ->orderByDesc('version_number')
            ->firstOrFail();
        $english->forceFill([
            'status' => \App\Models\EditorialContent::STATUS_APPROVED,
            'reviewed_by_id' => $editor->id,
        ])->save();

        app(\App\Services\CustomerEditorialWorkflowService::class)->releaseForCustomerPreview($application->fresh(), $editor);

        return [$member, $application->fresh(), (int) $english->id];
    }
}
