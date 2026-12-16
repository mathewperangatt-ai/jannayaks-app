<?php

return [
    /*
    | Payments testing mode (TEMPORARY — pre-gateway-launch).
    | While true, the payment requirement is suspended for everyone: new
    | testers can complete the whole workflow (interview, uploads) without
    | paying, payment initiation endpoints are refused, and the payment page
    | explains the suspension. Nothing records a fake settlement —
    | applications simply stay in their pre-payment state. The genuine
    | settlement path (webhook → markPaidOrCaptured → afterSettled), the
    | allowlisted payments:simulate-test-payment command, and all payment
    | models/records are untouched.
    | Restore the normal payment-required workflow by setting
    | JANNAYAKS_PAYMENTS_TESTING_MODE=false (or removing the variable) — no
    | database reset or migration involved. Enabling real payments ALSO
    | requires services.razorpay.enabled=true with authorized credentials;
    | this flag alone never activates the gateway.
    */
    'payments' => [
        'testing_mode' => env('JANNAYAKS_PAYMENTS_TESTING_MODE', false),
    ],

    /*
    | Google Analytics 4 (public marketing pages only).
    |
    | Empty / unset disables every analytics script. A value must match the
    | GA4 Measurement ID pattern G-XXXXXXXX; anything else is treated as empty.
    | Do not load this on Filament, authenticated application/payment/interview
    | shells, or admin pages. Page views use the default full-page MPA hit —
    | no SPA navigation listeners.
    */
    'ga4' => [
        'measurement_id' => (static function (): string {
            $raw = strtoupper(trim((string) env('JANNAYAKS_GA4_MEASUREMENT_ID', '')));

            return preg_match('/^G-[A-Z0-9]+$/', $raw) === 1 ? $raw : '';
        })(),
    ],

    /*
    | Temporary editorial test bypass (DISABLED by default).
    |
    | Unlike payments.testing_mode, this never applies to every application.
    | It applies only when enabled AND the linked profile reference_code is
    | in the comma-separated allowlist. It does not record a payment,
    | invoice, webhook or settlement, and it does not mark an editorial
    | draft approved. Publication of an unapproved draft stays forbidden.
    |
    | reference_codes is empty unless JANNAYAKS_EDITORIAL_TEST_BYPASS_REFERENCES
    | is set. A profile reference is unique in the database; confirm the
    | allowlisted code is the single synthetic test profile before enabling.
    | Set JANNAYAKS_EDITORIAL_TEST_BYPASS_ENABLED=false (or remove it) to
    | restore the ordinary workflow. No database reset is required.
    */
    'editorial_test_bypass' => [
        'enabled' => env('JANNAYAKS_EDITORIAL_TEST_BYPASS_ENABLED', false),
        'reference_codes' => env('JANNAYAKS_EDITORIAL_TEST_BYPASS_REFERENCES', ''),
    ],

    /*
    | Temporary publication test bypass (DISABLED by default).
    |
    | Separate from the editorial preview bypass and from payments.testing_mode.
    | When enabled, only a uniquely identified allowlisted profile that is not
    | already publicly listed may be published without a settled payment.
    | Payment status stays pending. No payment, invoice, receipt, webhook, or
    | settlement is written. Customer approval of the exact approved English
    | version is still required, including against the exceptional admin path.
    | The reference list is empty unless
    | JANNAYAKS_PUBLICATION_TEST_BYPASS_REFERENCES is set. Do not put a
    | production reference in this file. Set the flag false (or remove it)
    | to restore the payment gate. No database reset is required. A profile
    | already published through this bypass stays public until an admin
    | unpublishes it.
    */
    'publication_test_bypass' => [
        'enabled' => env('JANNAYAKS_PUBLICATION_TEST_BYPASS_ENABLED', false),
        'reference_codes' => env('JANNAYAKS_PUBLICATION_TEST_BYPASS_REFERENCES', ''),
    ],

    'tier_pricing' => [
        'currency' => 'INR',
        'gst_percent' => 18,
        /*
        | One public Standard Profile. Living charges are GST-INCLUSIVE: the
        | advertised Indian amount is the exact checkout total (base_amount
        | = 5000 with gst_inclusive=true). Subject to confirmation with the
        | owner's chartered accountant before the live gateway is enabled.
        | New applications: pricing_generation=standard_profile, internal
        | package_tier=distinguished (editorial depth key only).
        | Historical emerging/accomplished/distinguished rows keep null
        | pricing_generation and their original package base amounts / media
        | entitlements below. Do not reprice those rows from standard_profile.
        | International prices (US$50 profile / US$15 renewal) are display-only
        | reference amounts — the gateway remains INR-only and international
        | payments are NOT enabled.
        | No launch discount and no crossed-out comparison price. Typographical
        | and factual corrections are free; substantial rewriting is assessed
        | individually and quoted before work begins.
        */
        'standard_profile' => [
            'internal_tier' => 'distinguished',
            'label' => 'Profile',
            'base_amount' => 5000,
            'gst_inclusive' => true,
            'description' => 'One GST-inclusive price of ₹5,000 (India) covering profile preparation, editorial presentation, publication and first-year hosting.',
            'photo_slots' => 3,
            'includes_video_link' => false,
        ],
        'packages' => [
            'emerging' => [
                'label' => 'Recognised',
                'base_amount' => 3000,
                'description' => 'Historical Recognised package (pre-Standard Profile). Prices are unchanged. Customer-visible photos are capped at three and video links are not accepted.',
                'photo_slots' => 3,
                'includes_video_link' => false,
            ],
            'accomplished' => [
                'label' => 'Acclaimed',
                // Historical amount from PR base f8eef32 (pre-Standard Profile).
                'base_amount' => 6000,
                'description' => 'Historical Acclaimed package (pre-Standard Profile). Prices are unchanged. Customer-visible photos are capped at three and video links are not accepted.',
                'photo_slots' => 3,
                'includes_video_link' => false,
            ],
            'distinguished' => [
                'label' => 'Distinguished',
                // Historical amount from PR base f8eef32 (pre-Standard Profile).
                'base_amount' => 9000,
                'description' => 'Historical Distinguished package (pre-Standard Profile). New Standard Profile apps use standard_profile pricing via pricing_generation. Prices are unchanged. Customer-visible photos are capped at three and video links are not accepted.',
                'includes_video_link' => false,
                'photo_slots' => 3,
            ],
        ],
        // Seller/legal fields for GST tax invoices. Leave blank until registration is confirmed.
        // Do not invent GSTIN or legal entity details.
        'billing' => [
            'legal_name' => env('JANNAYAKS_BILLING_LEGAL_NAME', ''),
            'gstin' => env('JANNAYAKS_BILLING_GSTIN', ''),
            'address' => env('JANNAYAKS_BILLING_ADDRESS', ''),
            'state' => env('JANNAYAKS_BILLING_STATE', ''),
            'place_of_supply' => env('JANNAYAKS_BILLING_PLACE_OF_SUPPLY', ''),
            'support_email' => env('JANNAYAKS_BILLING_SUPPORT_EMAIL', ''),
            // Document delivery: emails settlement documents after trusted payment
            // confirmation. Prefixes stay configurable without changing existing
            // issued document numbers.
            'document_emails' => env('JANNAYAKS_DOCUMENT_EMAILS', true),
            'receipt_prefix' => env('JANNAYAKS_RECEIPT_PREFIX', 'JNK-RCPT-'),
            'invoice_prefix' => env('JANNAYAKS_INVOICE_PREFIX', 'JNK-INV-'),
            'credit_note_prefix' => env('JANNAYAKS_CREDIT_NOTE_PREFIX', 'JNK-CN-'),
        ],
        'in_memoriam' => [
            'label' => 'In Memoriam (3 years hosting)',
            // ₹24,000 + GST (exclusive) per the confirmed commercial model.
            'base_amount' => 24000,
            'gst_inclusive' => false,
            'hosting_years' => 3,
            'photo_slots' => (int) env('JANNAYAKS_IN_MEMORIAM_PHOTO_SLOTS', 20),
            'contact_email' => env(
                'JANNAYAKS_IN_MEMORIAM_CONTACT_EMAIL',
                env('JANNAYAKS_BILLING_SUPPORT_EMAIL', 'hello@jannayaks.in')
            ),
        ],
        'membership' => [
            'label' => 'Annual Membership',
            'cycle_years' => 1,
        ],
        'renewal' => [
            'label' => 'Annual renewal',
            'base_amount' => 1500,
            'gst_inclusive' => true,
            'description' => 'Annual renewal of publication and hosting — one GST-inclusive price of ₹1,500 (India).',
        ],
        /*
        | Display-only international reference prices. The gateway is INR-only;
        | these amounts never enter payment calculation or checkout.
        */
        'international' => [
            'profile_usd' => 50,
            'renewal_usd' => 15,
        ],
        'revision' => [
            'label' => 'Substantial profile rewriting',
            'base_amount' => 3000,
            'description' => 'Substantial rewriting is assessed individually and quoted before work begins. A maintenance request does not collect this payment. Typographical and factual corrections are free.',
        ],
    ],

    /*
    | SEO-1: shared social/share metadata defaults. The temporary share image is
    | the approved square logo; swap 'share_image' for the branded 1200x630
    | artwork later without touching the metadata architecture.
    */
    /*
    | SEO-1: shared social/share metadata defaults. The share image is the
    | approved full logo (JN orbital emblem + wordmark + tagline).
    */
    'seo' => [
        'site_name' => 'JanNayaks',
        'share_image' => 'branding/jannayaks-logo-lives-that-inspire.png',
        'twitter_card' => 'summary',
    ],

    'refund' => [
        // Working assumption only — reconfirm before production. Not an immutable business rule.
        'before_publication_percent' => (int) env('JANNAYAKS_REFUND_BEFORE_PUBLICATION_PERCENT', 60),
        'refundable_statuses' => ['pending', 'success'],
    ],

    'renewal' => [
        // Provisional reminder offsets — final schedule/copy undecided (P15).
        'reminder_days_before' => [60, 30, 7],
        'reminder_days_after' => [1, 30, 60],
        'retention_days_after_expiry' => 365,
    ],

    /*
    | Membership lifecycle (Phase 15).
    | Business calendar days use membership_lifecycle.business_timezone (default Asia/Kolkata).
    | This does NOT change config('app.timezone') / UTC used elsewhere (payments, timestamps).
    | Grace: profile stays public for N calendar days after ends_on.
    | Deactivation eligible when today > ends_on + grace_period_days.
    | Retention: ends_on + retention_years (not the deactivation timestamp). Post-retention undecided.
    | Reminder day offsets are provisional configuration only.
    */
    'membership_lifecycle' => [
        'business_timezone' => env('MEMBERSHIP_BUSINESS_TIMEZONE', 'Asia/Kolkata'),
        'grace_period_days' => (int) env('MEMBERSHIP_GRACE_PERIOD_DAYS', 3),
        'retention_years' => (int) env('MEMBERSHIP_RETENTION_YEARS', 1),
        // Provisional defaults — override in tests / env as needed; not finalized product schedule.
        'reminder_days_before_expiry' => [60, 30, 7],
        'reminder_days_after_expiry' => [1],
        'scheduler' => [
            // Application-side schedule. Production still needs external cron for `php artisan schedule:run`.
            'daily_at' => env('MEMBERSHIP_LIFECYCLE_DAILY_AT', '01:15'),
        ],
    ],

    'slug' => [
        // Reserved against collision with application/system routes (inspect routes/web.php + Filament).
        // Admin-manageable extras live in reserved_slugs; this list is the system baseline.
        'reserved' => [
            'admin',
            'api',
            'apply',
            'about',
            'auth',
            'billing',
            'browse',
            'consent',
            'contact',
            'dashboard',
            'demo-profiles',
            'disclaimer',
            'faq-charges',
            'filament',
            'gallery',
            'grievance',
            'home',
            'in-memoriam',
            'invoice',
            'livewire',
            'login',
            'logout',
            'membership',
            'p',
            'payment',
            'payments',
            'privacy',
            'profile',
            'profiles',
            'receipt',
            'refund-policy',
            'register',
            'renewal',
            'search',
            'staff',
            'storage',
            'terms',
            'up',
            'user',
            'users',
            'applications',
            'application',
        ],
        // 0 = never auto-expire. Historical /{slug} redirects remain indefinite.
        // A non-null expires_at may still be set manually for legal/security disablement.
        'redirect_expiry_days' => 0,
        'default_patterns' => ['simple', 'name_place', 'name_family', 'custom_handle'],
    ],

    'contact' => [
        'public_email' => env('JANNAYAKS_PUBLIC_EMAIL', 'hello@jannayaks.in'),
        'public_phone' => env('JANNAYAKS_PUBLIC_PHONE', '94 95 94 93 99'),
        'public_phone_tel' => env('JANNAYAKS_PUBLIC_PHONE_TEL', '+919495949399'),
        // Weekly contact-numbers export recipient (temporary programme).
        // CONFIDENTIAL destination: must be an explicitly configured,
        // owner-approved administrative mailbox. When unset, the export
        // command fails safely without sending or deleting anything.
        'phone_export_recipient' => env('JANNAYAKS_PHONE_EXPORT_RECIPIENT'),
        'legal_address' => env('JANNAYAKS_LEGAL_ADDRESS', 'MP 3/532A, PIN 695573'),
        // Shown on every legal page ("Last updated"). Update when the legal
        // text is meaningfully revised.
        'legal_updated' => env('JANNAYAKS_LEGAL_UPDATED', '26 October 2026'),
    ],

    'geography' => [
        'current_state_name' => 'Keralam',
        'current_country_code' => 'IN',
        'current_country_name' => 'India',
    ],

    'ai' => [
        // Select exactly one editorial provider for the complete English + Malayalam run.
        // Claude is the production primary; set to "gpt" in Railway for manual fallback.
        // No automatic mid-run provider switching or mixed-provider drafts.
        'provider' => env('JANNAYAKS_AI_PROVIDER', 'claude'), // claude | gpt | fake
        'malayalam_pipeline_enabled' => (bool) env('JANNAYAKS_AI_MALAYALAM_ENABLED', true),
        'anthropic' => [
            'api_key' => env('ANTHROPIC_API_KEY', ''),
            'model' => env('JANNAYAKS_ANTHROPIC_MODEL', 'claude-sonnet-5-5'),
            'endpoint' => env('JANNAYAKS_ANTHROPIC_ENDPOINT', 'https://api.anthropic.com/v1/messages'),
            'timeout_seconds' => (int) env('JANNAYAKS_ANTHROPIC_TIMEOUT', 240),
            'max_tokens' => (int) env('JANNAYAKS_ANTHROPIC_MAX_TOKENS', 8000),
        ],
        'openai' => [
            'api_key' => env('OPENAI_API_KEY', ''),
            'model' => env('JANNAYAKS_OPENAI_MODEL', 'gpt-6-luna'),
            'endpoint' => env('JANNAYAKS_OPENAI_ENDPOINT', 'https://api.openai.com/v1/chat/completions'),
            'timeout_seconds' => (int) env('JANNAYAKS_OPENAI_TIMEOUT', 60),
        ],
        'editorial' => [
            // Two included pre-publication revision rounds are part of initial prep (P11). Not paid.
            'included_prepublication_revision_rounds' => 2,
            // Substantial rewriting is assessed individually and quoted before work begins. A maintenance request does not collect it.
        ],
        /*
    | Photograph-placement recommendations (Phase 3). Invoked only through
    | the explicit Filament administrator action. Shares the OpenAI
    | credentials/model config; a recommendation for unchanged photographs
    | and editorial content is reused from the recorded run instead of
    | re-analysing. The AI recommends; administrators decide.
    */
    'photo_placement' => [
        'provider' => env('JANNAYAKS_AI_PLACEMENT_PROVIDER', 'fake'), // fake | openai
    ],

    'image_enhancement' => [
            // SUSPENDED — AI photo enhancement does not run. When the resolved
            // value is not explicitly true: no candidate is created, no job is
            // dispatched, uploads/approval/publication are completely
            // unaffected. To re-enable after an output-quality review, set
            // JANNAYAKS_AI_ENHANCEMENT_ENABLED=true explicitly.
            // IMPORTANT: an unset env value now resolves to SUSPENDED (false).
            // The former behaviour — unset follows payments.testing_mode — has
            // been deliberately severed so that enabling payments testing mode
            // can never activate AI photo enhancement.
            'enabled' => env('JANNAYAKS_AI_ENHANCEMENT_ENABLED'),
            // Independent from the editorial provider selection.
            'provider' => env('JANNAYAKS_AI_IMAGE_PROVIDER', 'fake'), // fake | openai
            'max_retries' => (int) env('JANNAYAKS_AI_ENHANCEMENT_MAX_RETRIES', 3),
            'openai' => [
                // Shares the existing OpenAI secret convention but nothing else.
                'api_key' => env('OPENAI_API_KEY', ''),
                'model' => env('JANNAYAKS_AI_IMAGE_MODEL', 'gpt-image-2.6-sunburst'),
                'endpoint' => env('JANNAYAKS_AI_IMAGE_ENDPOINT', 'https://api.openai.com/v1/images/edits'),
                'timeout_seconds' => (int) env('JANNAYAKS_AI_IMAGE_TIMEOUT', 180),
                'size' => env('JANNAYAKS_AI_IMAGE_SIZE', '1024x1024'),
            ],
            // Master enhancement direction. Identity preservation is absolute.
            'prompt' => <<<'PROMPT'
Create a natural, dignified professional portrait suitable for the Jannayaks public profile. Preserve the person's identity, facial structure, approximate real age, natural skin tone, distinctive features and hairstyle. Use soft natural daylight, realistic skin texture and an approachable, confident expression with a subtle natural smile — but if the person's natural expression is serious, preserve that seriousness instead of forcing a smile. Use an eye-level camera position and a slight three-quarter angle where appropriate. Frame as a head-and-shoulders or upper-torso portrait with comfortable space around the head. Use a realistic, softly blurred community, outdoor, workplace or culturally appropriate background that provides context without distracting from the person. Clothing should be simple, respectable, age-appropriate and culturally plausible. The result should look like an excellent real photograph rather than an AI fashion portrait, corporate headshot or political publicity image.

Absolute rule: for real people, enhance the photograph, don't reinvent the person. The output must remain recognisably the same person.

Strictly avoid: changing facial structure or apparent identity; changing approximate age; skin whitening; excessive skin smoothing or removing normal wrinkles; changing body shape; changing hairstyle unnecessarily; inventing a different person; glamour or fashion treatment; corporate executive styling; political publicity styling; dramatic or artificial cinematic lighting; exaggerated smiles or power poses; political symbols; text, logos, badges, borders or tier labels.

Allowed: exposure, lighting, sharpness, noise reduction, colour balance, natural skin rendering, background distraction reduction, composition, minor photographic imperfections, professional finishing.
PROMPT,
        ],
    ],

    'security' => [
        'test_bypass_role' => 'admin',

        /*
        | Published Profile Integrity Monitor (Wave 2C, REPORT-ONLY).
        | mode: only "report" exists in this wave — the watchdog records
        | incidents and NEVER suspends or modifies content. Enforce mode is a
        | separate future wave after burn-in.
        | deep_verify_percent: share of published primary photos receiving a
        | full streamed SHA-256 verification each run (others get a cheap
        | size/HEAD check). Default 100 is correct at pre-launch scale
        | (currently a handful of photos); lower it (e.g. 10) as the corpus
        | grows — the rotation is deterministic per profile per day.
        |
        | A published profile with no snapshot is reported as missing_snapshot;
        | the scheduled scan never adopts the live page as a baseline. Operators
        | establish a first baseline with:
        |   php artisan jannayaks:verify-profile-integrity --profile=ID --establish-baseline
        | after reviewing the live public page. Existing snapshots are never
        | overwritten by that flag. Legitimate publish/approval paths still call
        | ProfileIntegrityService::refreshSnapshot() as before.
        |
        | Founder alert email (report-only). Sent when a run creates new
        | integrity_incidents (row.run_id = this run) or raises the mass-mismatch
        | threshold. Healthy runs and re-detections of unchanged open incidents
        | alone do not email. Delivery failure is logged; the scan still succeeds.
        */
        'integrity' => [
            // 'report' records incidents only (Wave 2C behaviour, 4-hour
            // watchdog). 'enforce' additionally suspends public visibility and
            // mails the security administrator on CONFIRMED tampering
            // (Wave 3: event-driven checks + 5-minute content cycle + 15-minute
            // photo cycle). Scan errors never suspend in either mode.
            'mode' => env('JANNAYAKS_INTEGRITY_MODE', 'report'),
            'deep_verify_percent' => (int) env('JANNAYAKS_INTEGRITY_DEEP_PERCENT', 100),
            'alert_recipient' => env(
                'JANNAYAKS_INTEGRITY_ALERT_RECIPIENT',
                'mathew.perangatt@gmail.com',
            ),

            /*
            | Dedicated HMAC secret for integrity evidence (snapshots and
            | incidents). Deliberately independent of APP_KEY. When empty,
            | evidence signing is inactive and legacy unsigned rows remain
            | valid; once set, new/refreshed snapshots are signed and a
            | present-but-invalid signature is itself a tampering incident.
            */
            'hmac_secret' => env('JANNAYAKS_INTEGRITY_HMAC_SECRET', ''),

            /*
            | Published-profile administration boundary. The
            | security_admin role holds exclusive authority over published
            | profile content, photo replacements, correction approvals,
            | integrity incidents and visibility restoration.
            | allow_legacy_admin: transitional switch — while true, the
            | original admin role retains published-profile editing rights
            | until the Security Administrator account is provisioned and
            | verified. Flip to false to enforce strict separation.
            */
            'published_profile_admin' => [
                'email' => env('JANNAYAKS_PUBLISHED_PROFILE_ADMIN_EMAIL', ''),
                'allow_legacy_admin' => env('JANNAYAKS_ALLOW_LEGACY_ADMIN_PROFILE_EDITS', true),
                // Emergency recovery of the security_admin account (console
                // command) requires this key in addition to shell access. It
                // must be 32+ characters and is never used by the web app.
                'recovery_key' => env('JANNAYAKS_SECURITY_RECOVERY_KEY', ''),
            ],

            /*
            | Image-content moderation SCREENING for member-submitted photograph
            | replacements via the OpenAI moderation endpoint (omni-moderation-latest
            | — free of charge; reuses the already-configured OPENAI_API_KEY).
            | IMPORTANT: this is a screening aid, NOT a guarantee — automated
            | moderation can miss manipulated or AI-generated content. Every
            | replacement photograph requires explicit Security Administrator
            | approval regardless of the verdict; flagged or uncertain verdicts
            | additionally require confirmed manual examination. Suspected
            | illegal material follows ordinary legal escalation procedures.
            */
            'photo_moderation' => [
                'enabled' => env('JANNAYAKS_PHOTO_MODERATION_ENABLED', true),
                'endpoint' => env('JANNAYAKS_PHOTO_MODERATION_ENDPOINT', 'https://api.openai.com/v1/moderations'),
                'model' => env('JANNAYAKS_PHOTO_MODERATION_MODEL', 'omni-moderation-latest'),
                'timeout_seconds' => (int) env('JANNAYAKS_PHOTO_MODERATION_TIMEOUT', 30),

                /*
                | Independent integrity-evidence anchor (owner-approved): a
                | daily email with the signed-evidence digest — profile IDs,
                | snapshot hashes and signatures ONLY. No profile content,
                | names, emails or secrets. Sent out-of-band so an attacker
                | with database access cannot rewrite the owner's record.
                */
                'evidence_anchor_recipient' => env('JANNAYAKS_INTEGRITY_EVIDENCE_ANCHOR_EMAIL', ''),
            ],
        ],

        /*
        | HTTP response security headers (app/Http/Middleware/SetSecurityHeaders.php).
        | The CSP below is derived from the resources the application actually loads:
        | self-hosted assets, Google Fonts stylesheets + gstatic font files, the
        | Google Translate widget on public pages, and (when configured) GA4 gtag
        | hosts (see docs/security-headers-csp.md).
        | 'unsafe-eval' is deliberately absent from the member policy; the admin
        | policy adds it because Filament's Alpine build evaluates expressions via
        | the Function constructor, which an enforced CSP blocks without it.
        | MSG91/OTP hosts were removed along with the OTP authentication retirement.
        */
        'headers' => [
            // Enforced by default with the member-safe policy; set to false to
            // fall back to Report-Only while debugging a violation report.
            'csp_enforce' => env('JANNAYAKS_CSP_ENFORCE', true),
            'csp' => implode('; ', [
                "default-src 'self'",
                "base-uri 'self'",
                "object-src 'none'",
                "frame-ancestors 'none'",
                "form-action 'self'",
                // Google Translate (public pages): translate-pa serves the translation
                // script + translateHtml requests; gstatic/google hosts style and
                // decorate Google's "Translated into…" bar. GA4 collect/pixel hosts
                // are listed only as the minimum needed for gtag.js when enabled.
                "img-src 'self' data: https://fonts.gstatic.com https://www.gstatic.com https://www.google.com https://translate.googleapis.com https://translate.google.com https://www.googletagmanager.com https://www.google-analytics.com",
                "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://www.gstatic.com",
                "font-src 'self' https://fonts.gstatic.com",
                // Cloudflare Web Insights beacon (B07): the Cloudflare edge injects
                // beacon.min.js into every proxied HTML page; without these hosts
                // the browser console shows a blocked-script error on every page.
                // challenges.cloudflare.com is required by the Cloudflare Turnstile
                // widget on the Online Interview submission page: api.js is loaded
                // from it, the widget iframe is served from it, and the widget
                // fetches to it. Without it the widget silently never renders and
                // every submission fails verification (see docs/security-headers-csp.md).
                "script-src 'self' 'unsafe-inline' https://translate.google.com https://translate.googleapis.com https://translate-pa.googleapis.com https://www.googletagmanager.com https://static.cloudflareinsights.com https://challenges.cloudflare.com",
                "connect-src 'self' https://translate.googleapis.com https://translate-pa.googleapis.com https://www.google-analytics.com https://analytics.google.com https://region1.google-analytics.com https://www.googletagmanager.com https://cloudflareinsights.com https://challenges.cloudflare.com",
                'frame-src https://translate.googleapis.com https://challenges.cloudflare.com',
            ]),
            // Filament admin panel (Livewire + Alpine): script-src gains
            // 'unsafe-eval', which Alpine's expression evaluation requires under
            // an enforced CSP. The admin panel does not load Google Translate, so
            // it keeps the original, narrower Translate allowances.
            'csp_admin' => implode('; ', [
                "default-src 'self'",
                "base-uri 'self'",
                "object-src 'none'",
                "frame-ancestors 'none'",
                "form-action 'self'",
                "img-src 'self' data:",
                "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
                "font-src 'self' https://fonts.gstatic.com",
                // The Cloudflare edge injects the Web Insights beacon into the
                // admin login page as well (same proxied host), so it needs the
                // same two hosts (B07).
                "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://translate.google.com https://translate.googleapis.com https://static.cloudflareinsights.com",
                "connect-src 'self' https://translate.googleapis.com https://cloudflareinsights.com",
                'frame-src https://translate.googleapis.com',
            ]),
        ],
    ],

    /*
    | Profile media (Phase 14). Public photographs vs private source materials stay separate.
    | MEDIA_PUBLIC_DISK defaults to local "public" for development/tests; set to "r2" in production.
    | Member uploads are always pending_review until editorial staff approve them.
    | Uploads are resized/compressed server-side; originals are never stored on the media disk.
    */
    'media' => [
        'public_disk' => env('MEDIA_PUBLIC_DISK', 'public'),
        'object_prefix' => 'profile-media',
        'max_upload_kb' => (int) env('MEDIA_MAX_UPLOAD_KB', 5120),
        'allowed_mime_types' => [
            'image/jpeg',
            'image/png',
            'image/webp',
        ],
        'allowed_extensions' => ['jpg', 'jpeg', 'png', 'webp'],
        'forbidden_extensions' => [
            'php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8',
            'exe', 'bat', 'cmd', 'com', 'dll', 'so', 'sh', 'bash',
            'js', 'mjs', 'html', 'htm', 'shtml', 'svg', 'svgz', 'xml',
            'mp4', 'webm', 'mov', 'avi', 'mkv', 'm4v', 'mpeg', 'mpg',
        ],
        /*
        | Optimization for premium editorial portraits on web:
        | 1600px longest edge is high enough for hero/portrait display on retina
        | screens while cutting multi‑megabyte phone originals substantially.
        | Stored output is always JPEG at the configured quality.
        */
        'optimization' => [
            'max_edge_px' => (int) env('MEDIA_MAX_EDGE_PX', 1600),
            'jpeg_quality' => (int) env('MEDIA_JPEG_QUALITY', 82),
            // M-05: input bounds enforced BEFORE any image decoding. GD
            // allocates memory from pixel dimensions (not file size), so a
            // small compressed file can declare enormous dimensions. Values
            // sized to a conservative per-request PHP memory budget (~128 MB:
            // the compiled-in web SAPI default, inferred from the container's
            // absent php.ini — NOT directly measured; the CLI SAPI reports
            // unlimited). A 14 MP decode peaks ≈100 MB including Laravel
            // baseline. Header-only reads (getimagesize /
            // getimagesizefromstring) enforce these.
            'max_input_edge_px' => (int) env('MEDIA_MAX_INPUT_EDGE_PX', 12000),
            'max_input_pixels' => (int) env('MEDIA_MAX_INPUT_PIXELS', 14000000),
        ],
        'video_links' => [
            // Technical abuse ceiling — not a product-tier entitlement.
            'max_per_profile' => (int) env('MEDIA_VIDEO_LINKS_MAX_PER_PROFILE', 10),
        ],
    ],

    /*
    | Scheduled capture recovery for payment attempts whose webhook retries
    | may have stopped. Intervals are fixed: 30 minutes, then 2h, 6h, 12h,
    | 24h, then one check a day for seven days (12 checks). The scheduler
    | command performs no gateway calls when Razorpay is disabled.
    */
    'payment_reconciliation' => [
        'batch_size' => 20,
        'minimum_age_minutes' => 30,
        'max_checks' => 12,
        'staff_minimum_seconds' => 120,
        'max_payments_per_link' => 5,
        // Failed/cancelled/expired attempts older than this are not auto-polled.
        'terminal_recovery_max_age_days' => 14,
    ],
];
