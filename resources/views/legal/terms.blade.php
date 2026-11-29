@extends('legal.base', ['legalActive' => 'terms', 'legalEffectiveDate' => '10 November 2026'])

@section('title', 'Terms and Conditions — Jannayaks')
@section('seoDescription', 'The terms that apply when you use jannayaks.in: eligibility, applications, editorial review and approval, payments, refunds, prohibited use and governing law.')
@section('seoCanonical', route('legal.terms'))
@section('legal_heading', 'Terms and Conditions')
@section('legal_intro', 'These Terms govern access to and use of jannayaks.in and its profile creation, editing, account, publication and related digital services.')

@section('legal_body')
<h2>1. Operator, eligibility and acceptance</h2>
{{-- FLAG(owner-review): confirm the registered office and entity-form descriptor below for Vintara Digiventures LLP (LLP details not yet supplied). --}}
<p>jannayaks.in is owned and operated by Vintara Digiventures LLP, operating from 3-532A, Manchadi Jn, Moongode P.O., Thiruvananthapuram, Kerala 695573, India. By creating an account, submitting an application, using the platform, approving a profile, making a payment or accessing a published profile, you agree to these Terms and the policies linked from the website.</p>
<p>You must be at least 18 years old and able to enter into a binding contract under Indian law. We do not knowingly accept applications from, or publish profiles of, persons under 18. If you act for an organisation or another person, you confirm that you are authorised to do so. If you do not agree, do not use the service.</p>

<h2>2. Nature of the service</h2>
<p>Jannayaks™ is an online platform through which individuals may submit information and materials for the preparation, editing, management and publication of digital profiles. The service may include questionnaires, editorial preparation, profile previews, account facilities, payment processing and profile hosting.</p>
<p>Profiles are prepared first using artificial intelligence tools and are then checked by human editors before they are shown to you for approval. Editorial checking is a quality step. It does not mean that every statement, date, credential or claim has been independently verified.</p>
<p>Jannayaks does not currently offer applicants an option to have a profile published on IconsHerald. Any profile already authorised for display there under an earlier, specific arrangement remains subject to the terms of that authorisation and the <a href="{{ route('legal.privacy') }}">Privacy Policy</a>.</p>

<h2>3. Applications, identity and authority</h2>
<p>You must give information that is accurate, current and not misleading. You must have authority to submit the information, photographs, documents, quotations and other materials you provide. Where an application concerns another person, you must obtain that person’s informed permission and any permission needed for the materials supplied. We may contact that person to confirm, and may ask for evidence of your authority.</p>
<p>We may decline, pause or request changes to an application where information is incomplete, rights are unclear, identity or consent is disputed, or publication may create legal, safety or reputational concerns. Jannayaks reserves the right to accept or reject applications according to its editorial guidelines, and payment does not guarantee publication.</p>

<h2>4. Editorial review, approval and publication</h2>
<p>We may edit, organise, translate, format or adapt submitted material for clarity, consistency, length, style and presentation. A profile is “submitted for approval” when we make the prepared version available to you for review, and “approved” when you confirm it for publication.</p>
<p>You are responsible for reviewing the final text, names, dates, claims, images, links and other details before approving. Your approval authorises publication of that approved version, subject to these Terms and the <a href="{{ route('legal.privacy') }}">Privacy Policy</a>. Approval also affects your refund rights, as set out in the <a href="{{ route('legal.refund') }}">Refund and Cancellation Policy</a>.</p>
<p>We may correct technical errors, broken links, formatting issues or clear factual mistakes. Material editorial changes will go through the review process where reasonably practicable.</p>
<p>Publication is not an endorsement, certification, award or verification of a person’s achievements, position or affiliations unless a specific verification is expressly described.</p>

<h2>5. User content and permissions</h2>
<p>You keep the rights you own in material you submit. You give Vintara Digiventures LLP a non-exclusive, worldwide, royalty-free licence to receive, store, reproduce, edit, format, translate, transmit and display that material, and to process it through the tools described in Section 2, only as reasonably necessary to provide the requested services, run the platform, keep it secure, comply with law and publish to the destinations you select and approve.</p>
<p>You confirm that this licence does not infringe another person’s copyright, trademark, privacy, publicity or other rights. You must not submit unlawful, defamatory, deceptive, infringing, confidential or harmful material.</p>

<h2>6. Fees, taxes and payments</h2>
<p>Charges, taxes, payment milestones and the scope of the service are shown on the service, checkout or payment screen before you pay. The transaction record and the checkout disclosures form part of the purchase terms.</p>
<p>Payments are processed by third-party payment providers, whose terms and privacy notices may also apply. We do not ask for or store your card PIN, banking password or payment authentication credentials. No price is fixed by these Terms.</p>

<h2>7. Cancellation, refunds and renewals</h2>
<p>Cancellation and refund requests are governed by the <a href="{{ route('legal.refund') }}">Refund and Cancellation Policy</a>, the service terms disclosed before payment and applicable law. In summary, the Policy provides a full refund until your profile is submitted for approval, a 60% refund for up to seven days after submission, and no refund once the profile is approved or the seven days have passed. The Policy contains the full terms and exceptions.</p>
<p>Any renewal will be subject to the renewal terms disclosed before the renewal transaction. A payment method is charged automatically only where you have given an express recurring-payment authorisation. Nothing in these Terms excludes consumer rights that cannot lawfully be excluded.</p>

