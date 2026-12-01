<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 1 QA corrections (independent public website audit, 30 Nov 2026):
 *
 * - B03/B08: the approved logo is served once as a compact WebP with a
 *   unified URL, and every public page shares the single navigation
 *   partial (no per-page nav drift).
 * - B02: the homepage mobile menu carries Sign In (/login).
 * - B04: authentication pages carry the approved branding and a route back
 *   to the public website.
 * - B01: district/state filters appear only when geography reference data
 *   exists, and hide cleanly (never as empty "All" dropdowns) otherwise.
 *   Filtering behaviour itself is covered by Phase13PublicProfilesGallerySearchTest.
 * - B05/B06: /apply loads no stray Tailwind directives and shares the
 *   public navigation.
 * - B15: the shared nav keeps the header on one line without overflow.
 */
class PublicSiteQaCorrectionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_logo_is_served_as_a_single_optimised_webp_on_public_pages(): void
    {
        foreach (['/', '/faq-charges', '/gallery', '/search'] as $url) {
            $content = $this->get($url)->getContent();

            $this->assertStringContainsString(
                'branding/jannayaks-logo-lives-that-inspire.webp?v=5',
                $content,
                $url.' must load the optimised WebP logo.'
            );
            $this->assertStringNotContainsString(
                'lives-that-inspire.png?v=',
                $content,
                $url.' must not load a legacy versioned logo URL.'
            );
        }
    }

    public function test_logo_webp_preserves_the_approved_artwork_dimensions(): void
    {
        $png = getimagesize(public_path('branding/jannayaks-logo-lives-that-inspire.png'));
        $webpPath = public_path('branding/jannayaks-logo-lives-that-inspire.webp');
        $webp = getimagesize($webpPath);

        $this->assertSame($png[0], $webp[0], 'Same width as the approved artwork.');
        $this->assertSame($png[1], $webp[1], 'Same height as the approved artwork.');
        $this->assertSame('image/webp', $webp['mime']);
        $this->assertLessThan(150 * 1024, filesize($webpPath), 'The optimised logo must be compact.');
    }

    public function test_homepage_mobile_menu_carries_sign_in(): void
    {
        $content = $this->get('/')->getContent();

        // Shared nav: Sign In is present in the mobile dropdown and links to /login.
        $this->assertStringContainsString('nav-signin-mobile', $content);
        $this->assertStringContainsString('href="'.route('login').'"', $content);
    }

    public function test_public_pages_share_the_single_navigation_partial(): void
    {
        foreach (['/', '/faq-charges', '/gallery', '/search'] as $url) {
            $content = $this->get($url)->getContent();

            $this->assertStringContainsString('id="publicNavBtn"', $content, $url);
            $this->assertStringContainsString('id="publicNavLinks"', $content, $url);
            $this->assertStringContainsString('flex-wrap:nowrap;min-width:0', $content, $url.' header must not wrap/overflow.');
        }
    }

    public function test_district_and_state_filters_hide_when_reference_data_is_absent(): void
    {
        // The base TestCase auto-seeds geography whenever geo_states is
        // empty; clear the tables (children first, respecting the foreign
        // keys) to exercise the unseeded branch.
        DB::table('geo_wards')->delete();
        DB::table('geo_local_bodies')->delete();
        DB::table('geo_districts')->delete();
        DB::table('geo_states')->delete();

        foreach (['/gallery', '/search'] as $url) {
            $content = $this->get($url)->getContent();

            $this->assertStringNotContainsString('All districts', $content, $url);
            $this->assertStringNotContainsString('All states', $content, $url);
            $this->assertStringNotContainsString('id="district_id"', $content, $url);
            $this->assertStringNotContainsString('id="state"', $content, $url);
            $this->assertStringContainsString('Country (optional)', $content, $url.' keyword search and the country field stay available.');
        }
    }

    public function test_district_and_state_filters_appear_once_reference_data_exists(): void
    {
        // Geography is auto-seeded by the base TestCase (Keralam + 14
        // districts). Filter behaviour itself is covered by
        // Phase13PublicProfilesGallerySearchTest.
        $this->assertGreaterThan(0, DB::table('geo_states')->count());
        $this->assertGreaterThan(0, DB::table('geo_districts')->count());

        foreach (['/gallery', '/search'] as $url) {
            $content = $this->get($url)->getContent();

            $this->assertStringContainsString('All districts', $content, $url);
            $this->assertStringContainsString('Ernakulam', $content, $url);
            $this->assertStringContainsString('All states', $content, $url);
            $this->assertStringContainsString('Keralam', $content, $url);
        }
    }

    public function test_auth_pages_carry_the_approved_branding_and_route_back(): void
    {
        foreach (['/login', '/register', '/forgot-password', '/reset-password/sample-token'] as $url) {
            $content = $this->get($url)->getContent();

            $this->assertStringContainsString('lives-that-inspire.webp?v=5', $content, $url.' must display the approved logo.');
            $this->assertStringContainsString('href="'.route('home').'"', $content, $url.' logo must link to the homepage.');
            $this->assertStringContainsString('Back to jannayaks.in', $content, $url.' must offer a route back.');
        }
    }

    public function test_apply_shares_the_public_navigation_and_loads_no_stray_tailwind(): void
    {
        $content = $this->get('/apply')->getContent();

        $this->assertStringNotContainsString('@import', $content, 'No source-only Tailwind directives may reach the page.');
        $this->assertStringNotContainsString('tailwindcss', $content, 'No Tailwind build directives may reach the page.');
        $this->assertStringContainsString('Charges &amp; FAQs', $content, 'Shared public navigation on /apply.');
        $this->assertStringContainsString('Online Interview', $content, 'The Online Interview content is preserved.');
    }
}
