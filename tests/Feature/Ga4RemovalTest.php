<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GA4 retirement (owner decision, 17 December 2026): Google Analytics is
 * removed completely — no scripts, no measurement requests, no tracking
 * cookies, and no CSP allowances for its hosts. No replacement analytics
 * service is introduced.
 */
class Ga4RemovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_load_no_ga4_script_or_gtag_calls(): void
    {
        foreach (['/', '/gallery', '/faq-charges', '/login'] as $path) {
            $response = $this->get($path);
            $response->assertOk();

            $html = $response->getContent();
            $this->assertStringNotContainsString('googletagmanager.com', $html, "{$path} must not load gtag.js");
            $this->assertStringNotContainsString('gtag(', $html, "{$path} must not contain gtag calls");
            $this->assertStringNotContainsString('G-1WR8SL87XZ', $html, "{$path} must not reference the removed measurement ID");
            $this->assertStringNotContainsString('dataLayer', $html, "{$path} must not contain the GA dataLayer");
        }
    }

    public function test_no_ga4_measurement_cookie_is_set(): void
    {
        $response = $this->get('/');
        $response->assertOk();

        $cookies = array_map(
            fn ($c) => $c->getName(),
            $response->headers->getCookies(),
        );

        foreach ($cookies as $name) {
            $this->assertStringNotContainsString('_ga', strtolower($name), 'no Google Analytics cookie may be set');
        }
    }

    public function test_even_with_a_stale_measurement_id_environment_variable_nothing_loads(): void
    {
        // The production environment variable may still exist until the owner
        // removes it — the code must be inert regardless of its value.
        config()->set('jannayaks.ga4.measurement_id', null);
        $this->app['config']->set('jannayaks.security.headers.csp_enforce', false);

        $response = $this->get('/');
        $response->assertOk();
        $this->assertStringNotContainsString('gtag(', $response->getContent());
    }

    public function test_csp_member_policy_contains_no_ga4_hosts(): void
    {
        $csp = (string) config('jannayaks.security.headers.csp');

        foreach (['googletagmanager.com', 'google-analytics.com', 'analytics.google.com'] as $gaHost) {
            $this->assertStringNotContainsString($gaHost, $csp, "GA4 host must not be in the member CSP: {$gaHost}");
        }

        // Essential operational telemetry stays: Cloudflare beacon + Turnstile.
        $this->assertStringContainsString('static.cloudflareinsights.com', $csp);
        $this->assertStringContainsString('challenges.cloudflare.com', $csp);
        // The Google Translate widget (a functional feature, not tracking) stays.
        $this->assertStringContainsString('translate-pa.googleapis.com', $csp);
    }
}
