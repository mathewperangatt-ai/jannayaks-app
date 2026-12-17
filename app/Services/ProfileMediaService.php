<?php

namespace App\Services;

use App\Models\Application;
use App\Models\MediaItem;
use App\Models\Profile;
use App\Models\User;
use App\Services\PhotoEnhancementService;
use App\Support\ProfileEntitlements;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ProfileMediaService
{
    public function __construct(
        private StaffAuditLogger $audit,
        private ProfilePhotoOptimizer $optimizer,
        private \App\Security\PublishedProfileAuthorizer $publishedProfiles,
    ) {}

    public function publicDisk(): string
    {
        return (string) config('jannayaks.media.public_disk', 'public');
    }

    public function photoSlotLimitForTier(string $tier): int
    {
        $packages = (array) config('jannayaks.tier_pricing.packages', []);
        $slots = (int) data_get($packages, $tier.'.photo_slots', 0);

        return max(0, $slots);
    }

    public function photoSlotLimitForApplication(Application $application): int
    {
        return ProfileEntitlements::photoSlots($application);
    }

    public function photoLimitMessage(int $limit): string
    {
        return 'Each profile may include a maximum of '.$limit.' photograph'.($limit === 1 ? '' : 's').'.';
    }

    public function photoSlotLimitForProfile(Profile $profile): int
    {
        $profile->loadMissing('application');
        $application = $profile->application;
        if (! $application instanceof Application) {
            return 0;
        }

        return $this->photoSlotLimitForApplication($application);
    }

    public function authoritativeTier(Profile $profile): ?string
    {
        $profile->loadMissing('application');
        $application = $profile->application;

        if (! $application instanceof Application) {
            return null;
        }

        $tier = (string) $application->package_tier;

        return in_array($tier, ['emerging', 'accomplished', 'distinguished'], true) ? $tier : null;
    }

    /**
     * Slot usage: pending + approved photographs. Rejected photos do not consume slots.
     */
    public function profilePhotoCount(Profile $profile): int
    {
        return $profile->media()
            ->where('media_type', MediaItem::TYPE_PROFILE_PHOTO)
            ->whereIn('review_status', [MediaItem::REVIEW_PENDING, MediaItem::REVIEW_APPROVED])
            ->count();
    }

    /**
     * @throws ValidationException
     */
    public function uploadProfilePhoto(
        Profile $profile,
        UploadedFile $file,
        User $actor,
        ?string $altText = null,
        bool $makePrimary = false,
        ?int $exemptMediaId = null,
    ): MediaItem {
        $this->assertOwnedByMemberOrStaff($profile, $actor);
        $this->assertMemberMayMutateProfileContent($profile, $actor);

        $tier = $this->authoritativeTier($profile);
        if ($tier === null) {
            throw ValidationException::withMessages([
                'photo' => 'Profile package tier could not be determined.',
            ]);
        }

        $limit = $this->photoSlotLimitForProfile($profile);
        if ($limit < 1) {
            throw ValidationException::withMessages([
                'photo' => 'This package does not include profile photographs.',
            ]);
        }

        $this->assertValidImageUpload($file);

        $disk = $this->publicDisk();
        $objectKey = $this->makeObjectKey($profile, 'jpg');

        // Optimize outside the DB transaction (CPU-bound); store only processed bytes.
        // M-05: processing failures (dimension violations caught at the optimizer
        // boundary as defence-in-depth, malformed image data that passed header
        // inspection) surface as a friendly field error — never a fatal or an
        // internal-detail 500. Logged server-side.
        try {
            $processed = $this->optimizer->processAndStore($file, $disk, $objectKey);
        } catch (RuntimeException $processingFailure) {
            report($processingFailure);

            throw ValidationException::withMessages([
                'photo' => 'The photograph could not be processed. Please try a different image.',
            ]);
        }

        try {
            $item = DB::transaction(function () use ($profile, $actor, $altText, $makePrimary, $limit, $disk, $processed, $exemptMediaId): MediaItem {
                $existing = MediaItem::query()
                    ->where('mediable_type', $profile->getMorphClass())
                    ->where('mediable_id', $profile->id)
                    ->where('media_type', MediaItem::TYPE_PROFILE_PHOTO)
                    ->whereIn('review_status', [MediaItem::REVIEW_PENDING, MediaItem::REVIEW_APPROVED])
                    // Photo-replacement approvals temporarily exempt the outgoing
                    // primary from the slot count: the replacement is uploaded
                    // before the old photograph is retired, and the retire step
                    // runs inside this same transaction.
                    ->when($exemptMediaId !== null, fn ($query) => $query->where('id', '!=', $exemptMediaId))
                    ->lockForUpdate()
                    ->get();

                if ($existing->count() >= $limit) {
                    throw ValidationException::withMessages([
                        'photo' => $this->photoLimitMessage($limit),
                    ]);
                }

                $shouldBePrimary = $makePrimary || $existing->isEmpty();
                $nextOrder = ((int) $existing->max('display_order')) + 1;

                if ($shouldBePrimary) {
                    MediaItem::query()
                        ->where('mediable_type', $profile->getMorphClass())
                        ->where('mediable_id', $profile->id)
                        ->where('media_type', MediaItem::TYPE_PROFILE_PHOTO)
                        ->where('is_primary', true)
                        ->update(['is_primary' => false]);
                }

                $item = MediaItem::query()->create([
                    'mediable_type' => $profile->getMorphClass(),
                    'mediable_id' => $profile->id,
                    'media_type' => MediaItem::TYPE_PROFILE_PHOTO,
                    'storage_path_key' => $processed['path'],
                    'disk' => $disk,
                    'caption' => null,
                    'alt_text' => $this->sanitizeAltText($altText),
                    'display_order' => max(1, $nextOrder),
                    'is_primary' => $shouldBePrimary,
                    'uploaded_by_id' => $actor->id,
                    // Never public until staff approval — even if requested as primary.
                    'privacy' => MediaItem::PRIVACY_PRIVATE,
                    'review_status' => MediaItem::REVIEW_PENDING,
                    'mime_type' => $processed['mime_type'],
                    'size_bytes' => $processed['size_bytes'],
                    'photo_sha256' => $processed['sha256'],
                    'width' => $processed['width'],
                    'height' => $processed['height'],
                ]);

                $this->audit->log(
                    action: 'media.profile_photo_uploaded',
                    subject: $item,
                    before: null,
                    after: [
                        'profile_id' => $profile->id,
                        'media_id' => $item->id,
                        'is_primary' => $item->is_primary,
                        'review_status' => $item->review_status,
                        'privacy' => $item->privacy,
                        'disk' => $item->disk,
                        'mime_type' => $item->mime_type,
                        'size_bytes' => $item->size_bytes,
                        'width' => $item->width,
                        'height' => $item->height,
                    ],
                    actor: $actor,
                );

                return $item;
            });
        } catch (Throwable $e) {
            try {
                Storage::disk($disk)->delete($processed['path']);
            } catch (Throwable) {
                //
            }
            throw $e;
        }

        // Optional AI enhancement — dispatched AFTER the upload transaction
        // has committed, and itself unable to fail the upload under any
        // circumstance (disabled/no-candidate/no-error visible to customer).
        try {
            app(PhotoEnhancementService::class)->dispatchForSource($item, $actor);
        } catch (Throwable) {
            // Enhancement is a convenience, never a dependency.
        }

        return $item;
    }

    /**
     * Member/staff preference only. Does not make an unapproved photo publicly visible.
     *
     * @throws ValidationException
     */
    public function setPrimary(Profile $profile, MediaItem $media, User $actor): MediaItem
    {
        $this->assertPublishedPhotoAuthority($profile, $actor, 'photos.published.set_primary');
        $this->assertOwnedByMemberOrStaff($profile, $actor);
        $this->assertMemberMayMutateProfileContent($profile, $actor);
        $this->assertMediaBelongsToProfile($profile, $media);

        if ($media->media_type !== MediaItem::TYPE_PROFILE_PHOTO) {
            throw ValidationException::withMessages([
                'media' => 'Only profile photographs can be primary.',
            ]);
        }

        if ($media->review_status === MediaItem::REVIEW_REJECTED) {
            throw ValidationException::withMessages([
                'media' => 'Rejected photographs cannot be set as primary.',
            ]);
        }

        return DB::transaction(function () use ($profile, $media, $actor): MediaItem {
            MediaItem::query()
                ->where('mediable_type', $profile->getMorphClass())
                ->where('mediable_id', $profile->id)
                ->where('media_type', MediaItem::TYPE_PROFILE_PHOTO)
                ->lockForUpdate()
                ->get();

            MediaItem::query()
                ->where('mediable_type', $profile->getMorphClass())
                ->where('mediable_id', $profile->id)
                ->where('media_type', MediaItem::TYPE_PROFILE_PHOTO)
                ->where('is_primary', true)
                ->whereKeyNot($media->id)
                ->update(['is_primary' => false]);

            $before = ['is_primary' => (bool) $media->is_primary];
            $media->forceFill(['is_primary' => true])->save();

            $this->audit->log(
                action: 'media.profile_photo_primary_set',
                subject: $media,
                before: $before,
                after: [
                    'is_primary' => true,
                    'profile_id' => $profile->id,
                    'review_status' => $media->review_status,
                ],
                actor: $actor,
            );

            app(ProfileIntegrityService::class)->refreshSnapshot(
                $profile,
                'media.profile_photo_primary_set',
            );

            return $media->fresh() ?? $media;
        });
    }

    /**
     * @throws ValidationException
     */
    public function approve(MediaItem $media, User $reviewer, ?string $note = null): MediaItem
    {
        $approveProfile = $media->mediable_type === Profile::class ? Profile::query()->find($media->mediable_id) : null;
        if ($approveProfile !== null) {
            $this->assertPublishedPhotoAuthority($approveProfile, $reviewer, 'photos.published.approve');
        }
        if (! $reviewer->canManageEditorial() && ! $reviewer->canManagePublishedProfiles()) {
            throw ValidationException::withMessages([
                'media' => 'You are not allowed to approve photographs.',
            ]);
        }

        // Separation of duties: the uploader of a photograph can never approve it.
        // Fail closed when uploader identity is missing (legacy rows after user
        // deletion) — such photographs require an administrator to resolve.
        if ($media->uploaded_by_id === null) {
            throw ValidationException::withMessages([
                'media' => 'This photograph has no recorded uploader and cannot be approved. Contact an administrator.',
            ]);
        }

        // Wave 3 carve-out: an approved member photograph replacement is a
        // single audited operation by the Security Administrator (operator-
        // approver). The submitter of record remains the member (request row
        // + audit). Separation of duties continues to apply everywhere else.
        $selfApprovalExempt = $reviewer->isSecurityAdmin();

        if (! $selfApprovalExempt && (int) $media->uploaded_by_id === (int) $reviewer->id) {
            $this->audit->log(
                action: 'media.profile_photo_approval_denied',
                subject: $media,
                before: ['review_status' => $media->review_status],
                after: ['reason' => 'uploader_cannot_approve_own_upload'],
                actor: $reviewer,
            );

            throw ValidationException::withMessages([
                'media' => 'A photograph cannot be approved by the person who uploaded it. A different reviewer must approve it.',
            ]);
        }

        if ($media->media_type !== MediaItem::TYPE_PROFILE_PHOTO) {
            throw ValidationException::withMessages([
                'media' => 'Only profile photographs can be approved here.',
            ]);
        }

        if ($media->review_status !== MediaItem::REVIEW_PENDING) {
            throw ValidationException::withMessages([
                'media' => 'Only pending photographs can be approved.',
            ]);
        }

        $profile = $media->mediable;
        if (! $profile instanceof Profile) {
            throw ValidationException::withMessages([
                'media' => 'Photograph owner is invalid.',
            ]);
        }

        return DB::transaction(function () use ($media, $reviewer, $note, $profile): MediaItem {
            $media = MediaItem::query()->whereKey($media->id)->lockForUpdate()->firstOrFail();

            $limit = ProfileEntitlements::photoLimit();
            $visibleApproved = MediaItem::query()
                ->where('mediable_type', $profile->getMorphClass())
                ->where('mediable_id', $profile->id)
                ->where('media_type', MediaItem::TYPE_PROFILE_PHOTO)
                ->where('review_status', MediaItem::REVIEW_APPROVED)
                ->where('privacy', MediaItem::PRIVACY_PUBLIC)
                ->whereKeyNot($media->id)
                ->lockForUpdate()
                ->get(['id'])
                ->count();
            if ($visibleApproved >= $limit) {
                throw ValidationException::withMessages([
                    'media' => "This profile already has the maximum of {$limit} approved photographs. Reject or remove one before approving another.",
                ]);
            }

            $before = [
                'review_status' => $media->review_status,
                'privacy' => $media->privacy,
                'is_primary' => $media->is_primary,
            ];

            $media->forceFill([
                'review_status' => MediaItem::REVIEW_APPROVED,
                'privacy' => MediaItem::PRIVACY_PUBLIC,
                'reviewed_by_user_id' => $reviewer->id,
                'reviewed_at' => now(),
                'review_note' => $this->sanitizeNote($note),
            ])->save();

            // If this photo is the member-requested primary, ensure uniqueness among approved set.
            if ($media->is_primary) {
                MediaItem::query()
                    ->where('mediable_type', $profile->getMorphClass())
                    ->where('mediable_id', $profile->id)
                    ->where('media_type', MediaItem::TYPE_PROFILE_PHOTO)
                    ->where('is_primary', true)
                    ->whereKeyNot($media->id)
                    ->update(['is_primary' => false]);
            }

            $this->audit->log(
                action: 'media.profile_photo_approved',
                subject: $media,
                before: $before,
                after: [
                    'review_status' => MediaItem::REVIEW_APPROVED,
                    'privacy' => MediaItem::PRIVACY_PUBLIC,
                    'is_primary' => $media->is_primary,
                    'profile_id' => $profile->id,
                ],
                actor: $reviewer,
            );

            // Keep the published profile's known-good snapshot in step with
            // the authorized public photo state (same transaction).
            app(ProfileIntegrityService::class)->refreshSnapshot(
                $profile,
                'media.profile_photo_approved',
            );

            return $media->fresh() ?? $media;
        });
    }

    /**
     * @throws ValidationException
     */
    public function reject(MediaItem $media, User $reviewer, ?string $note = null): MediaItem
    {
        $rejectProfile = $media->mediable_type === Profile::class ? Profile::query()->find($media->mediable_id) : null;
        if ($rejectProfile !== null) {
            $this->assertPublishedPhotoAuthority($rejectProfile, $reviewer, 'photos.published.reject');
        }
        if (! $reviewer->canManageEditorial() && ! $reviewer->canManagePublishedProfiles()) {
            throw ValidationException::withMessages([
                'media' => 'You are not allowed to reject photographs.',
            ]);
        }

        if ($media->media_type !== MediaItem::TYPE_PROFILE_PHOTO) {
            throw ValidationException::withMessages([
                'media' => 'Only profile photographs can be rejected here.',
            ]);
        }

        if ($media->review_status !== MediaItem::REVIEW_PENDING) {
            throw ValidationException::withMessages([
                'media' => 'Only pending photographs can be rejected.',
            ]);
        }

        $profile = $media->mediable;
        if (! $profile instanceof Profile) {
            throw ValidationException::withMessages([
                'media' => 'Photograph owner is invalid.',
            ]);
        }

        return DB::transaction(function () use ($media, $reviewer, $note, $profile): MediaItem {
            $media = MediaItem::query()->whereKey($media->id)->lockForUpdate()->firstOrFail();
            $wasPrimary = (bool) $media->is_primary;
            $before = [
                'review_status' => $media->review_status,
                'privacy' => $media->privacy,
                'is_primary' => $wasPrimary,
            ];

            $media->forceFill([
                'review_status' => MediaItem::REVIEW_REJECTED,
                'privacy' => MediaItem::PRIVACY_PRIVATE,
                'is_primary' => false,
                'reviewed_by_user_id' => $reviewer->id,
                'reviewed_at' => now(),
                'review_note' => $this->sanitizeNote($note),
            ])->save();

            if ($wasPrimary) {
                $next = MediaItem::query()
                    ->where('mediable_type', $profile->getMorphClass())
                    ->where('mediable_id', $profile->id)
                    ->where('media_type', MediaItem::TYPE_PROFILE_PHOTO)
                    ->whereIn('review_status', [MediaItem::REVIEW_PENDING, MediaItem::REVIEW_APPROVED])
                    ->orderByRaw("CASE review_status WHEN 'approved' THEN 0 WHEN 'pending_review' THEN 1 ELSE 2 END")
                    ->orderBy('display_order')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->first();

                if ($next) {
                    $next->forceFill(['is_primary' => true])->save();
                }
            }

            $this->audit->log(
                action: 'media.profile_photo_rejected',
                subject: $media,
                before: $before,
                after: [
                    'review_status' => MediaItem::REVIEW_REJECTED,
                    'privacy' => MediaItem::PRIVACY_PRIVATE,
                    'is_primary' => false,
                    'profile_id' => $profile->id,
                ],
                actor: $reviewer,
            );

            return $media->fresh() ?? $media;
        });
    }

    /**
     * @throws ValidationException
     */
    public function deletePhoto(Profile $profile, MediaItem $media, User $actor): void
    {
        $this->assertOwnedByMemberOrStaff($profile, $actor);
        $this->assertMemberMayMutateProfileContent($profile, $actor);
        $this->assertMediaBelongsToProfile($profile, $media);

        if ($media->media_type !== MediaItem::TYPE_PROFILE_PHOTO) {
            throw ValidationException::withMessages([
                'media' => 'Only profile photographs can be removed here.',
            ]);
        }

        $this->assertPublishedPhotoAuthority($profile, $actor, 'photos.published.delete');

        // Members may not delete a currently public approved photo that is the sole live portrait
        // without staff — they may remove pending/rejected freely. Staff may delete any.
        // "Staff" here means editorial capability OR published-profile authority
        // (Security Admin / legacy admin) — the same dual check used by approve()
        // and setPrimary() in this service. Without the second arm, a Security
        // Admin approving an authorised photograph replacement on a full
        // published profile (PhotoReplacementRequestService::approve → the
        // retire-the-outgoing-primary step) would be wrongly treated as an
        // ordinary member and blocked, making every such approval fail.
        if (! $actor->canManageEditorial()
            && ! $actor->canManagePublishedProfiles()
            && $media->review_status === MediaItem::REVIEW_APPROVED
            && $media->privacy === MediaItem::PRIVACY_PUBLIC
            && $profile->isPubliclyListed()) {
            $approvedCount = MediaItem::query()
                ->where('mediable_type', $profile->getMorphClass())
                ->where('mediable_id', $profile->id)
                ->where('media_type', MediaItem::TYPE_PROFILE_PHOTO)
                ->where('review_status', MediaItem::REVIEW_APPROVED)
                ->count();

            if ($approvedCount <= 1) {
                throw ValidationException::withMessages([
                    'media' => 'The live public photograph cannot be removed until a replacement is approved.',
                ]);
            }
        }

        DB::transaction(function () use ($profile, $media, $actor): void {
            $wasPrimary = (bool) $media->is_primary;
            $disk = filled($media->disk) ? (string) $media->disk : $this->publicDisk();
            $path = (string) $media->storage_path_key;

            $this->audit->log(
                action: 'media.profile_photo_deleted',
                subject: $media,
                before: [
                    'profile_id' => $profile->id,
                    'media_id' => $media->id,
                    'is_primary' => $wasPrimary,
                    'review_status' => $media->review_status,
                    'disk' => $disk,
                ],
                after: null,
                actor: $actor,
            );

            $media->delete();

            if ($wasPrimary) {
                $next = MediaItem::query()
                    ->where('mediable_type', $profile->getMorphClass())
                    ->where('mediable_id', $profile->id)
                    ->where('media_type', MediaItem::TYPE_PROFILE_PHOTO)
                    ->whereIn('review_status', [MediaItem::REVIEW_PENDING, MediaItem::REVIEW_APPROVED])
                    ->orderByRaw("CASE review_status WHEN 'approved' THEN 0 WHEN 'pending_review' THEN 1 ELSE 2 END")
                    ->orderBy('display_order')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->first();

                if ($next) {
                    $next->forceFill(['is_primary' => true])->save();
                }
            }

            if ($path !== '') {
                try {
                    Storage::disk($disk)->delete($path);
                } catch (Throwable) {
                    //
                }
            }

            app(ProfileIntegrityService::class)->refreshSnapshot(
                $profile,
                'media.profile_photo_deleted',
            );
        });
    }

    /**
     * @throws ValidationException
     */
    private function assertValidImageUpload(UploadedFile $file): void
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                'photo' => 'Uploaded file is not valid.',
            ]);
        }

        $maxKb = (int) config('jannayaks.media.max_upload_kb', 5120);
        if ($file->getSize() > ($maxKb * 1024)) {
            throw ValidationException::withMessages([
                'photo' => "Photographs must be {$maxKb} KB or smaller.",
            ]);
        }

        $ext = Str::lower((string) $file->getClientOriginalExtension());
        $forbidden = array_map('strtolower', (array) config('jannayaks.media.forbidden_extensions', []));
        if ($ext !== '' && in_array($ext, $forbidden, true)) {
            throw ValidationException::withMessages([
                'photo' => 'This file type is not allowed.',
            ]);
        }

        $allowedExt = array_map('strtolower', (array) config('jannayaks.media.allowed_extensions', []));
        if ($ext === '' || ! in_array($ext, $allowedExt, true)) {
            throw ValidationException::withMessages([
                'photo' => 'Only JPEG, PNG, or WebP photographs are allowed.',
            ]);
        }

        $mime = (string) ($file->getMimeType() ?: '');
        $allowedMimes = (array) config('jannayaks.media.allowed_mime_types', []);
        if (! in_array($mime, $allowedMimes, true)) {
            throw ValidationException::withMessages([
                'photo' => 'Only JPEG, PNG, or WebP photographs are allowed.',
            ]);
        }

        $path = $file->getRealPath();
        if (! is_string($path) || $path === '') {
            throw ValidationException::withMessages([
                'photo' => 'Uploaded file is not valid.',
            ]);
        }

        // M-05: getimagesize() reads the image HEADER without decoding. Capture
        // the dimensions and enforce the approved input bounds BEFORE the
        // optimizer decodes the image into memory — GD allocates from pixel
        // count, not file size, so a small compressed file can declare
        // enormous dimensions (decompression bomb).
        $dimensions = @getimagesize($path);
        if ($dimensions === false) {
            throw ValidationException::withMessages([
                'photo' => 'The uploaded file is not a valid image.',
            ]);
        }

        [$width, $height] = $dimensions;

        $maxEdge = (int) config('jannayaks.media.optimization.max_input_edge_px', 12000);
        $maxPixels = (int) config('jannayaks.media.optimization.max_input_pixels', 14000000);

        if ($width > $maxEdge || $height > $maxEdge || ($width * $height) > $maxPixels) {
            throw ValidationException::withMessages([
                'photo' => 'This photograph is '.number_format((float) $width).' × '
                    .number_format((float) $height).' pixels — larger than the supported '
                    .'maximum of 12,000 × 12,000 pixels (14 megapixels).',
            ]);
        }
    }

    private function makeObjectKey(Profile $profile, string $extension): string
    {
        $prefix = trim((string) config('jannayaks.media.object_prefix', 'profile-media'), '/');

        return $prefix.'/profiles/'.$profile->id.'/'.Str::lower((string) Str::ulid()).'.'.$extension;
    }

    private function sanitizeAltText(?string $altText): ?string
    {
        if ($altText === null) {
            return null;
        }

        $clean = trim(strip_tags($altText));

        return $clean === '' ? null : Str::limit($clean, 255, '');
    }

    private function sanitizeNote(?string $note): ?string
    {
        if ($note === null) {
            return null;
        }

        $clean = trim(strip_tags($note));

        return $clean === '' ? null : Str::limit($clean, 2000, '');
    }

    /**
     * Wave 3 boundary: photograph mutations on PUBLISHED profiles are
     * exclusively Security Administrator operations (transitional legacy-admin
     * override applies until strict separation is enabled). Pre-publication
     * review keeps the existing editorial permissions.
     */
    private function assertPublishedPhotoAuthority(Profile $profile, User $actor, string $operation): void
    {
        if ((string) $profile->status === 'published' && $profile->published_at !== null) {
            $this->publishedProfiles->authorize($actor, $operation);
        }
    }

    private function assertMediaBelongsToProfile(Profile $profile, MediaItem $media): void
    {
        if ((string) $media->mediable_type !== $profile->getMorphClass()
            || (int) $media->mediable_id !== (int) $profile->id) {
            throw ValidationException::withMessages([
                'media' => 'This media item does not belong to the profile.',
            ]);
        }
    }

    private function assertOwnedByMemberOrStaff(Profile $profile, User $actor): void
    {
        // Wave 3: the Security Administrator is staff for published-photo
        // operations (deeper mutation authority is gated separately by the
        // published-profile boundary above).
        if ($actor->canManageEditorial() || $actor->canManagePublishedProfiles()) {
            return;
        }

        if ((int) $profile->user_id === (int) $actor->id) {
            return;
        }

        throw ValidationException::withMessages([
            'media' => 'You are not allowed to manage this profile media.',
        ]);
    }

    /**
     * After final customer approval / publication, members may not directly alter photos.
     * Editorial staff retain authorized correction paths.
     */
    private function assertMemberMayMutateProfileContent(Profile $profile, User $actor): void
    {
        if ($actor->canManageEditorial() || $actor->canManagePublishedProfiles()) {
            return;
        }

        $profile->loadMissing('application');
        $application = $profile->application;

        if ($application instanceof Application && $application->memberDirectEditsLocked()) {
            throw ValidationException::withMessages([
                'photo' => 'This profile has been approved. Photograph changes must be handled by Jannayaks editorial staff.',
            ]);
        }

        if ($profile->status === 'published' || $profile->published_at !== null) {
            throw ValidationException::withMessages([
                'photo' => 'Published profile photographs cannot be changed directly. Contact Jannayaks for an editorial correction.',
            ]);
        }
    }
}