<h2>Editorial Acceptance and Refunds</h2>
<p>All applications to Jannayaks are subject to editorial acceptance. Jannayaks reserves the right to accept or reject an application in accordance with its editorial guidelines.</p>
<p>Payment of the profile fee does not guarantee publication.</p>
<p>If Jannayaks rejects an application before publication, the full amount paid, including applicable taxes, will be refunded to the original payment method.</p>
<p><strong>Editorial Acceptance-ഉം Refund-ഉം</strong></p>
<p>Jannayaks-ലേക്കുള്ള എല്ലാ അപേക്ഷകളും Editorial Acceptance-ന് വിധേയമാണ്. Editorial Guidelines അനുസരിച്ച് അപേക്ഷ സ്വീകരിക്കാനോ നിരസിക്കാനോ Jannayaks-ന് അധികാരമുണ്ട്.</p>
<p>Profile Fee അടയ്ക്കുന്നത് പ്രൊഫൈൽ പ്രസിദ്ധീകരിക്കപ്പെടുമെന്ന ഉറപ്പല്ല.</p>
<p>പ്രസിദ്ധീകരണത്തിന് മുമ്പ് Jannayaks ഒരു അപേക്ഷ നിരസിക്കുകയാണെങ്കിൽ, ബാധകമായ നികുതികൾ ഉൾപ്പെടെ അടച്ച മുഴുവൻ തുകയും യഥാർത്ഥ Payment Method-ലേക്ക് Refund ചെയ്യുന്നതാണ്.</p>

<h2>8. Public display, suspension and removal</h2>
<p>A published profile may be accessible to the public and may be indexed, cached, linked to or copied by third parties beyond our control.</p>
<p>We may restrict, suspend, hide or remove content or an account where we reasonably believe this is necessary to address a legal notice, rights complaint, privacy concern, security risk, suspected fraud, breach of these Terms, court or government direction, or risk of harm. Where appropriate, we may seek clarification first.</p>
<p>You may ask for correction, withdrawal or deletion through the contact details below, subject to legal retention duties, unresolved disputes and backup cycles.</p>

<h2>9. Prohibited use</h2>
<ul>
    <li>Do not impersonate another person or submit material without authority.</li>
    <li>Do not claim a political office, party position, membership or affiliation that you do not hold.</li>
    <li>Do not upload unlawful, defamatory, threatening, discriminatory, obscene, infringing or privacy-invasive content.</li>
    <li>Do not scrape, harvest, probe, reverse engineer, disrupt or attempt unauthorised access to the platform or its data.</li>
    <li>Do not use the service to mislead the public, commit fraud, violate another person’s rights or get around security controls.</li>
</ul>

<h2>10. Intellectual property</h2>
<p>The platform software, interface, code, layout, design, logos, editorial templates and other materials created or owned by Vintara Digiventures LLP remain its property or are used under licence. No ownership passes to you except the limited rights stated in these Terms.</p>
<p>Jannayaks™ is used as a trademark of Vintara Digiventures LLP. A trademark application has been filed and is pending. Registration has not been granted.</p>

<h2>11. Third-party services and availability</h2>
<p>The platform depends on third-party hosting, storage, network, email, payment and software services, including artificial intelligence services. Their availability and terms are outside our complete control. We take reasonable operational measures but do not promise uninterrupted or error-free service. Maintenance, security incidents, network failures or third-party outages may temporarily affect access.</p>

<h2>12. Disclaimers and limitation of liability</h2>
<p>We do not guarantee career advancement, business opportunities, election or political outcomes, public recognition, search-engine ranking, media coverage or any other result.</p>
<p>To the extent the law permits, Vintara Digiventures LLP is not liable for indirect or consequential loss arising from use of the platform. Nothing in these Terms excludes liability that cannot lawfully be excluded, including liability for fraud, wilful misconduct or statutory consumer rights.</p>

<h2>13. Force majeure</h2>
<p>We are not responsible for delay or failure caused by events beyond our reasonable control, such as severe natural events, fire, flood, war, civil emergency, government action, widespread power, telecommunications or internet failure, data-centre disruption or large-scale cyberattack. We will take reasonable steps to limit the impact and restore affected services.</p>

<h2>14. Suspension, termination and survival</h2>
<p>You may stop using the service at any time. We may suspend or end your access for breach of these Terms or for the reasons in Section 8. Provisions that by their nature should continue, including those on intellectual property, liability, refunds already determined and governing law, continue after termination.</p>

<h2>15. General</h2>
<p>If any part of these Terms is held unenforceable, the rest remains in effect. These Terms and the policies linked from the website are the whole agreement between you and us about the service. A delay in enforcing a right is not a waiver of it. We may send notices to the email address on your account.</p>

<h2>16. Governing law and jurisdiction</h2>
<p>These Terms are governed by the laws of India. Subject to mandatory consumer jurisdiction and other rights that cannot be excluded, the courts of competent jurisdiction in Thiruvananthapuram, Kerala, India have jurisdiction over disputes.</p>

<h2>17. Changes and contact</h2>
<p>We may update these Terms by publishing a revised version with an updated effective date, and will communicate material changes through the platform where reasonably practicable.</p>
<p>For questions or notices, write to <a href="mailto:founder@jannayaks.in">founder@jannayaks.in</a> or to Vintara Digiventures LLP, operating from 3-532A, Manchadi Jn, Moongode P.O., Thiruvananthapuram, Kerala 695573, India.</p>
@endsection
