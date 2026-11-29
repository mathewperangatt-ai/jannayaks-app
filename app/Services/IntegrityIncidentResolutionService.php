<?php

namespace App\Services;

use App\Models\IntegrityIncident;
use App\Models\User;
use App\Security\PublishedProfileAuthorizer;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Authorised resolution of integrity incidents (Wave 3 administration layer).
 *
 * Resolution is a REVIEW DECISION, not a repair: it records that an
 * authorised Security Administrator examined the evidence and made a
 * decision. It never deletes or overwrites evidence, never restores profile
 * visibility, never publishes anything, and never bypasses
 * ProfileIntegrityService — visibility restoration remains a separate
 * decision through the existing authorised restoration workflow and its
 * integrity checks.
 *
 * Access: exclusively the Jannayaks Security Administrator
 * (PublishedProfileAuthorizer::authorizeIncidentManagement). Ordinary
 * editorial staff, finance administrators and members are rejected and the
 * attempts recorded.
 */
class IntegrityIncidentResolutionService
{
    /** Minimum length of a meaningful resolution note. */
    private const MIN_NOTE_LENGTH = 10;

    public function __construct(
        private PublishedProfileAuthorizer $publishedProfiles,
        private StaffAuditLogger $audit,
    ) {}

    /**
     * Resolve one OPEN incident.
     *
     * Duplicate-safe: an already-resolved incident throws with its original
     * review information intact; nothing is mutated on a refused attempt.
     *
     * @return IntegrityIncident The fresh, resolved incident.
     */
    public function resolve(
        IntegrityIncident $incident,
        User $reviewer,
        string $resolutionNote,
        bool $confirmed = false,
    ): IntegrityIncident {
        $this->publishedProfiles->authorizeIncidentManagement($reviewer, 'integrity.incident_resolve');

        if (! $confirmed) {
            throw new InvalidArgumentException(
                'Resolution requires explicit confirmation that the evidence has been reviewed.',
            );
        }

        $note = trim($resolutionNote);
        if (mb_strlen($note) < self::MIN_NOTE_LENGTH) {
            throw new InvalidArgumentException(
                'A meaningful resolution note describing the review and decision is required.',
            );
        }

        return DB::transaction(function () use ($incident, $reviewer, $note): IntegrityIncident {
            /** @var IntegrityIncident $locked */
            $locked = IntegrityIncident::query()->whereKey($incident->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== IntegrityIncident::STATUS_OPEN) {
                throw new InvalidArgumentException(
                    'This incident has already been resolved by '
                    .($locked->resolved_by_user_id ? 'user #'.$locked->resolved_by_user_id : 'a previous reviewer')
                    .' — refusing the duplicate resolution. Original evidence and review are preserved.',
                );
            }

            $locked->forceFill([
                'status' => IntegrityIncident::STATUS_RESOLVED,
                'resolution_note' => $note,
                'resolved_by_user_id' => $reviewer->id,
                'resolved_at' => now(),
            ])->save();

            $this->audit->log(
                action: 'integrity.incident_resolved',
                subject: $locked->profile,
                before: [
                    'incident_id' => $locked->id,
                    'status' => IntegrityIncident::STATUS_OPEN,
                    'type' => $locked->type,
                ],
                after: [
                    'incident_id' => $locked->id,
                    'status' => IntegrityIncident::STATUS_RESOLVED,
                    'resolution_note' => $note,
                    'reviewer_user_id' => $reviewer->id,
                ],
                actor: $reviewer,
            );

            return $locked->fresh() ?? $locked;
        });
    }

    /**
     * True when the incident is open and eligible for resolution.
     */
    public function isEligible(IntegrityIncident $incident): bool
    {
        return $incident->status === IntegrityIncident::STATUS_OPEN;
    }
}
