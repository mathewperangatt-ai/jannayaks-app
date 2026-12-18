<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('branding/favicon-32.png') }}">
<link rel="icon" type="image/png" sizes="16x16" href="{{ asset('branding/favicon-16.png') }}">
<link rel="apple-touch-icon" sizes="180x180" href="{{ asset('branding/favicon-180.png') }}">
<link rel="icon" href="{{ asset('branding/favicon.ico') }}">
<title>FAQ &amp; Charges — JanNayaks™</title>
@php($schemaJson = app(\App\Services\StructuredDataService::class)->encode(app(\App\Services\StructuredDataService::class)->webPageGraph(route('faq-charges'), 'FAQ & Charges — JanNayaks')))
@include('partials.schema-ld', ['json' => $schemaJson])
@include('partials.seo-meta', [
    'title' => 'FAQ &amp; Charges — JanNayaks™',
    'description' => 'JanNayaks Profile charges, renewal, and answers to common questions.',
    'canonical' => route('faq-charges'),
])
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;0,700;1,500&family=DM+Sans:wght@300;400;500;600&family=Noto+Serif+Malayalam:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
:root{
  --navy:#0F1F3D;--saffron:#C65102;--white:#FFFFFF;--off:#FAF6EE;
  --gray:#6A717F;--light:#F3F4F6;--charcoal:#1F2937;--border:#E5E7EB;
  --gold:#B8860B;--goldbg:#FFFBEB;--greenbg:#F0FDF4;--green:#1A6B3C;
  --fd:'Cormorant Garamond',Georgia,serif;--fb:'DM Sans',sans-serif;--fm:'Noto Serif Malayalam',serif;
}
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box;}
body{background:var(--off);color:var(--charcoal);font-family:var(--fb);-webkit-font-smoothing:antialiased;}
.wrap{max-width:900px;margin:0 auto;padding:48px 22px 72px;}
/* Eyebrow text: darkened for 4.5:1 on --off; --saffron itself is unchanged. */
.eyebrow{font-size:10px;letter-spacing:3px;text-transform:uppercase;color:#BF4E02;font-weight:600;margin-bottom:10px;display:block;}
h1{font-family:var(--fd);font-size:clamp(28px,5vw,44px);color:var(--navy);line-height:1.2;margin-bottom:10px;}
.lede{font-size:15px;color:var(--gray);line-height:1.7;margin-bottom:36px;max-width:40rem;}
.card{background:#fff;border:1.5px solid var(--border);border-radius:10px;padding:24px;margin-bottom:16px;}
.card.gold{border-color:var(--gold);background:linear-gradient(135deg,var(--goldbg) 0%,white 55%);}
.card.navy{border-color:var(--navy);background:linear-gradient(135deg,#F0F2FF 0%,white 55%);}
.tier-name{font-family:var(--fd);font-size:24px;font-weight:700;color:var(--navy);margin-bottom:2px;}
.tier-name-ml{font-family:var(--fm);font-size:15px;color:var(--gray);display:block;margin-bottom:10px;}
.price{font-family:var(--fd);font-size:30px;font-weight:700;color:var(--saffron);line-height:1;}
.price-sub{font-size:12px;color:var(--gray);margin:4px 0 12px;}
.price-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin:10px 0 4px;}
.price-cell{border:1px solid var(--border);border-radius:8px;background:#fff;padding:14px 16px;}
.price-region{font-size:10px;font-weight:600;letter-spacing:.18em;text-transform:uppercase;color:var(--gray);margin:0 0 6px;}
.price-cell .price{font-size:30px;}
.price-note{font-size:12px;color:var(--gray);margin:6px 0 0;}
.price-breakup{list-style:none;margin:10px 0 0;padding:9px 2px 0;border-top:1px dashed var(--border);text-align:left;}
.price-breakup li{display:flex;justify-content:space-between;gap:10px;font-size:12px;color:var(--gray);padding:3px 0;font-variant-numeric:tabular-nums;}
.price-breakup li.breakup-total{border-top:1px solid var(--border);margin-top:4px;padding-top:6px;color:var(--navy);font-weight:600;}
.price-breakup-note{font-size:11.5px;color:var(--gray);margin:6px 0 0;text-align:left;}
.renewal-hd{font-size:11px;font-weight:600;letter-spacing:.14em;text-transform:uppercase;color:var(--navy);margin:16px 0 8px;}
@media(max-width:640px){.price-grid{grid-template-columns:1fr;}}
.who{font-size:13px;color:var(--gray);line-height:1.65;margin-bottom:14px;}
.who-ml{font-family:var(--fm);font-size:12px;color:var(--gray);display:block;margin-top:4px;line-height:1.65;}
.features{display:flex;flex-direction:column;gap:7px;margin:0;padding:0;list-style:none;}
.features li{font-size:12px;color:var(--gray);line-height:1.5;padding-left:1.1rem;position:relative;}
.features li::before{content:'✓';position:absolute;left:0;color:var(--green);}
h2{font-family:var(--fd);font-size:22px;color:var(--navy);margin:36px 0 14px;}
.faq{border-top:1px solid var(--border);padding:16px 0;}
.faq strong{display:block;font-size:14px;color:var(--navy);margin-bottom:6px;}
.faq p{font-size:13px;color:var(--gray);line-height:1.7;}
.back{margin-top:28px;font-size:13px;}
.back a{color:var(--navy);font-weight:600;}
</style>
</head>
<body>
<style>
/* The shared nav (partials.public-nav) uses the site header tokens. */
.site-nav{--navy:#214d68;--saffron:#C0762E;--gray:#617066;--light:#eaf2e7;--charcoal:#1f2924;--border:#d3ddd1;--sans:'DM Sans',sans-serif;}
</style>
@include('partials.public-nav', ['nav' => 'faq', 'withTranslate' => true])

<main class="wrap">
  <span class="eyebrow">FAQ &amp; Charges / ചോദ്യങ്ങളും നിരക്കുകളും</span>
  <h1>Charges and common questions</h1>
  <p class="lede">
    One Profile. The Indian prices below are GST-inclusive — the amount shown is the amount payable at checkout.
    International prices are shown in US dollars for reference; online payment remains in Indian rupees.
    There is no discounted comparison price.
  </p>

  <div class="card">
    <div class="tier-name">JanNayaks Profile</div>
    <div class="price-grid">
        <div class="price-cell">
            <div class="price-region">India</div>
            <div class="price">{{ $profile['amount_incl_formatted'] }}</div>
            <div class="price-note">GST-inclusive</div>
            <ul class="price-breakup">
                <li><span>One-time profile creation &amp; setup (before GST)</span><span>₹3,000.00</span></li>
                <li><span>GST @ 18% on setup</span><span>₹540.00</span></li>
                <li><span>First-year hosting &amp; publication (before GST)</span><span>₹1,200.00</span></li>
                <li><span>GST @ 18% on hosting</span><span>₹216.00</span></li>
                <li class="breakup-total"><span>Total payable</span><span>₹4,956.00</span></li>
            </ul>
        </div>
        <div class="price-cell">
            <div class="price-region">International</div>
            <div class="price">US${{ number_format((float) config('jannayaks.tier_pricing.international.profile_usd', 50), 0) }}</div>
            <div class="price-note">For applicants outside India</div>
        </div>
    </div>
    <div class="renewal-hd">Annual renewal — from the second year</div>
    <div class="price-grid">
        <div class="price-cell">
            <div class="price-region">India</div>
            <div class="price">{{ $renewal['amount_incl_formatted'] }}</div>
            <div class="price-note">GST-inclusive</div>
            <ul class="price-breakup">
                <li><span>Annual hosting &amp; publication (before GST)</span><span>₹1,200.00</span></li>
                <li><span>GST @ 18%</span><span>₹216.00</span></li>
                <li class="breakup-total"><span>Total annual renewal</span><span>₹1,416.00</span></li>
            </ul>
            <div class="price-breakup-note">Equivalent to approximately ₹100 per month before GST.</div>
        </div>
        <div class="price-cell">
            <div class="price-region">International</div>
            <div class="price">US${{ number_format((float) config('jannayaks.tier_pricing.international.renewal_usd', 15), 0) }}</div>
            <div class="price-note">Per year</div>
        </div>
    </div>
    <ul class="features">
      <li>Profile preparation, editorial presentation, publication and first-year hosting</li>
      <li>Up to three photographs, and your approval before publication</li>
      <li>Typographical and factual corrections are free</li>
      <li>The same Online Interview for every applicant</li>
    </ul>
  </div>

  <h2>Frequently asked questions</h2>

  <div class="faq">
    <strong>What is the advantage of having a JanNayaks Profile instead of a separate website?</strong>
    <p>A JanNayaks Profile gives you a dedicated online presence within a larger digital gallery. It brings together your personal background, journey, achievements, contributions and photographs in one professionally presented profile, with its own web address that you can share.</p>
    <p>Instead of spending on designing, developing, hosting and maintaining a separate website, you can have your profile on an established platform. JanNayaks takes care of the platform, presentation, hosting and maintenance, allowing you to focus on what matters — your journey and achievements.</p>
  </div>

  <div class="faq">
    <strong>Who can apply?</strong>
    <p>JanNayaks accepts profile submissions directly from individuals. You must be at least 18 years old and able to enter into a binding contract under Indian law.</p>
    <p lang="ml"><strong>ആർക്കാണ് അപേക്ഷിക്കാൻ കഴിയുക?</strong></p>
    <p lang="ml">വ്യക്തികളിൽ നിന്ന് നേരിട്ടാണ് JanNayaks-ൽ പ്രൊഫൈൽ സമർപ്പണങ്ങൾ സ്വീകരിക്കുന്നത്. നിങ്ങൾക്ക് 18 വയസ്സിന് മുകളിലായിരിക്കണം, ഇന്ത്യൻ നിയമപ്രകാരം നിയമപരമായി നിർബന്ധിതമായ ഒരു കരാർ ചെയ്യാൻ കഴിഞ്ഞിരിക്കണം.</p>
  </div>
  <div class="faq">
    <strong>What kinds of achievements can be featured?</strong>
    <p>Achievements and contributions from any field of work or public life can be featured. Profiles are prepared from the information and material you submit about yourself.</p>
    <p lang="ml"><strong>ഏതുതരം നേട്ടങ്ങളാണ് ഉൾപ്പെടുത്താവുന്നത്?</strong></p>
    <p lang="ml">ഏത് മേഖലയിലെയും പൊതുജീവിതത്തിലെയും നേട്ടങ്ങളും സംഭാവനകളും ഉൾപ്പെടുത്താവുന്നതാണ്. നിങ്ങൾ സ്വയം സമർപ്പിക്കുന്ന വിവരങ്ങളുടെയും രേഖകളുടെയും അടിസ്ഥാനത്തിലാണ് പ്രൊഫൈൽ തയ്യാറാക്കുന്നത്.</p>
  </div>

  <div class="faq">
    <strong>Do you publish profiles of people who have passed away?</strong>
    <p>Yes. JanNayaks can publish profiles of people who have passed away, subject to verification and editorial review. However, applications for such profiles will not be accepted through our online submission process. Please contact us directly by email to discuss such requests.</p>
    <p lang="ml"><strong>മരിച്ചുപോയ വ്യക്തികളുടെ പ്രൊഫൈലുകൾ പ്രസിദ്ധീകരിക്കാറുണ്ടോ?</strong></p>
    <p lang="ml">അതെ. മരിച്ചുപോയ വ്യക്തികളുടെ പ്രൊഫൈലുകൾ ആവശ്യമായ പരിശോധനയ്ക്കും എഡിറ്റോറിയൽ അവലോകനത്തിനും വിധേയമായി JanNayaks പ്രസിദ്ധീകരിക്കാവുന്നതാണ്. എന്നാൽ, ഇത്തരം പ്രൊഫൈലുകൾക്കായുള്ള അപേക്ഷകൾ ഞങ്ങളുടെ ഓൺലൈൻ സമർപ്പണ സംവിധാനത്തിലൂടെ സ്വീകരിക്കുന്നതല്ല. ഇത്തരം അഭ്യർത്ഥനകൾ ചർച്ച ചെയ്യുന്നതിനായി ദയവായി ഞങ്ങളെ നേരിട്ട് ഇമെയിൽ വഴി ബന്ധപ്പെടുക.</p>
  </div>
  <div class="faq">
    <strong>What does the Profile include?</strong>
    <p>An applicant may submit up to three photographs for the profile. Video links are not supported. JanNayaks supports English and Malayalam profiles.</p>
    <p lang="ml"><strong>പ്രൊഫൈലിൽ എന്താണ് ഉൾപ്പെടുന്നത്?</strong></p>
    <p lang="ml">ഒരു പ്രൊഫൈലിനായി പരമാവധി മൂന്ന് ഫോട്ടോകൾ സമർപ്പിക്കാം. വീഡിയോ ലിങ്കുകൾ ഉൾപ്പെടുത്താനുള്ള സൗകര്യമില്ല. JanNayaks-ൽ ഇംഗ്ലീഷ്, മലയാളം എന്നീ ഭാഷകളിലുള്ള പ്രൊഫൈലുകളാണ് പിന്തുണയ്ക്കുന്നത്.</p>
  </div>
  <div class="faq">
    <strong>Will my phone number or WhatsApp number appear publicly?</strong>
    <p>Your phone number and WhatsApp number are not displayed publicly on your published profile unless you have expressly authorised their display.</p>
    <p lang="ml"><strong>എന്റെ ഫോൺ നമ്പറോ WhatsApp നമ്പറോ പൊതുവായി കാണിക്കുമോ?</strong></p>
    <p lang="ml">നിങ്ങളുടെ വ്യക്തമായ അനുമതി ലഭിച്ചിട്ടില്ലെങ്കിൽ, ഫോൺ നമ്പറോ WhatsApp നമ്പറോ പ്രസിദ്ധീകരിച്ച പ്രൊഫൈലിൽ പൊതുജനങ്ങൾക്ക് ദൃശ്യമാകില്ല.</p>
  </div>
  <div class="faq">
    <strong>How does JanNayaks protect my personal information, and is the website accessible?</strong>
    <p>Jannayaks takes reasonable measures to protect personal information against unauthorised access, alteration, disclosure and loss. No website or online service can be guaranteed completely secure. If a security incident affects personal information, we will investigate, take appropriate steps to contain it, and give any notifications required by law.</p>
    <p>We have also endeavoured to make this website accessible and disability-friendly.</p>
  </div>
  <div class="faq">
    <strong>How does the Online Interview work?</strong>
    <p>After your application, you complete the Online Interview at your own pace, telling us about yourself, your work and your achievements, and upload source material.</p>
    <p lang="ml"><strong>ഓൺലൈൻ ഇന്റർവ്യൂ എങ്ങനെ പ്രവർത്തിക്കുന്നു?</strong></p>
    <p lang="ml">അപേക്ഷയ്ക്കുശേഷം, നിങ്ങളുടെ വേഗതയിൽ ഓൺലൈൻ ഇന്റർവ്യൂ പൂർത്തിയാക്കാം — സ്വയം, ജോലി, നേട്ടങ്ങൾ എന്നിവ പറയുകയും ഉറവിട രേഖകൾ അപ്‌ലോഡ് ചെയ്യുകയും ചെയ്യാം.</p>
  </div>
  <div class="faq">
    <strong>How is my profile prepared and approved?</strong>
    <p>Information submitted by applicants may be used in AI-assisted profile preparation. The prepared profile is subject to human editorial review and is made available to the applicant for review and approval before publication. Payment does not guarantee acceptance or publication. JanNayaks retains editorial discretion to accept or reject submissions. Profiles are prepared using information supplied by applicants and are subject to editorial review; editorial review does not amount to independent verification or certification of every statement.</p>
    <p lang="ml"><strong>എങ്ങനെയാണ് എന്റെ പ്രൊഫൈൽ തയ്യാറാക്കി അംഗീകരിക്കുന്നത്?</strong></p>
    <p lang="ml">അപേക്ഷകർ സമർപ്പിക്കുന്ന വിവരങ്ങൾ AI സഹായത്തോടെ പ്രൊഫൈൽ തയ്യാറാക്കുന്നതിനായി ഉപയോഗിക്കാം. തയ്യാറാക്കിയ പ്രൊഫൈൽ മനുഷ്യരുടെ എഡിറ്റോറിയൽ പരിശോധനയ്ക്ക് വിധേയമാക്കുകയും പ്രസിദ്ധീകരിക്കുന്നതിന് മുമ്പ് അപേക്ഷകന്റെ പരിശോധനയ്ക്കും അംഗീകാരത്തിനുമായി നൽകുകയും ചെയ്യും. പണമടച്ചതുകൊണ്ട് മാത്രം അപേക്ഷ സ്വീകരിക്കപ്പെടുകയോ പ്രൊഫൈൽ പ്രസിദ്ധീകരിക്കപ്പെടുകയോ ചെയ്യുമെന്ന് ഉറപ്പില്ല. അപേക്ഷകൾ സ്വീകരിക്കാനോ നിരസിക്കാനോ JanNayaks-ന് എഡിറ്റോറിയൽ വിവേചനാധികാരമുണ്ട്. പ്രൊഫൈലുകൾ അപേക്ഷകർ നൽകുന്ന വിവരങ്ങൾ ഉപയോഗിച്ച് തയ്യാറാക്കി എഡിറ്റോറിയൽ പരിശോധനയ്ക്ക് വിധേയമാക്കുന്നു; എഡിറ്റോറിയൽ പരിശോധന എല്ലാ പ്രസ്താവനകളും സ്വതന്ത്രമായി സ്ഥിരീകരിക്കലോ സാക്ഷ്യപ്പെടുത്തലോ അല്ല.</p>
  </div>
  <div class="faq">
    <strong>If I prepare my own profile and send it to you, will there be a reduction in charges?</strong>
    <p>You may send us a profile you have prepared yourself. It will still be subject to our editorial review, and the charges will remain the same. No reduction in charges applies.</p>
    <p lang="ml"><strong>ഞാൻ തന്നെ പ്രൊഫൈൽ തയ്യാറാക്കി അയച്ചാൽ നിരക്കിൽ കുറവുണ്ടാകുമോ?</strong></p>
    <p lang="ml">നിങ്ങൾ സ്വയം തയ്യാറാക്കിയ പ്രൊഫൈൽ ഞങ്ങൾക്ക് അയയ്ക്കാവുന്നതാണ്. അതും ഞങ്ങളുടെ എഡിറ്റോറിയൽ പരിശോധനയ്ക്ക് വിധേയമായിരിക്കും. നിരക്കിൽ യാതൊരു കുറവും ഉണ്ടായിരിക്കില്ല.</p>
  </div>
  <div class="faq">
    <strong>How is my profile published?</strong>
    <p>Your approved profile is published on JanNayaks with its own shareable link. Publication is subject to editorial acceptance.</p>
    <p lang="ml"><strong>എങ്ങനെയാണ് എന്റെ പ്രൊഫൈൽ പ്രസിദ്ധീകരിക്കുന്നത്?</strong></p>
    <p lang="ml">അംഗീകരിച്ച പ്രൊഫൈൽ, സ്വന്തം പങ്കിടാവുന്ന ലിങ്കോടെ JanNayaks-ൽ പ്രസിദ്ധീകരിക്കുന്നു. പ്രസിദ്ധീകരണം എഡിറ്റോറിയൽ സ്വീകാര്യതയ്ക്ക് വിധേയമാണ്.</p>
  </div>
  <div class="faq">
    <strong>Is a QR code provided?</strong>
    <p>Yes. A QR code is provided with each published profile. You can download and share it. Anyone scanning the code can open your profile directly.</p>
    <p lang="ml"><strong>QR കോഡ് ലഭിക്കുമോ?</strong></p>
    <p lang="ml">ഉണ്ട്. ഓരോ പ്രസിദ്ധീകരിച്ച പ്രൊഫൈലിനൊപ്പവും QR കോഡ് ലഭിക്കും. അത് ഡൗൺലോഡ് ചെയ്ത് പങ്കുവെക്കാം. കോഡ് സ്കാൻ ചെയ്യുന്നവർക്ക് നിങ്ങളുടെ പ്രൊഫൈൽ നേരിട്ട് തുറക്കാനാകും.</p>
  </div>
  <div class="faq">
    <strong>What does the Profile cost?</strong>
    <p>JanNayaks Profile: ₹4,956 in India (GST-inclusive) or US$50 international. It includes profile preparation, editorial presentation, publication and first-year hosting. Annual renewal from the second year is ₹1,416 in India (GST-inclusive) or US$15 international. Typographical and factual corrections are free.</p>
    <p lang="ml"><strong>പ്രൊഫൈലിന്റെ നിരക്ക് എത്രയാണ്?</strong></p>
    <p lang="ml">JanNayaks Profile: ഇന്ത്യയിൽ ₹4,956 (GST ഉൾപ്പെടെ) അല്ലെങ്കിൽ അന്തർദേശീയമായി US$50. പ്രൊഫൈൽ തയ്യാറാക്കൽ, എഡിറ്റോറിയൽ അവതരണം, പ്രസിദ്ധീകരണം, ആദ്യ വർഷ ഹോസ്റ്റിംഗ് എന്നിവ ഉൾപ്പെടുന്നു. രണ്ടാം വർഷം മുതൽ വാർഷിക പുതുക്കൽ ഇന്ത്യയിൽ ₹1,416 (GST ഉൾപ്പെടെ) അല്ലെങ്കിൽ US$15 അന്തർദേശീയമാണ്. അക്ഷരത്തെറ്റും വസ്തുതാപരമായ തിരുത്തലുകൾക്കും നിരക്കില്ല.</p>
  </div>
  <div class="faq">
    <strong>What if JanNayaks declines my application?</strong>
    <p>All applications are subject to editorial acceptance. If JanNayaks rejects an application before publication, the full amount paid, including applicable taxes, will be refunded.</p>
    <p lang="ml"><strong>JanNayaks അപേക്ഷ നിരസിച്ചാൽ?</strong></p>
    <p lang="ml">എല്ലാ അപേക്ഷകളും എഡിറ്റോറിയൽ സ്വീകാര്യതയ്ക്ക് വിധേയമാണ്. പ്രസിദ്ധീകരണത്തിന് മുമ്പ് ഒരു അപേക്ഷ നിരസിച്ചാൽ, ബാധകമായ നികുതികൾ ഉൾപ്പെടെ നൽകിയ മുഴുവൻ തുകയും തിരികെ നൽകും.</p>
  </div>
  <div class="faq">
    <strong>When am I eligible for a refund?</strong>
    <p>A refund can be requested only before your profile is published. The request must reach JanNayaks within seven days from the date your completed profile is made available in your dashboard. A notification is also sent by email or WhatsApp, but the seven days are counted from the dashboard date. After seven days, no refund is permitted, subject to mandatory law. The seven days only decide when refund eligibility ends; your profile is published only after you approve it. If JanNayaks rejects an application before publication, the full amount paid, including applicable taxes, is refunded. Approved refunds are processed within 14 days. Annual renewal fees are not refundable.</p>
    <p lang="ml"><strong>എപ്പോഴാണ് റീഫണ്ടിന് അർഹതയുള്ളത്?</strong></p>
    <p lang="ml">നിങ്ങളുടെ പ്രൊഫൈൽ പ്രസിദ്ധീകരിക്കുന്നതിന് മുമ്പ് മാത്രമേ Refund ആവശ്യപ്പെടാനാകൂ. പൂർത്തിയായ പ്രൊഫൈൽ നിങ്ങളുടെ Dashboard-ൽ ലഭ്യമാക്കിയ തീയതി മുതൽ ഏഴ് ദിവസത്തിനുള്ളിൽ അഭ്യർത്ഥന JanNayaks-ൽ ലഭിച്ചിരിക്കണം. Email അല്ലെങ്കിൽ WhatsApp വഴി അറിയിപ്പും അയയ്ക്കും; എങ്കിലും ഏഴ് ദിവസം കണക്കാക്കുന്നത് Dashboard-ൽ ലഭ്യമാക്കിയ തീയതി മുതലാണ്. ഏഴ് ദിവസത്തിനുശേഷം, ബാധകമായ നിയമപ്രകാരം ഒഴിവാക്കാനാവാത്ത അവകാശങ്ങൾ ഒഴികെ, Refund അനുവദിക്കില്ല. ഏഴ് ദിവസത്തെ കാലയളവ് Refund അർഹത എപ്പോൾ അവസാനിക്കുന്നു എന്ന് മാത്രമാണ് നിശ്ചയിക്കുന്നത്; നിങ്ങൾ അംഗീകരിച്ചതിനുശേഷം മാത്രമേ പ്രൊഫൈൽ പ്രസിദ്ധീകരിക്കൂ. പ്രസിദ്ധീകരണത്തിന് മുമ്പ് JanNayaks ഒരു അപേക്ഷ നിരസിച്ചാൽ, ബാധകമായ നികുതികൾ ഉൾപ്പെടെ അടച്ച മുഴുവൻ തുകയും Refund ചെയ്യും. അംഗീകരിച്ച Refund-കൾ 14 ദിവസത്തിനുള്ളിൽ പ്രോസസ്സ് ചെയ്യും. വാർഷിക Renewal ഫീസ് Refund ചെയ്യുന്നതല്ല.</p>
  </div>
  <div class="faq">
    <strong>What if I do not pay the annual renewal?</strong>
    <p>If the annual hosting renewal fee is not paid by its due date, your profile is taken down seven days after the due date. We keep your profile data for one year after the takedown, and during that year you can restore the profile by paying the renewal fee. After that year, the data may be permanently deleted, subject to legal retention requirements. Renewal fees pay for hosting and infrastructure and are not refundable.</p>
    <p lang="ml"><strong>വാർഷിക പുതുക്കൽ ഫീസ് അടയ്ക്കാതിരുന്നാൽ എന്തുചെയ്യും?</strong></p>
    <p lang="ml">വാർഷിക Hosting Renewal ഫീസ് അടയ്ക്കേണ്ട തീയതിക്കകം അടച്ചില്ലെങ്കിൽ, ആ തീയതി കഴിഞ്ഞ് ഏഴ് ദിവസത്തിനുശേഷം നിങ്ങളുടെ പ്രൊഫൈൽ Take Down ചെയ്യും. Take Down ചെയ്തതിന് ശേഷം ഒരു വർഷം പ്രൊഫൈൽ വിവരങ്ങൾ ഞങ്ങൾ സൂക്ഷിക്കും; ഈ കാലയളവിൽ Renewal ഫീസ് അടച്ച് പ്രൊഫൈൽ പുനഃസ്ഥാപിക്കാം. ഒരു വർഷത്തിനുശേഷം, നിയമപരമായ സൂക്ഷിക്കൽ ബാധ്യതകൾക്ക് വിധേയമായി, വിവരങ്ങൾ സ്ഥിരമായി മായ്ക്കപ്പെട്ടേക്കാം. Renewal ഫീസ് Hosting, Infrastructure ചെലവുകൾക്കുള്ളതാണ്; അത് Refund ചെയ്യുന്നതല്ല.</p>
  </div>
  <div class="faq">
    <strong>What if I do not approve my profile?</strong>
    <p>If you do not approve the completed profile or request corrections within 30 days from the date it is made available in your dashboard, the application is treated as lapsed and the profile is not published.</p>
    <p lang="ml"><strong>എന്റെ പ്രൊഫൈൽ ഞാൻ അംഗീകരിക്കാതിരുന്നാൽ എന്തുചെയ്യും?</strong></p>
    <p lang="ml">പൂർത്തിയായ പ്രൊഫൈൽ നിങ്ങളുടെ Dashboard-ൽ ലഭ്യമാക്കിയ തീയതി മുതൽ 30 ദിവസത്തിനുള്ളിൽ നിങ്ങൾ അത് അംഗീകരിക്കുകയോ തിരുത്തലുകൾ ആവശ്യപ്പെടുകയോ ചെയ്തില്ലെങ്കിൽ, അപേക്ഷ ലാപ്സ് ആയതായി കണക്കാക്കുകയും പ്രൊഫൈൽ പ്രസിദ്ധീകരിക്കാതിരിക്കുകയും ചെയ്യും.</p>
  </div>
  <div class="faq">
    <strong>Can I recommend someone else?</strong>
    <p>Know someone whose achievements deserve recognition? Recommend them for JanNayaks through the Recommend Someone form. A recommendation is not an application submitted by the recommended person; a profile is created only if they themselves apply and consent.</p>
    <p lang="ml"><strong>മറ്റൊരാളെ ശുപാർശ ചെയ്യാമോ?</strong></p>
    <p lang="ml">അംഗീകാരം അർഹിക്കുന്ന നേട്ടങ്ങളുള്ള ഒരാളെ അറിയാമോ? Recommend Someone ഫോം വഴി അവരെ JanNayaks-നായി ശുപാർശ ചെയ്യുക. ശുപാർശ ഒരു അപേക്ഷയല്ല; അവർ സ്വയം സമ്മതിച്ച് അപേക്ഷിക്കുമ്പോൾ മാത്രമേ പ്രൊഫൈൽ സൃഷ്ടിക്കൂ.</p>
  </div>
  <div class="faq">
    <strong>How do I create a profile?</strong>
    <p>Use Create Profile, sign in with your username and password, or sign in with Google, and begin your profile application. Payment is based on the Profile price shown above.</p>
    <p lang="ml"><strong>എങ്ങനെ പ്രൊഫൈൽ സൃഷ്ടിക്കാം?</strong></p>
    <p lang="ml">Create Profile ഉപയോഗിച്ച്, username/password അല്ലെങ്കിൽ Google വഴി സൈൻ ഇൻ ചെയ്ത് പ്രൊഫൈൽ അപേക്ഷ ആരംഭിക്കുക. മുകളിൽ കാണിച്ച പ്രൊഫൈൽ നിരക്കിന് അനുസരണമാണ് പണമടയ്ക്കേണ്ടത്.</p>
  </div>
  <div class="faq">
    <strong>When is payment taken?</strong>
    <p>The Profile fee is collected in the application before the interview and uploads. The amount is calculated on the server.</p>
    <p lang="ml"><strong>എപ്പോഴാണ് പണമടയ്ക്കുന്നത്?</strong></p>
    <p lang="ml">ഇന്റർവ്യൂക്കും അപ്‌ലോഡുകൾക്കും മുമ്പായി അപേക്ഷയിൽ തന്നെ പ്രൊഫൈൽ ഫീസ് ഈടാക്കുന്നു. തുക സെർവറിൽ കണക്കാക്കുന്നു.</p>
  </div>
  <div class="faq">
    <strong>What is annual hosting renewal?</strong>
    <p>After the first publication period, annual renewal is ₹1,416 in India (GST-inclusive) or US$15 international for every profile. This renewal keeps the profile and its permanent URL published and is separate from the initial Profile fee.</p>
    <p lang="ml"><strong>വാർഷിക ഹോസ്റ്റിംഗ് പുതുക്കൽ എന്താണ്?</strong></p>
    <p lang="ml">ആദ്യ പ്രസിദ്ധീകരണ കാലയളവിനുശേഷം, ഓരോ പ്രൊഫൈലിനും വാർഷിക പുതുക്കൽ ഇന്ത്യയിൽ ₹1,416 (GST ഉൾപ്പെടെ) അല്ലെങ്കിൽ അന്തർദേശീയമായി US$15 ആണ്. ഈ പുതുക്കൽ പ്രൊഫൈലും അതിന്റെ സ്ഥിരം URL-ഉം പ്രസിദ്ധീകരിച്ച് നിൽക്കാൻ സഹായിക്കുന്നു; ഇത് ആദ്യ പ്രൊഫൈൽ ഫീസിൽ നിന്ന് വേറിട്ടതാണ്.</p>
  </div>
  <div class="faq">
    <strong>What about profile revisions after publication?</strong>
    <p>Typographical and factual corrections are free — submit them through your customer panel and the editorial team reviews them. Substantial rewriting is assessed individually: JanNayaks quotes the work before it begins, and the published profile stays unchanged until you approve a reviewed update.</p>
    <p lang="ml"><strong>പ്രസിദ്ധീകരണത്തിനുശേഷമുള്ള പ്രൊഫൈൽ തിരുത്തലുകൾ എങ്ങനെ?</strong></p>
    <p lang="ml">അക്ഷരത്തെറ്റും വസ്തുതാപരമായ തിരുത്തലുകളും സൗജന്യമാണ് — ഉപഭോകതൃ പാനലിലൂടെ സമർപ്പിക്കുക, എഡിറ്റോറിയൽ ടീം പരിശോധിക്കുന്നു. വലിയ തിരുത്തലുകൾ വ്യക്തിഗതമായി വിലയിരുത്തുന്നു: ജോലി ആരംഭിക്കുംമുമ്പ് JanNayaks നിരക്ക് റിപ്പോർട്ട് ചെയ്യുന്നു, നിങ്ങൾ പരിശോധിച്ച് അംഗീകരിക്കുന്ന അപ്ഡേറ്റ് വരെ പ്രസിദ്ധീകരിച്ച പ്രൊഫൈൽ മാറ്റമില്ലാതെ തുടരുന്നു.</p>
  </div>
  <div class="faq">
    <strong>Where can I see example profiles?</strong>
    <p><a href="{{ route('demo-profiles.index') }}">View Demo Profiles</a> opens a collection of fictional demonstration profiles showing how finished pages read. Published profiles appear in the <a href="{{ route('gallery.index') }}">Gallery</a>.</p>
  </div>
  <div class="faq">
    <strong>How is my personal profile URL created?</strong>
    <p>Yes. Every published profile has its own personal URL. You can share this address with others just like the address of a personal website. For example: jannayaks.in/arun.kumar or, if that name-based address is already taken, jannayaks.in/arun.kumar12. The profile remains accessible while your membership is active and the profile continues to be published on JanNayaks.</p>
    <p lang="ml">ഉണ്ട്. പ്രസിദ്ധീകരിക്കുന്ന ഓരോ പ്രൊഫൈലിനും സ്വന്തമായൊരു വ്യക്തിഗത URL ഉണ്ടായിരിക്കും. ഒരു വ്യക്തിഗത വെബ്‌സൈറ്റിന്റെ വിലാസം പോലെ ഈ ലിങ്ക് മറ്റുള്ളവരുമായി പങ്കുവെക്കാം. അംഗത്വം സജീവമായിരിക്കുകയും പ്രൊഫൈൽ JanNayaks-ൽ പ്രസിദ്ധീകരിച്ച നിലയിൽ തുടരുകയും ചെയ്യുന്നിടത്തോളം പ്രൊഫൈൽ ലഭ്യമായിരിക്കും.</p>
  </div>
  <div class="faq">
    <strong>Can I change my profile URL after publication?</strong>
    <p>Your profile URL is generated using the preferred name you provide during the application process, subject to availability and formatting requirements. Once your profile is published, its URL cannot be changed. Please choose your preferred name carefully before submitting your application.</p>
    <p lang="ml">അപേക്ഷാ സമയത്ത് നിങ്ങൾ നൽകുന്ന ഇഷ്ടപ്പെട്ട പേര് ഉപയോഗിച്ചാണ്, ലഭ്യതയ്ക്കും ഫോർമാറ്റിനും വിധേയമായി, നിങ്ങളുടെ പ്രൊഫൈൽ URL സൃഷ്ടിക്കുന്നത്. പ്രൊഫൈൽ പ്രസിദ്ധീകരിച്ചുകഴിഞ്ഞാൽ അതിന്റെ URL മാറ്റാൻ കഴിയില്ല. അതിനാൽ അപേക്ഷ സമർപ്പിക്കുന്നതിന് മുമ്പ് ഇഷ്ടപ്പെട്ട പേര് ശ്രദ്ധാപൂർവം തിരഞ്ഞെടുക്കുക.</p>
  </div>

  <p class="back"><a href="{{ route('home') }}">← Back to homepage</a></p>
</main>

@include('partials.public-footer')
@include('partials.google-translate')
</body>
</html>
