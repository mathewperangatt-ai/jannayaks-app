<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 1 close-out corrections (Grok public-site audit, remaining findings):
 *
 * - B07: the CSP allows the Cloudflare Web Insights beacon that the Cloudflare
 *   edge injects into every proxied HTML page (public and admin policies).
 * - B10: a wrong-method request to a POST-only public route (e.g. GET
 *   /profiles/{slug}/contact) renders the branded error page with the real
 *   405 status; JSON clients keep a JSON response.
 * - B11: an out-of-range ?page= on /gallery and /search clamps to the last
 *   valid page instead of rendering a blank list, preserving query/filters.
 * - B12: the register form enforces and shows the username/password rules in
 *   the browser, mirroring the server-side validation.
 * - B13: the recommend email draft addresses the recipient by the collected
 *   name instead of ignoring it.
 * - B14: footer links and pagination controls carry 44px-class tap targets.
 */
class Phase1CloseoutCorrectionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_csp_allows_the_cloudflare_web_insights_beacon(): void
    {
        config(['jannayaks.security.headers.csp_enforce' => true]);

        $csp = (string) $this->get(route('home'))->assertOk()->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('https://static.cloudflareinsights.com', $csp);
        $this->assertStringContainsString('https://cloudflareinsights.com', $csp);

        $admin = (string) $this->get('/admin/login')->assertOk()->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('static.cloudflareinsights.com', $admin);
    }

    public function test_get_on_the_post_only_contact_route_renders_the_branded_405(): void
    {
        $this->get('/profiles/some-slug/contact')
            ->assertStatus(405)
            ->assertSee('Error 405', false)
            ->assertSee('id="publicNavBtn"', false);

        $response = $this->getJson('/profiles/some-slug/contact');
        $response->assertStatus(405);
        $this->assertStringContainsString('json', (string) $response->headers->get('Content-Type'));
    }

    public function test_gallery_page_beyond_range_redirects_to_the_last_page(): void
    {
        $this->createPublishedProfiles(13); // PER_PAGE is 12 -> two pages.

        $this->get('/gallery?page=999')
            ->assertRedirect(route('gallery.index', ['page' => 2]));

        // Non-numeric and negative pages keep falling back to page 1 (200).
        $this->get('/gallery?page=abc')->assertOk();
        $this->get('/gallery?page=-1')->assertOk();
    }

    public function test_gallery_page_beyond_range_stays_200_when_there_is_a_single_page(): void
    {
        $this->createPublishedProfiles(3); // one page -> nothing to clamp

        $this->get('/gallery?page=999')->assertOk();
    }

    public function test_search_page_beyond_range_redirects_and_keeps_the_query(): void
    {
        $this->createPublishedProfiles(13);

        $location = (string) $this->get('/search?q=Leader&page=999')->headers->get('Location');

        $this->assertStringContainsString('q=Leader', $location);
        $this->assertStringContainsString('page=2', $location);
    }

    public function test_register_form_shows_and_enforces_the_account_rules_in_the_browser(): void
    {
        $content = $this->get(route('register'))->assertOk()->getContent();

        $this->assertStringContainsString('minlength="10"', $content);
        $this->assertStringContainsString('At least 10 characters, including letters and numbers.', $content);
        // Applicant-UX fix: the browser-rejected non-capturing-group pattern
        // was replaced with a compilable equivalent (B12 follow-up).
        $this->assertStringContainsString('pattern="[A-Za-z0-9][A-Za-z0-9._\-]*[A-Za-z0-9]|[A-Za-z0-9]"', $content);
        $this->assertStringContainsString('minlength="3"', $content);
        $this->assertStringContainsString('maxlength="32"', $content);
    }

    public function test_recommend_email_draft_addresses_the_recipient_by_name(): void
    {
        $this->get(route('recommend.show'))
            ->assertOk()
            ->assertSee("'Hi ' + recommended", false);
    }

    public function test_pagination_and_footer_links_carry_touch_sized_tap_targets(): void
    {
        $gallery = $this->get(route('gallery.index'))->assertOk()->getContent();
        $this->assertStringContainsString('.pager a,.pager span{min-width:44px;min-height:44px', $gallery);

        // Compact footer: one-line visual spacing, with the clickable area
        // extended invisibly to a comfortable tap target.
        $home = $this->get(route('home'))->assertOk()->getContent();
        $this->assertStringContainsString('.jf-links a{color:rgba(255,255,255,.82);text-decoration:none;font-size:13.5px;display:inline-flex;align-items:center;min-height:26px;padding:0 2px;position:relative}', $home);
        $this->assertStringContainsString(".jf-links a::before{content:'';position:absolute;left:-10px;right:-10px;top:-9px;bottom:-9px}", $home);
    }

    /**
     * @return list<Profile>
     */
    private function createPublishedProfiles(int $count, string $suffix = ''): array
    {
        $profiles = [];
        for ($i = 1; $i <= $count; $i++) {
            $member = User::factory()->create();
            $profiles[] = Profile::query()->create([
                'user_id' => $member->id,
                'status' => 'published',
                'full_name' => 'Leader '.$suffix.$i.' of Keralam',
                'display_name' => 'Leader '.$suffix.$i,
                'slug' => 'leader-'.$suffix.$i,
                'profession' => 'Artist',
                'published_at' => now()->subMinutes($i),
            ]);
        }

        return $profiles;
    }
}
