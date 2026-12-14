<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The shared public footer and Terms Section 12 must carry the approved
 * bilingual reader-verification and reliance warnings verbatim, and Section 12
 * must keep its existing non-excludable-liability sentence.
 */
class ReaderVerificationNoticeTest extends TestCase
{
    private const EN_VERIFY = 'JanNayaks does not independently verify the factual information, claims, qualifications, achievements or statements provided by profile owners. Readers should independently verify relevant details before relying on them for personal, matrimonial, professional or commercial purposes.';

    private const EN_RELIANCE = 'JanNayaks shall not be responsible for any loss, damage, claim or other consequences arising from any person\'s reliance on information published on this platform without independently verifying its accuracy and relevance.';

    private const ML_VERIFY = 'പ്രൊഫൈൽ ഉടമകൾ നൽകുന്ന വസ്തുതാപരമായ വിവരങ്ങൾ, അവകാശവാദങ്ങൾ, യോഗ്യതകൾ, നേട്ടങ്ങൾ അല്ലെങ്കിൽ പ്രസ്താവനകൾ JanNayaks സ്വതന്ത്രമായി സ്ഥിരീകരിക്കുന്നില്ല. വ്യക്തിപരമോ വിവാഹപരമോ തൊഴിൽപരമോ വാണിജ്യപരമോ ആയ ആവശ്യങ്ങൾക്ക് അവയെ ആശ്രയിക്കുന്നതിന് മുമ്പ് വായനക്കാർ ബന്ധപ്പെട്ട വിവരങ്ങൾ സ്വതന്ത്രമായി പരിശോധിക്കേണ്ടതാണ്.';

    private const ML_RELIANCE = 'ഈ പ്ലാറ്റ്‌ഫോമിൽ പ്രസിദ്ധീകരിച്ച വിവരങ്ങളുടെ കൃത്യതയും പ്രസക്തിയും സ്വതന്ത്രമായി പരിശോധിക്കാതെ അവയെ ആശ്രയിക്കുന്നതിലൂടെ ഏതെങ്കിലും വ്യക്തിക്കുണ്ടാകുന്ന നഷ്ടം, നാശനഷ്ടം, അവകാശവാദം അല്ലെങ്കിൽ മറ്റ് പ്രത്യാഘാതങ്ങൾക്കായി JanNayaks ഉത്തരവാദിയായിരിക്കില്ല.';

    public function test_home_footer_carries_the_complete_bilingual_warning(): void
    {
        $content = $this->get(route('home'))->assertOk()->getContent();

        foreach ([self::EN_VERIFY, self::ML_VERIFY] as $fragment) {
            $this->assertStringContainsString($fragment, $content);
        }
    }

    public function test_terms_section12_carries_both_approved_bilingual_paragraphs(): void
    {
        $content = $this->get(route('legal.terms'))->assertOk()->getContent();

        foreach ([self::EN_VERIFY, self::EN_RELIANCE, self::ML_VERIFY, self::ML_RELIANCE] as $fragment) {
            $this->assertStringContainsString($fragment, $content);
        }
    }

    public function test_terms_section12_keeps_the_non_excludable_liability_sentence(): void
    {
        $content = $this->get(route('legal.terms'))->assertOk()->getContent();

        $this->assertStringContainsString(
            'Nothing in these Terms excludes liability or obligations that cannot lawfully be excluded under applicable law.',
            $content,
        );
    }

    public function test_terms_section12_does_not_describe_editorial_review_as_verification(): void
    {
        $content = $this->get(route('legal.terms'))->assertOk()->getContent();

        // The editorial-review paragraph must keep its distinction from
        // factual verification.
        $this->assertStringContainsString(
            'Editorial review and publication do not constitute independent verification',
            $content,
        );
    }
}
