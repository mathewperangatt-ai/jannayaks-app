<?php

namespace Tests\Feature;

use App\Services\ProfileUrlService;
use Database\Seeders\DemoProfilesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function legalPages(): array
    {
        return [
            'privacy' => ['legal.privacy', '/privacy', 'Privacy Policy'],
            'terms' => ['legal.terms', '/terms', 'Terms and Conditions'],
            'refund' => ['legal.refund', '/refund-policy', 'Refund and Cancellation Policy'],
            'grievance' => ['legal.grievance', '/grievance', 'Grievance, Complaints and Takedown Policy'],
            'disclaimer' => ['legal.disclaimer', '/disclaimer', 'Disclaimer'],
        ];
    }

    #[DataProvider('legalPages')]
    public function test_legal_page_renders_publicly_with_operator_details(string $routeName, string $path, string $heading): void
    {
        $this->assertSame(url($path), route($routeName));

        $response = $this->get($path)
            ->assertOk()
            ->assertSee('<h1>'.$heading.'</h1>', false)
            ->assertSee('Vintara Digiventures LLP', false)
            ->assertSee('Effective date: 10 November 2026', false)
            // The compact footer contact block keeps hello@ only — the founder
            // contact line was removed from the footer (legal page content may
            // still legitimately reference founder@ where relevant).
            ->assertDontSee('Founder: <a href="mailto:founder@jannayaks.in">', false)
            ->assertSee('<link rel="canonical" href="'.route($routeName).'">', false)
            ->assertSee('jf-footer', false);

        $this->assertMatchesRegularExpression(
            '#href="'.preg_quote(route($routeName), '#').'"\s+aria-current="page"#',
            (string) $response->getContent()
        );
    }

    public function test_legal_pages_carry_no_tariff_amounts_or_draft_markers(): void
    {
        foreach (self::legalPages() as [, $path]) {
            $this->get($path)
                ->assertOk()
                ->assertDontSee('₹', false)
                ->assertDontSee('GST', false)
                ->assertDontSee('registered trademark', false)
                ->assertDontSee('legal-pending', false)
                ->assertDontSee('PENDING CONFIRMATION', false)
                ->assertDontSee('to be named before launch', false)
                ->assertDontSee('Working draft', false);
        }
    }

    public function test_terms_state_the_trademark_usage_and_eligibility(): void
    {
        $this->get('/terms')
            ->assertOk()
            ->assertSee('JanNayaks is used as a trademark of Vintara Digiventures LLP.', false)
            ->assertDontSee('Any trademark application or registration statement must accurately reflect its actual status.', false)
            ->assertSee('You must be at least 18 years old', false)
            ->assertDontSee('IconsHerald', false)
            ->assertDontSee('In Memoriam', false)
            ->assertDontSee('Voter ID', false);
    }

    public function test_terms_carry_the_addendum_policy_statements(): void
    {
        $this->get('/terms')
            ->assertOk()
            // 30-day lapse of unapproved applications (no refund wording).
            ->assertSee('If the applicant does not approve the completed profile or request corrections within 30 days from the date it is made available in the dashboard, the application will be treated as lapsed and the profile will not be published.', false)
            // Renewal lapse, restoration and non-refundability.
            ->assertSee('If the annual hosting renewal fee is not paid by its due date, the profile will be taken down seven days after the due date.', false)
            ->assertSee('Renewal fees are used to meet hosting and infrastructure costs and are not refundable.', false)
            // Seven-day refund window counted from the dashboard date.
            ->assertSee('A refund request is permitted only before publication and must reach JanNayaks within seven days from the date the completed profile is made available in the applicant\'s dashboard. A notification is also sent by email or WhatsApp, but the seven days are counted from the dashboard date.', false)
            // The seven days do not replace approval.
            ->assertSee('The seven-day period only determines when refund eligibility ends. It does not replace the applicant\'s approval. A profile is published only after the applicant has confirmed approval through the approval checkbox.', false)
            // Liability limit.
            ->assertSee('Disclaimer and limitation of liability', false)
            ->assertSee('To the extent permitted by law, the total liability of Vintara Digiventures LLP to you for any claim arising from the service is limited to the amount you have actually paid to JanNayaks.', false)
            // English version prevails.
            ->assertSee('These pages are provided in English and Malayalam. If there is any difference between the two versions, the English version prevails.', false)
            ->assertSee('ഈ പേജുകൾ ഇംഗ്ലീഷിലും മലയാളത്തിലും ലഭ്യമാണ്. രണ്ട് പതിപ്പുകൾക്കിടയിൽ എന്തെങ്കിലും വ്യത്യാസമുണ്ടെങ്കിൽ ഇംഗ്ലീഷ് പതിപ്പിനായിരിക്കും പ്രാബല്യം.', false)
            // No staged-refund or typo wording remains.
            ->assertDontSee('അംഗീകരിച്ച Refund-ുകൾ', false)
            ->assertDontSee('60%', false);
    }

    public function test_privacy_policy_names_the_fiduciary_processors_and_carries_both_languages(): void
    {
        $this->get('/privacy')
            ->assertOk()
            ->assertSee('Digital Personal Data Protection Act, 2023', false)
            ->assertSee('Data Fiduciary', false)
            ->assertSee('Vintara Digiventures LLP', false)
            ->assertSee('Railway', false)
            ->assertSee('Cloudflare', false)
            ->assertSee('Razorpay', false)
            ->assertSee('We do not sell personal data to data brokers.', false)
            ->assertSee('Telephone and WhatsApp contact details are not displayed publicly', false)
            ->assertSee('Profiles taken down for non-payment of renewal are retained for one year after takedown and may then be permanently deleted, subject to legal retention requirements.', false)
            ->assertSee('This Privacy Policy is provided in English and Malayalam. Both versions are intended to communicate the same policy. If there is any difference between the two versions, the English version prevails.', false)
            ->assertSee('മലയാളം', false)
            ->assertDontSee('IconsHerald', false)
            ->assertDontSee('LLP (Proprietor)', false)
            ->assertDontSee('kept for at least six months after publication', false)
            ->assertDontSee('Voter ID', false);
    }

    public function test_refund_page_states_the_refund_policy(): void
    {
        $this->get('/refund-policy')
            ->assertOk()
            ->assertSee('A refund request is permitted only before publication and must reach JanNayaks within seven days from the date the completed profile is made available in the applicant\'s dashboard. A notification is also sent by email or WhatsApp, but the seven days are counted from the dashboard date.', false)
            ->assertSee('The seven-day period only determines when refund eligibility ends. It does not replace the applicant\'s approval. A profile is published only after the applicant has confirmed approval through the approval checkbox.', false)
            ->assertSee('Annual hosting renewal fees are not refundable.', false)
            ->assertSee('Renewal fees', false)
            ->assertSee('within 14 days', false)
            ->assertSee('the full amount paid, including applicable taxes, will be refunded.', false)
            ->assertSee('These pages are provided in English and Malayalam. If there is any difference between the two versions, the English version prevails.', false)
            ->assertDontSee('60%', false)
            ->assertDontSee('From submission for approval until 7 days after submission', false);
    }

    public function test_grievance_page_names_the_designated_grievance_officer(): void
    {
        $this->get('/grievance')
            ->assertOk()
            ->assertSee('Designated Grievance Officer:', false)
            ->assertSee('Mathew Varghese Perangatt', false)
            ->assertSee('9495949399', false)
            ->assertSee('Grievance / Profile Complaint', false)
            ->assertSee('These pages are provided in English and Malayalam. If there is any difference between the two versions, the English version prevails.', false)
            ->assertDontSee('LLP (Proprietor)', false);
    }

    public function test_disclaimer_carries_the_bilingual_editorial_disclosure(): void
    {
        $this->get('/disclaimer')
            ->assertOk()
            ->assertSee('Information on JanNayaks', false)
            ->assertSee('It is not an official certificate, professional licence, award, recommendation or guarantee.', false)
            ->assertSee('does not independently verify every statement', false)
            ->assertSee('Grievance Redressal page', false)
            ->assertSee('JanNayaks-ലെ വിവരങ്ങളെക്കുറിച്ച്', false)
            ->assertSee('അത് ഔദ്യോഗിക സർട്ടിഫിക്കറ്റോ Professional Licence-ഓ Award-ഓ ശുപാർശയോ ഉറപ്പോ അല്ല.', false)
            ->assertSee('These pages are provided in English and Malayalam. If there is any difference between the two versions, the English version prevails.', false);
    }

    public function test_homepage_editorial_notice_is_removed_and_disclaimer_remains_linked(): void
    {
        $content = $this->get(route('home'))
            ->assertOk()
            // The homepage Editorial and Information Notice section has been
            // removed entirely (consolidated into the shared footer notice).
            ->assertDontSee('Editorial and Information Notice', false)
            ->assertDontSee('If JanNayaks declines an application before publication, the full amount paid, including applicable taxes, will be refunded.', false)
            ->assertDontSee('Editorial, വിവര അറിയിപ്പ്', false)
            // The disclaimer remains reachable from the shared footer navigation.
            ->assertSee('<a href="'.route('legal.disclaimer').'"', false);
    }

    public function test_published_profiles_disclose_supplied_information_near_contact(): void
    {
        Storage::fake('public');
        $this->seed(DemoProfilesSeeder::class);

        $this->get('/t.gopalakrishnan')
            ->assertOk()
            ->assertSee('Prepared from information supplied by the profile owner. Not independently verified.', false)
            ->assertSee('വിവരങ്ങൾ സ്വതന്ത്രമായി സ്ഥിരീകരിച്ചിട്ടില്ല', false);
    }

    public function test_footer_links_point_to_every_legal_page(): void
    {
        $response = $this->get(route('home'))->assertOk();

        foreach ([
            'legal.privacy' => 'Privacy Policy',
            'legal.terms' => 'Terms &amp; Conditions',
            'legal.grievance' => 'Grievance Redressal',
            'legal.refund' => 'Refund &amp; Cancellation',
            'legal.disclaimer' => 'Disclaimer',
        ] as $routeName => $label) {
            $response->assertSee('<a href="'.route($routeName).'">'.$label.'</a>', false);
            $response->assertDontSee('<a href="#">'.$label.'</a>', false);
        }
    }

    public function test_legal_page_paths_cannot_be_claimed_as_profile_urls(): void
    {
        $urls = app(ProfileUrlService::class);

        foreach (['privacy', 'terms', 'refund-policy', 'grievance', 'disclaimer'] as $slug) {
            $this->assertTrue($urls->isReserved($slug), "Slug [{$slug}] must be reserved.");
        }
    }
}
