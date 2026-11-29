<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrityIncident extends Model
{
    public const TYPE_PHOTOGRAPH_REFERENCE = 'photograph_reference';

    public const TYPE_PHOTOGRAPH_OBJECT = 'photograph_object';

    public const TYPE_EDITORIAL = 'editorial';

    public const TYPE_IDENTITY = 'identity';

    public const TYPE_OFFICES = 'public_offices';

    public const TYPE_VIDEO_LINKS = 'video_links';

    /** Published profile has no known-good snapshot; current state was not adopted. */
    public const TYPE_MISSING_SNAPSHOT = 'missing_snapshot';

    /**
     * The trusted snapshot's HMAC signature is present but invalid — evidence
     * of a database-level attempt to rewrite the trusted baseline without the
     * environment-held signing secret. Never raised for legacy unsigned rows.
     */
    public const TYPE_SNAPSHOT_SIGNATURE = 'snapshot_signature';

    public const STATUS_OPEN = 'open';

    /** Reviewer-approved resolution (evidence preserved; never deleted). */
    public const STATUS_RESOLVED = 'resolved';

    protected $fillable = [
        'profile_id',
        'run_id',
        'type',
        'status',
        'mode',
        'detection_reason',
        'expected_state',
        'observed_state',
        'detection_fingerprint',
        'signature',
        'enforced_at',
        'resolution_note',
        'resolved_by_user_id',
        'resolved_at',
        'correlated_event_ids',
        'detected_at',
    ];

    /** @return BelongsTo<User> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }

    protected function casts(): array
    {
        return [
            'expected_state' => 'array',
            'observed_state' => 'array',
            'correlated_event_ids' => 'array',
            'detected_at' => 'datetime',
            'resolved_at' => 'datetime',
            'enforced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Profile> */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'profile_id');
    }
}
