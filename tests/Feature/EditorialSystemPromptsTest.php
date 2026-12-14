<?php

namespace Tests\Feature;

use App\Models\EditorialContent;
use App\Services\ConsentRecordingService;
use App\Services\PhotoEnhancementService;
use App\Support\EditorialSystemPrompts;
use Tests\TestCase;

/**
 * Living-Person Assumption (authorised wording) must appear in every
 * authoritative AI prompt; explicit death indications must map to the
 * DECEASED_INDICATION_REVIEW review flag, while indirect indications must
 * never fabricate it; AI photo enhancement stays suspended by default.
 */
class EditorialSystemPromptsTest extends TestCase
{
    public function test_all_three_prompts_carry_the_living_person_assumption(): void
    {
        foreach ([
            'english master' => EditorialSystemPrompts::englishMaster(),
            'gpt malayalam' => EditorialSystemPrompts::malayalamAdaptation(),
            'claude malayalam' => EditorialSystemPrompts::claudeMalayalamAdaptation(),
        ] as $surface => $prompt) {
            $this->assertStringContainsString('LIVING-PERSON ASSUMPTION', $prompt, $surface);
            $this->assertStringContainsString(
                'assume that the profile subject is a living person unless their death has been explicitly confirmed',
                $prompt,
                $surface,
            );
            $this->assertStringContainsString(
                'Do not infer or assume that a person is deceased based on past-tense wording, historical achievements, age, photographs or other indirect indications.',
                $prompt,
                $surface,
            );
            $this->assertStringContainsString('DECEASED_INDICATION_REVIEW', $prompt, $surface);
            $this->assertStringContainsString(
                'Jannayaks currently accepts profiles of living persons only.',
                $prompt,
                $surface,
            );
        }
    }

    public function test_deceased_indication_review_is_an_allowed_review_flag(): void
    {
        $this->assertContains(
            EditorialContent::FLAG_DECEASED_INDICATION_REVIEW,
            EditorialContent::ALLOWED_REVIEW_FLAGS,
        );

        // An AI run explicitly emitting the flag must survive sanitisation.
        $this->assertSame(
            [EditorialContent::FLAG_DECEASED_INDICATION_REVIEW],
            EditorialContent::sanitizeReviewFlags(['DECEASED_INDICATION_REVIEW']),
        );

        // Mixed flags keep the deceased indication alongside existing flags.
        $this->assertSame(
            [EditorialContent::FLAG_CLAIM_REVIEW, EditorialContent::FLAG_DECEASED_INDICATION_REVIEW],
            EditorialContent::sanitizeReviewFlags(['CLAIM_REVIEW', 'DECEASED_INDICATION_REVIEW']),
        );
    }

    public function test_unknown_flags_are_dropped_and_no_flags_are_fabricated(): void
    {
        // Past-tense wording or historical achievements alone cannot produce the
        // flag: flags originate only from model output and are whitelisted here.
        $this->assertSame(
            [],
            EditorialContent::sanitizeReviewFlags(['PAST_TENSE_SPECULATION', 'HISTORICAL_ACHIEVEMENT_INFERENCE']),
        );

        $this->assertSame([], EditorialContent::sanitizeReviewFlags(null));

        // Duplicates collapse; unknown flags are dropped; allowed flags survive.
        $this->assertSame(
            [EditorialContent::FLAG_DECEASED_INDICATION_REVIEW],
            EditorialContent::sanitizeReviewFlags(['DECEASED_INDICATION_REVIEW', 'NOT_A_REAL_FLAG', 'DECEASED_INDICATION_REVIEW']),
        );
        $this->assertSame(
            [],
            EditorialContent::sanitizeReviewFlags(['NOT_A_REAL_FLAG']),
        );
    }

    public function test_ai_photo_enhancement_remains_suspended_by_default(): void
    {
        config(['jannayaks.ai.image_enhancement.enabled' => null]);
        config(['jannayaks.payments.testing_mode' => false]);
        $this->assertFalse(app(PhotoEnhancementService::class)->enabled());

        // Even under payments testing mode the suspension holds.
        config(['jannayaks.payments.testing_mode' => true]);
        config(['jannayaks.ai.image_enhancement.enabled' => null]);
        $this->assertFalse(app(PhotoEnhancementService::class)->enabled());
    }

    public function test_accuracy_declaration_wording_remains_pinned(): void
    {
        // Guard the close-out correction: the versioned wording map must keep
        // resolving for the recorded accuracy-declaration version.
        $wording = ConsentRecordingService::accuracyNoticeWording(
            ConsentRecordingService::ACCURACY_DECLARATION_VERSION,
        );
        $this->assertNotNull($wording);
        $this->assertStringContainsString('true and accurate to the best of my knowledge', $wording['en']);
    }
}
