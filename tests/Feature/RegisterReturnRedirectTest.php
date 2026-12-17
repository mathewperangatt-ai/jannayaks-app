<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Security-closeout-1 (Workstream C/D): P2-03 — the register form's ?return=
 * value must never become an attacker-controlled redirect destination.
 * Only same-origin destinations survive SafeInternalUrl::intended(); every
 * hostile form is dropped so the flow uses its default.
 */
class RegisterReturnRedirectTest extends TestCase
{
    use RefreshDatabase;

    private function intendedUrl(): ?string
    {
        return session('url.intended');
    }

    public function test_valid_internal_path_is_preserved(): void
    {
        $this->get('/register?return=/apply');

        $this->assertSame('/apply', $this->intendedUrl());
    }

    public function test_same_origin_full_url_is_reduced_to_its_path(): void
    {
        // app.url in the test environment is http://localhost — same host, so
        // the destination is legitimate, stored as its path.
        $this->get('/register?return='.urlencode('http://localhost/faq-charges'));

        $this->assertSame('/faq-charges', $this->intendedUrl());
    }

    public function test_external_https_destination_is_rejected(): void
    {
        $this->get('/register?return='.urlencode('https://attacker.example/steal'));

        $this->assertNull($this->intendedUrl(), 'an external destination must not become the intended redirect');
    }

    public function test_protocol_relative_destination_is_rejected(): void
    {
        $this->get('/register?return='.urlencode('//attacker.example/steal'));

        $this->assertNull($this->intendedUrl());
    }

    public function test_unsafe_scheme_is_rejected(): void
    {
        $this->get('/register?return='.urlencode('javascript:alert(1)'));

        $this->assertNull($this->intendedUrl());
    }

    public function test_lookalike_trailing_backslash_is_rejected(): void
    {
        // '/\attacker.example' parses as a path with a backslash — the
        // safe-url validator rejects it outright.
        $this->get('/register?return='.urlencode('/\\attacker.example'));

        $this->assertNull($this->intendedUrl());
    }

    public function test_empty_and_malformed_values_are_ignored(): void
    {
        $this->get('/register');
        $this->assertNull($this->intendedUrl());

        $this->get('/register?return=');
        $this->assertNull($this->intendedUrl());

        $this->get('/register?return='.urlencode('::::not-a-url'));
        $this->assertNull($this->intendedUrl());
    }

    public function test_malformed_array_value_is_ignored_without_error(): void
    {
        // A query string like ?return[]=x yields an array — must not throw.
        $response = $this->get('/register?return[]=x');

        $response->assertOk();
        $this->assertNull($this->intendedUrl());
    }

    public function test_normal_registration_journey_still_works(): void
    {
        $response = $this->get('/register?return=/apply');

        $response->assertOk();
        $this->assertSame('/apply', $this->intendedUrl());
        $response->assertSee('Create account');
    }
}
