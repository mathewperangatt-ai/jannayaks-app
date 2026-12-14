<?php

namespace App\Services;

use App\Models\Application;
use App\Models\ConsentRecord;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\QueryException;

/**
 * Writes ConsentRecord rows for legally relevant member consents (DPDP).
 *
 * Records are append-only evidence: values are server-generated (never taken
 * from client input beyond the acceptance act itself), idempotent per user +
 * consent key, and backed by a database unique index so concurrent requests
 * cannot create duplicates.
 *
 * Scope is deliberately narrow: interview AI-processing consent, the
 * applicant accuracy declaration made at submission, and publication-approval
 * consent. Not a general-purpose consent framework.
 */
class ConsentRecordingService
{
    public const NOTICE_VERSION = 'v1';

    public const KEY_INTERVIEW_AI_PROCESSING = 'interview.submission.ai_processing';

    public const KEY_ACCURACY_DECLARATION = 'interview.submission.accuracy_declaration';

    public const KEY_EDITORIAL_APPROVAL_PUBLICATION = 'editorial.approval.publication';

    public const KEY_APPLICATION_SOLICITATION_DECLARATION = 'application.solicitation_declaration';

    /** Version of the professional/business solicitation declaration wording shown on the application form. */
    public const SOLICITATION_DECLARATION_VERSION = 'v1';

    /**
     * Version of the applicant accuracy declaration wording presented at
     * submission (Online Interview and Direct Submission material upload).
     * The wording itself is pinned below in ACCURACY_NOTICE_WORDINGS; any
     * future wording change must be added there under a NEW version
     * identifier — never by editing an existing entry in place.
     */
    public const ACCURACY_DECLARATION_VERSION = 'v1';

    /**
     * Immutable, source-controlled record of the exact bilingual accuracy
     * declaration wording presented to applicants, by version. Historical
     * rows reference the version recorded at acceptance time.
     */
    public const ACCURACY_NOTICE_WORDINGS = [
        'v1' => [
            'en' => 'I confirm that the information and material I am providing are true and accurate to the best of my knowledge, and that I have the right to share them. I understand that JanNayaks does not independently verify them and that I am responsible for their accuracy.',
            'ml' => 'ഞാൻ സമർപ്പിക്കുന്ന വിവരങ്ങളും രേഖകളും എന്റെ അറിവിലും വിശ്വാസത്തിലും സത്യവും കൃത്യവുമാണെന്ന് ഇതിനാൽ സ്ഥിരീകരിക്കുന്നു. ഈ വിവരങ്ങളും രേഖകളും സമർപ്പിക്കുന്നതിനും പ്രസിദ്ധീകരണത്തിനായി ഉപയോഗിക്കുന്നതിനും എനിക്ക് ആവശ്യമായ അവകാശമുണ്ടെന്നും സ്ഥിരീകരിക്കുന്നു. JanNayaks ഈ വിവരങ്ങൾ സ്വതന്ത്രമായി സ്ഥിരീകരിക്കുന്നില്ലെന്നും അവയുടെ കൃത്യതയുടെ ഉത്തരവാദിത്തം എനിക്കാണെന്നും ഞാൻ മനസ്സിലാക്കുന്നു.',
        ],
    ];

    /** Retrieve the exact bilingual wording recorded for a notice version. */
    public static function accuracyNoticeWording(string $version): ?array
    {
        return self::ACCURACY_NOTICE_WORDINGS[$version] ?? null;
    }

    /** The accuracy declaration consent key is scoped per application. */
    public static function accuracyDeclarationKey(Application $application): string
    {
        return self::KEY_ACCURACY_DECLARATION.':'.$application->id;
    }

    /**
     * Record the applicant accuracy declaration made at submission, scoped
     * per application so a returning applicant's new application always
     * receives its own consent record. Append-only and idempotent within
     * the application-scoped key; historical v1 rows (recorded with the
     * unscoped interview key) are preserved untouched.
     */
    public function recordAccuracyDeclaration(
        Application $application,
        User $member,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): ConsentRecord {
        return $this->recordOnce(
            $member,
            self::accuracyDeclarationKey($application),
            $ipAddress,
            $userAgent,
            $application,
            null,
            self::ACCURACY_DECLARATION_VERSION,
        );
    }

    /**
     * Record the applicant's professional/business solicitation declaration
     * made on the application form, associated with the application it
     * relates to (the consent key is scoped per application, so a fresh
     * application after an expiry gets its own accurately-linked evidence).
     * Uses the shared per-key version so a future wording change records a
     * fresh acceptance.
     */
    public function recordSolicitationDeclaration(
        User $member,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?Application $application = null,
    ): ConsentRecord {
        return $this->recordOnce(
            $member,
            self::KEY_APPLICATION_SOLICITATION_DECLARATION.':'.($application?->id ?? 0),
            $ipAddress,
            $userAgent,
            $application,
            null,
            self::SOLICITATION_DECLARATION_VERSION,
        );
    }

    /**
     * Record the publication-approval consent against the exact application and
     * profile being approved. Called inside the approval transaction so that a
     * consent-write failure rolls the whole approval back.
     */
    public function recordPublicationApproval(
        Application $application,
        User $member,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): ConsentRecord {
        return $this->recordOnce(
            $member,
            self::KEY_EDITORIAL_APPROVAL_PUBLICATION,
            $ipAddress,
            $userAgent,
            $application,
            $application->profile_id !== null ? Profile::query()->find($application->profile_id) : null,
        );
    }

    public function recordOnce(
        User $user,
        string $consentKey,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?Application $application = null,
        ?Profile $profile = null,
        ?string $noticeVersion = null,
    ): ConsentRecord {
        $existing = ConsentRecord::query()
            ->where('user_id', $user->id)
            ->where('consent_key', $consentKey)
            ->first();

        if ($existing instanceof ConsentRecord) {
            return $existing;
        }

        try {
            return ConsentRecord::query()->create([
                'user_id' => $user->id,
                'application_id' => $application?->id,
                'profile_id' => $profile?->id,
                'consent_key' => mb_substr($consentKey, 0, 64),
                'consented' => true,
                'action_at' => now(),
                'notice_version' => $noticeVersion ?? self::NOTICE_VERSION,
                'ip_address' => $ipAddress !== null ? mb_substr($ipAddress, 0, 45) : null,
                'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 1000) : null,
            ]);
        } catch (QueryException $e) {
            // A concurrent request won the unique (user_id, consent_key) index;
            // that row is the durable record — return it instead of failing.
            if ($this->isDuplicateConsentViolation($e)) {
                $raced = ConsentRecord::query()
                    ->where('user_id', $user->id)
                    ->where('consent_key', $consentKey)
                    ->first();

                if ($raced instanceof ConsentRecord) {
                    return $raced;
                }
            }

            throw $e;
        }
    }

    private function isDuplicateConsentViolation(QueryException $e): bool
    {
        $message = $e->getMessage();

        return str_contains($message, 'consent_records_publication_approval_unique')
            || (str_contains($message, 'Unique violation') && str_contains($message, 'consent_records'));
    }
}
