<?php

namespace Tests\Feature;

use App\Filament\Resources\IntegrityIncidents\Pages\ManageIntegrityIncidents;
use App\Filament\Resources\IntegrityIncidents\Pages\ViewIntegrityIncident;
use App\Models\IntegrityIncident;
use App\Models\Profile;
use App\Models\StaffActionLog;
use App\Models\User;
use App\Services\IntegrityIncidentResolutionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Wave 3 administration layer: the Filament integrity-incident review
 * facility and the authorised resolution workflow.
 *
 * Access is EXCLUSIVELY the Jannayaks Security Administrator (strict — the
 * transitional legacy-admin override does not apply to incident management).
 * Resolution is a review decision: evidence preserved, visibility untouched.
 */
class IntegrityIncidentAdministrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['jannayaks.security.integrity.mode' => 'report']);
    }

    private function makeSecurityAdmin(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_SECURITY_ADMIN,
            'totp_secret' => 'TESTSECRET'.str_repeat('S', 21),
            'totp_enabled_at' => now(),
            'totp_recovery_codes' => [],
        ]);
    }

    /** Act as a security admin whose TOTP challenge is already satisfied. */
    private function actingSecurityAdmin(): self
    {
        $admin = $this->makeSecurityAdmin();

        return $this->actingAs($admin)->withSession([
            'security.totp_verified_at' => now()->timestamp,
        ]);
    }

    private function makeIncident(int $profileId, string $type = IntegrityIncident::TYPE_IDENTITY): IntegrityIncident
    {
        // Re-read after create: the DB session timezone represents timestamptz
        // in IST, so the DB-stored instant differs from the in-memory one.
        return IntegrityIncident::query()->create([
            'profile_id' => $profileId,
            'run_id' => 'admin-test-'.strtolower(\Illuminate\Support\Str::random(8)),
            'type' => $type,
            'mode' => 'report',
            'detection_reason' => 'Test detection reason for the administration facility.',
            'expected_state' => ['identity' => ['display_name' => 'Known Good']],
            'observed_state' => ['identity' => ['display_name' => 'Drifted']],
            'detection_fingerprint' => hash('sha256', $profileId.'|'.$type.'|'.\Illuminate\Support\Str::random(8)),
            'detected_at' => now(),
            'status' => IntegrityIncident::STATUS_OPEN,
        ])->refresh();
    }

    private function seedPublishedProfile(): array
    {
        $member = User::factory()->create(['role' => User::ROLE_MEMBER]);
        $admin = User::factory()->admin()->create();

        $application = \App\Models\Application::factory()->historical('accomplished')->paid()->create([
            'user_id' => $member->id,
            'source_method' => 'admin_test_demo',
            'full_name' => 'Incident Admin Fixture',
            'preferred_display_name' => 'Incident Admin Fixture',
        ]);

        $profile = Profile::query()->create([
            'user_id' => $member->id,
            'status' => 'member_approved',
            'full_name' => 'Incident Admin Fixture',
            'display_name' => 'Incident Admin Fixture',
            'slug' => 'inc-admin-'.strtolower(\Illuminate\Support\Str::random(8)),
        ]);
        $application->forceFill(['profile_id' => $profile->id])->save();

        $english = \App\Models\EditorialContent::query()->create([
            'profile_id' => $profile->id,
            'language' => \App\Models\EditorialContent::LANGUAGE_EN,
            'status' => \App\Models\EditorialContent::STATUS_APPROVED,
            'version_number' => 1,
            'title' => 'Incident Admin Fixture',
            'body' => 'Body.',
            'summary' => 'Summary.',
            'source_material' => '',
            'ai_generated' => false,
        ]);

        $application->fresh()->forceFill([
            'customer_approved_at' => now(),
            'customer_approved_english_editorial_content_id' => $english->id,
            'customer_approved_by_user_id' => $member->id,
            'status' => \App\Models\Application::STATUS_AWAITING_PUBLICATION,
        ])->save();

        app(\App\Services\ApplicationWorkflowService::class)->publish($application->fresh(), $admin, true);

        return ['member' => $member, 'admin' => $admin, 'application' => $application->fresh(), 'profile' => $profile->fresh()];
    }

    /* ---- Access control (Filament pages) ---- */

    public function test_security_admin_can_access_the_incident_index_and_view(): void
    {
        $securityAdmin = $this->makeSecurityAdmin();
        ['profile' => $profile] = $this->seedPublishedProfile();
        $incident = $this->makeIncident($profile->id);

        $this->actingSecurityAdmin()->get('/admin/integrity-incidents')
            ->assertOk()
            ->assertSee((string) $incident->id, false);

        $this->actingSecurityAdmin()->get('/admin/integrity-incidents/'.$incident->id)
            ->assertOk()
            ->assertSee('Drifted', false); // observed evidence rendered
    }

    public function test_ordinary_member_cannot_access_the_incident_interface(): void
    {
        $member = User::factory()->create(['role' => User::ROLE_MEMBER]);
        ['profile' => $profile] = $this->seedPublishedProfile();
        $incident = $this->makeIncident($profile->id);

        $this->actingAs($member)->get('/admin/integrity-incidents')->assertForbidden();
        $this->actingAs($member)->get('/admin/integrity-incidents/'.$incident->id)->assertForbidden();
    }

    public function test_editorial_staff_cannot_access_the_incident_interface(): void
    {
        $editor = User::factory()->editor()->create();
        ['profile' => $profile] = $this->seedPublishedProfile();
        $this->makeIncident($profile->id);

        $this->actingAs($editor)->get('/admin/integrity-incidents')->assertForbidden();
    }

    /**
     * The DETAIL page denial is also audit-recorded, with the operation
     * identifying the incident-view path (integrity.incident_view).
     */
    public function test_detail_page_denial_is_recorded_in_audit_log(): void
    {
        $editor = User::factory()->editor()->create();
        ['profile' => $profile] = $this->seedPublishedProfile();
        $incident = $this->makeIncident($profile->id);

        $this->actingAs($editor)
            ->get('/admin/integrity-incidents/'.$incident->id)
            ->assertForbidden();

        $log = StaffActionLog::query()
            ->where('actor_user_id', $editor->id)
            ->where('action', 'security.incident_access_denied')
            ->orderByDesc('id')
            ->firstOrFail();

        $this->assertSame('integrity.incident_view', $log->after['operation']);
    }

    /** The LIST page denial records the list operation specifically. */
    public function test_list_page_denial_is_recorded_in_audit_log(): void
    {
        $editor = User::factory()->editor()->create();
        ['profile' => $profile] = $this->seedPublishedProfile();
        $this->makeIncident($profile->id);

        $this->actingAs($editor)
            ->get('/admin/integrity-incidents')
            ->assertForbidden();

        $log = StaffActionLog::query()
            ->where('actor_user_id', $editor->id)
            ->where('action', 'security.incident_access_denied')
            ->orderByDesc('id')
            ->firstOrFail();

        $this->assertSame('integrity.incident_list', $log->after['operation']);
    }

    public function test_finance_admin_does_not_receive_incident_management_access(): void
    {
        // The legacy admin retains finance/operations rights, but incident
        // management is security authority — never conferred by admin alone.
        $financeAdmin = User::factory()->admin()->create();

        $this->assertFalse($financeAdmin->isSecurityAdmin());
        $this->actingAs($financeAdmin)->get('/admin/integrity-incidents')->assertForbidden();
    }

    /* ---- Resolution workflow (service — the action delegates to it) ---- */

    public function test_unauthorised_resolution_attempts_are_rejected_and_recorded(): void
    {
        ['profile' => $profile] = $this->seedPublishedProfile();
        $incident = $this->makeIncident($profile->id);
        $editor = User::factory()->editor()->create();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('recorded');

        try {
            app(IntegrityIncidentResolutionService::class)->resolve($incident, $editor, 'Editor attempting to resolve.', true);
        } finally {
            $this->assertTrue(StaffActionLog::query()
                ->where('actor_user_id', $editor->id)
                ->where('action', 'security.incident_access_denied')->exists());
            $this->assertSame(IntegrityIncident::STATUS_OPEN, $incident->fresh()->status);
        }
    }

    public function test_resolution_requires_a_meaningful_note_and_confirmation(): void
    {
        ['profile' => $profile] = $this->seedPublishedProfile();
        $incident = $this->makeIncident($profile->id);
        $securityAdmin = $this->makeSecurityAdmin();
        $service = app(IntegrityIncidentResolutionService::class);

        // Missing confirmation.
        $this->expectException(\InvalidArgumentException::class);
        try {
            $service->resolve($incident, $securityAdmin, 'Reviewed the evidence thoroughly and confirmed.', false);
        } catch (\InvalidArgumentException $e) {
            // Short note.
            try {
                $service->resolve($incident, $securityAdmin, 'ok', true);
            } catch (\InvalidArgumentException $e2) {
                $this->assertStringContainsString('meaningful', $e2->getMessage());
                $this->assertSame(IntegrityIncident::STATUS_OPEN, $incident->fresh()->status);

                throw $e;
            }
        }
    }

    public function test_resolution_records_reviewer_timestamp_and_audit(): void
    {
        ['profile' => $profile] = $this->seedPublishedProfile();
        $incident = $this->makeIncident($profile->id);
        $securityAdmin = $this->makeSecurityAdmin();

        $expectedFingerprint = $incident->detection_fingerprint;
        $expectedEvidence = $incident->observed_state;
        $expectedDetectedTs = $incident->detected_at?->getTimestamp();

        $resolved = app(IntegrityIncidentResolutionService::class)->resolve(
            $incident,
            $securityAdmin,
            'Reviewed before/after evidence; the drift was authorised by the owner and the profile content is verified correct.',
            true,
        );

        $resolved->refresh();
        $this->assertSame(IntegrityIncident::STATUS_RESOLVED, $resolved->status);
        $this->assertSame($securityAdmin->id, (int) $resolved->resolved_by_user_id);
        $this->assertNotNull($resolved->resolved_at);
        $this->assertSame($expectedFingerprint, $resolved->detection_fingerprint, 'Evidence fingerprint unchanged.');
        $this->assertSame($expectedEvidence, $resolved->observed_state, 'Observed-state evidence unchanged.');
        $this->assertSame($expectedDetectedTs, $resolved->detected_at?->getTimestamp(), 'Detection time unchanged.');
        $this->assertTrue(StaffActionLog::query()
            ->where('action', 'integrity.incident_resolved')
            ->where('actor_user_id', $securityAdmin->id)->exists());
    }

    public function test_duplicate_resolution_attempts_are_handled_safely(): void
    {
        ['profile' => $profile] = $this->seedPublishedProfile();
        $incident = $this->makeIncident($profile->id);
        $securityAdmin = $this->makeSecurityAdmin();
        $service = app(IntegrityIncidentResolutionService::class);

        $service->resolve($incident, $securityAdmin, 'First deliberate resolution.', true);
        $resolvedAt = $incident->fresh()->resolved_at;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('refusing the duplicate resolution');

        try {
            $service->resolve($incident->fresh(), $securityAdmin, 'Second attempt.', true);
        } finally {
            $this->assertSame(
                $resolvedAt?->toIso8601String(),
                $incident->fresh()->resolved_at?->toIso8601String(),
                'The original review record is never mutated.',
            );
        }
    }

    public function test_resolution_does_not_restore_profile_visibility(): void
    {
        // Enforce mode: a confirmed mismatch suspends the profile; resolving
        // the incident afterwards must NOT lift the suspension.
        config(['jannayaks.security.integrity.mode' => 'enforce']);
        ['profile' => $profile] = $this->seedPublishedProfile();
        $securityAdmin = $this->makeSecurityAdmin();

        DB::table('profiles')->where('id', $profile->id)->update(['display_name' => 'Tampered While Enforcing']);
        $this->artisan('jannayaks:integrity-cycle', ['--scope' => 'content'])->assertSuccessful();
        $this->assertNotNull($profile->refresh()->suspended_at, 'Precondition: enforcement suspended the profile.');

        $incident = IntegrityIncident::query()
            ->where('profile_id', $profile->id)->where('status', 'open')->first();
        $this->assertNotNull($incident);

        app(IntegrityIncidentResolutionService::class)->resolve($incident, $this->makeSecurityAdmin(), 'Reviewed; confirmed tampering — profile stays suspended.', true);

        $this->assertNotNull($profile->refresh()->suspended_at, 'Resolution must not restore visibility.');
        $this->assertFalse(app(\App\Services\ProfileUrlService::class)->isPubliclyVisible($profile->fresh()));
    }

    public function test_restoration_safeguards_continue_to_require_waiver_for_open_incidents(): void
    {
        ['profile' => $profile, 'application' => $application, 'admin' => $admin] = $this->seedPublishedProfile();
        $this->makeIncident($profile->id, IntegrityIncident::TYPE_EDITORIAL);

        // Take the profile out of public view first so restoration is actually
        // exercised (an already-visible profile short-circuits the flow).
        $admin2 = User::factory()->admin()->create();
        app(\App\Services\ProfileAdministrationService::class)->temporarilyHideLivingProfile(
            $application->fresh(),
            $admin2,
            'hiding for the safeguard test',
        );
        $this->assertFalse(app(\App\Services\ProfileUrlService::class)->isPubliclyVisible($profile->fresh()));

        // Open content-mismatch incident: restoration still requires the waiver.
        $this->expectException(\InvalidArgumentException::class);
        app(\App\Services\ProfileAdministrationService::class)->restoreLivingProfileVisibility(
            $application->fresh(),
            $admin,
            'attempting restore',
            integrityWaiverReason: '',
        );
    }

    public function test_historical_incidents_remain_unmodified_without_explicit_review(): void
    {
        // Mirror the five historical production incidents; only an explicit
        // resolve on ONE may change it — the others must be untouched.
        ['profile' => $profileA] = $this->seedPublishedProfile();
        ['profile' => $profileB] = $this->seedPublishedProfile();
        $incA = $this->makeIncident($profileA->id, IntegrityIncident::TYPE_IDENTITY);
        $incB = $this->makeIncident($profileB->id, IntegrityIncident::TYPE_EDITORIAL);
        $incBBefore = [
            'status' => $incB->status,
            'detection_fingerprint' => $incB->detection_fingerprint,
            'expected_state' => $incB->expected_state,
            'observed_state' => $incB->observed_state,
            'detected_at' => $incB->detected_at?->getTimestamp(),
        ];

        $securityAdmin = $this->makeSecurityAdmin();
        app(IntegrityIncidentResolutionService::class)->resolve($incA, $securityAdmin, 'Deliberately resolved after review.', true);

        $incB->refresh();
        foreach ($incBBefore as $field => $value) {
            if ($field === 'detected_at') {
                $this->assertSame($value, $incB->detected_at?->getTimestamp(), "Unreviewed incident $field must remain untouched.");
            } else {
                $this->assertSame($value, $incB->{$field}, "Unreviewed incident $field must remain untouched.");
            }
        }
        $this->assertSame(IntegrityIncident::STATUS_OPEN, $incB->status);
    }

    /* ---- Filament action-level test: the resolve action itself ---- */

    public function test_filament_view_page_exposes_resolve_action_for_security_admin(): void
    {
        ['profile' => $profile] = $this->seedPublishedProfile();
        $incident = $this->makeIncident($profile->id);
        $securityAdmin = $this->makeSecurityAdmin();

        $this->actingSecurityAdmin()
            ->get('/admin/integrity-incidents/'.$incident->id)
            ->assertOk()
            ->assertSee('Resolve incident', false);
    }

    /* ---- Filament resolve action (actually invoked and submitted) ---- */

    public function test_filament_resolve_action_submits_and_resolves(): void
    {
        ['profile' => $profile] = $this->seedPublishedProfile();
        $incident = $this->makeIncident($profile->id);
        $securityAdmin = $this->makeSecurityAdmin();

        $this->actingAs($securityAdmin);

        \Livewire\Livewire::test(ViewIntegrityIncident::class, ['record' => $incident->id])
            ->callAction('resolveIncident', [
                'resolution_note' => 'Examined the before/after evidence; drift was authorised and reviewed.',
                'confirm_reviewed' => true,
            ])
            ->assertHasNoActionErrors();

        $incident->refresh();
        $this->assertSame(IntegrityIncident::STATUS_RESOLVED, $incident->status);
        $this->assertSame($securityAdmin->id, (int) $incident->resolved_by_user_id);
        $this->assertNotNull($incident->resolved_at);
        $this->assertTrue(StaffActionLog::query()
            ->where('action', 'integrity.incident_resolved')
            ->where('actor_user_id', $securityAdmin->id)->exists());
    }

    public function test_filament_resolve_action_requires_confirmation_and_note(): void
    {
        ['profile' => $profile] = $this->seedPublishedProfile();
        $incident = $this->makeIncident($profile->id);
        $securityAdmin = $this->makeSecurityAdmin();

        $this->actingAs($securityAdmin);

        \Livewire\Livewire::test(ViewIntegrityIncident::class, ['record' => $incident->id])
            ->callAction('resolveIncident', [
                'resolution_note' => 'short',
                'confirm_reviewed' => true,
            ])
            ->assertHasActionErrors(['resolution_note']);

        $this->assertSame(IntegrityIncident::STATUS_OPEN, $incident->fresh()->status);
    }

    /* ---- Enforcement filter (PostgreSQL whereNotNull / whereNull) ---- */

    public function test_enforcement_filter_separates_enforced_and_not_enforced(): void
    {
        ['profile' => $profile] = $this->seedPublishedProfile();
        ['profile' => $otherProfile] = $this->seedPublishedProfile();

        $enforced = $this->makeIncident($profile->id);
        $enforced->forceFill(['enforced_at' => now()])->save();
        $notEnforced = $this->makeIncident($otherProfile->id);

        $this->actingSecurityAdmin();

        // Explicit whereNotNull / whereNull against PostgreSQL, exercised
        // through the Filament table's URL-synced filter state.
        Livewire::withQueryParams(['filters' => ['enforcement' => ['value' => 'enforced']]])
            ->test(ManageIntegrityIncidents::class)
            ->assertCanSeeTableRecords([$enforced])
            ->assertCanNotSeeTableRecords([$notEnforced]);

        Livewire::withQueryParams(['filters' => ['enforcement' => ['value' => 'not_enforced']]])
            ->test(ManageIntegrityIncidents::class)
            ->assertCanSeeTableRecords([$notEnforced])
            ->assertCanNotSeeTableRecords([$enforced]);
    }

    /* ---- Inactive Security Administrator ---- */

    public function test_inactive_security_admin_cannot_access_or_resolve(): void
    {
        ['profile' => $profile] = $this->seedPublishedProfile();
        $incident = $this->makeIncident($profile->id);
        $inactive = User::factory()->create([
            'role' => User::ROLE_SECURITY_ADMIN,
            'account_status' => 'suspended',
        ]);

        // Panel access: inactive accounts fail canAccessPanel -> 403 on the pages.
        $this->actingAs($inactive)->get('/admin/integrity-incidents')->assertForbidden();

        // Service-level resolution also refused and recorded.
        $this->expectException(\InvalidArgumentException::class);
        try {
            app(IntegrityIncidentResolutionService::class)->resolve($incident, $inactive, 'Reviewed while suspended.', true);
        } finally {
            $this->assertSame(IntegrityIncident::STATUS_OPEN, $incident->fresh()->status);
            $this->assertTrue(StaffActionLog::query()
                ->where('actor_user_id', $inactive->id)
                ->where('action', 'security.incident_access_denied')->exists());
        }
    }
}
