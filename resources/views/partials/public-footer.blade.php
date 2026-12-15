{{-- Shared public footer — JanNayaks.
     Typographic, no logo block; grouped Platform/Support/Legal columns.
     Platform and legal links are live routes. ABOUT destinations and Help
     Centre are pending their own pages (kept per the approved footer
     structure; wire them when those pages exist). --}}
<footer class="jf-footer">
<style>
.jf-footer{background:#214d68;color:rgba(255,255,255,.82);padding:26px 22px 16px;margin-top:24px;font-family:'DM Sans',system-ui,sans-serif}
.jf-inner{max-width:1180px;margin:0 auto}
.jf-grid{display:grid;grid-template-columns:1.35fr 1fr 1fr 1fr;gap:12px 36px}
.jf-brand .jf-logo{display:block;width:260px;max-width:100%;height:auto;background:#FAF6EE;padding:7px 10px;margin:0 0 4px;border-radius:2px}

.jf-contact{list-style:none;margin:12px 0 0;padding:0}
.jf-contact li{margin:0 0 4px;font-size:13px;color:rgba(255,255,255,.72)}
.jf-contact a{color:rgba(255,255,255,.85);text-decoration:none;border-bottom:1px dotted rgba(255,255,255,.35)}
.jf-contact a:hover{color:#e8c48a;border-color:#e8c48a}
.jf-links{list-style:none;margin:0;padding:0}
.jf-links li{margin:0 0 2px}
/* Compact footer: one-line visual spacing between links, with the clickable
   area extended invisibly (pseudo-element) to a comfortable 44px-class tap
   target — no visible gaps are reintroduced. */
.jf-links a{color:rgba(255,255,255,.82);text-decoration:none;font-size:13.5px;display:inline-flex;align-items:center;min-height:26px;padding:0 2px;position:relative}
.jf-links a::before{content:'';position:absolute;left:-10px;right:-10px;top:-9px;bottom:-9px}
.jf-links a:hover{color:#e8c48a}
.jf-bottom{border-top:1px solid rgba(255,255,255,.14);margin-top:14px;padding-top:12px;display:flex;flex-wrap:wrap;gap:10px 26px;justify-content:space-between;font-size:11.5px;color:rgba(255,255,255,.62)}
.jf-verify{background:#fff;border-radius:8px;padding:14px 18px 12px;margin:36px 0 0}
.jf-verify p{font-size:12.5px;line-height:1.6;color:#4b4b48;margin:0 auto 8px;max-width:920px}
.jf-verify .jf-verify-ml{font-size:12.5px;line-height:1.75;color:#56524a;margin-bottom:0}
@media(max-width:560px){.jf-verify{padding:12px 14px 10px}.jf-verify p{font-size:12px}.jf-verify .jf-verify-ml{font-size:12px}}
@media(max-width:960px){.jf-grid{grid-template-columns:1fr 1fr 1fr}.jf-brand{grid-column:1/-1}}
@media(max-width:560px){.jf-grid{grid-template-columns:1fr 1fr;gap:12px 26px}.jf-footer{padding:24px 18px 14px}}
</style>
<div class="jf-inner">
    <div class="jf-grid">
        <div class="jf-brand">
            <img class="jf-logo" src="{{ asset('branding/jannayaks-logo-lives-that-inspire.webp') . '?v=6' }}" alt="JanNayaks — Lives That Inspire">
            <ul class="jf-contact">
                <li><a href="mailto:{{ config('jannayaks.contact.public_email') }}">{{ config('jannayaks.contact.public_email') }}</a></li>
            </ul>
        </div>
        <div class="jf-col" role="navigation" aria-label="Platform">
            <ul class="jf-links">
                <li><a href="{{ route('gallery.index') }}">Gallery</a></li>
                <li><a href="{{ route('demo-profiles.index') }}">View Demo Profiles</a></li>
                <li><a href="{{ route('search.index') }}">Search</a></li>
                <li><a href="{{ route('apply') }}">Create Profile</a></li>
                <li><a href="{{ route('faq-charges') }}">FAQ &amp; Charges</a></li>
            </ul>
        </div>
        <div class="jf-col" role="navigation" aria-label="Support">
            <ul class="jf-links">
                <li><a href="mailto:{{ config('jannayaks.contact.public_email') }}">Contact Us</a></li>

                <li><a href="{{ route('legal.privacy') }}">Privacy Policy</a></li>
                <li><a href="{{ route('legal.terms') }}">Terms &amp; Conditions</a></li>
                <li><a href="{{ route('legal.grievance') }}">Grievance Redressal</a></li>
            </ul>
        </div>
        <div class="jf-col" role="navigation" aria-label="Legal">
            <ul class="jf-links">
                <li><a href="{{ route('legal.refund') }}">Refund &amp; Cancellation</a></li>
                <li><a href="{{ route('legal.disclaimer') }}">Disclaimer</a></li>
            </ul>
        </div>
    </div>
    <div class="jf-verify" role="note" aria-label="Reader verification notice">
        <p>JanNayaks does not independently verify the factual information, claims, qualifications, achievements or statements provided by profile owners. Readers should independently verify relevant details before relying on them for personal, matrimonial, professional or commercial purposes.</p>
        <p class="jf-verify-ml" lang="ml">പ്രൊഫൈൽ ഉടമകൾ നൽകുന്ന വസ്തുതാപരമായ വിവരങ്ങൾ, അവകാശവാദങ്ങൾ, യോഗ്യതകൾ, നേട്ടങ്ങൾ അല്ലെങ്കിൽ പ്രസ്താവനകൾ JanNayaks സ്വതന്ത്രമായി സ്ഥിരീകരിക്കുന്നില്ല. വ്യക്തിപരമോ വിവാഹപരമോ തൊഴിൽപരമോ വാണിജ്യപരമോ ആയ ആവശ്യങ്ങൾക്ക് അവയെ ആശ്രയിക്കുന്നതിന് മുമ്പ് വായനക്കാർ ബന്ധപ്പെട്ട വിവരങ്ങൾ സ്വതന്ത്രമായി പരിശോധിക്കേണ്ടതാണ്.</p>
    </div>
    <div class="jf-bottom">
        <span>© {{ date('Y') }} JanNayaks™ · Vintara Digiventures LLP</span>
    </div>
</div>
</footer>
