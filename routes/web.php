<?php

use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\CustomerProfilePreviewController;
use App\Http\Controllers\CustomerProfilePreviewPhotoController;
use App\Http\Controllers\DemoProfilesController;
use App\Http\Controllers\FaqChargesController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvitationRequestController;
use App\Http\Controllers\MembershipController;
use App\Http\Controllers\OnlineInterviewController;
use App\Http\Controllers\PaymentDocumentController;
use App\Http\Controllers\ProfileConceptController;
use App\Http\Controllers\ProfileEngagementController;
use App\Http\Controllers\ProfileExternalVideoLinkController;
use App\Http\Controllers\ProfileMaintenanceController;
use App\Http\Controllers\ProfileMediaController;
use App\Http\Controllers\ProfileUrlController;
use App\Http\Controllers\PublicGalleryController;
use App\Http\Controllers\PublicProfileMediaController;
use App\Http\Controllers\PublicProfileUrlController;
use App\Http\Controllers\PublicSearchController;
use App\Http\Controllers\RazorpayCallbackController;
use App\Http\Controllers\RazorpayWebhookController;
use App\Http\Controllers\RecommendationController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\Staff\ProfileMediaPreviewController;
use App\Http\Controllers\Staff\StaffProfilePresentationPreviewController;
use App\Http\Controllers\Staff\SourceMaterialDownloadController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/faq-charges', FaqChargesController::class)->name('faq-charges');
Route::view('/privacy', 'legal.privacy')->name('legal.privacy');
Route::view('/terms', 'legal.terms')->name('legal.terms');
Route::view('/refund-policy', 'legal.refund')->name('legal.refund');
Route::view('/grievance', 'legal.grievance')->name('legal.grievance');
Route::view('/disclaimer', 'legal.disclaimer')->name('legal.disclaimer');

// Isolated design exploration only — not a production surface, no data reads.
// Compare visually against the live profile design; remove with the controller + view.
Route::get('/profile-concept', ProfileConceptController::class)->name('profile-concept');

Route::get('/gallery', [PublicGalleryController::class, 'index'])->name('gallery.index');
Route::get('/demo-profiles', DemoProfilesController::class)->name('demo-profiles.index');
Route::get('/search', [PublicSearchController::class, 'index'])->name('search.index');

// Recommend Someone You May Know — recommending ANOTHER person (§17).
Route::get('/recommend', [RecommendationController::class, 'show'])->name('recommend.show');

// Request an Invitation — the person THEMSELVES requesting inclusion (§18).
Route::get('/request-invitation', [InvitationRequestController::class, 'show'])->name('invitation-request.show');
Route::post('/request-invitation', [InvitationRequestController::class, 'store'])->middleware('throttle:10,1')->name('invitation-request.store');

// Public profile engagement: Contact box + Like / Applaud (§15–§16).
Route::post('/profiles/{slug}/contact', [ProfileEngagementController::class, 'contact'])
    ->where('slug', '[A-Za-z0-9][A-Za-z0-9.\-]*')
    ->middleware('throttle:20,1')
    ->name('profiles.contact');
Route::post('/profiles/{slug}/react', [ProfileEngagementController::class, 'react'])
    ->where('slug', '[A-Za-z0-9][A-Za-z0-9.\-]*')
    ->middleware(['auth', 'throttle:30,1'])
    ->name('profiles.react');

Route::get('/p/{slug}', [PublicProfileUrlController::class, 'legacyShow'])
    ->where('slug', '[A-Za-z0-9][A-Za-z0-9.\-]*')
    ->name('profiles.public.legacy');

Route::get('/p/{profile}/photo/{media}', [PublicProfileMediaController::class, 'show'])
    ->whereNumber('profile')
    ->whereNumber('media')
    ->name('profiles.public.photo');

Route::middleware('guest')->group(function () {
    // Username + password customer authentication (primary).
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'authenticate'])->middleware('throttle:5,1')->name('login.attempt');

    // Registration.
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('throttle:10,1')->name('register.store');

    // Email-based password reset.
    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:5,1')->name('password.update');

    // Google OAuth — optional convenience login, never required.
    Route::get('/auth/google', [GoogleController::class, 'redirect'])->name('auth.google');
    Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->name('auth.google.callback');
});

Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

/*
| Wave 3 — Security Administrator TOTP enrollment + per-login challenge.
| Authenticated, standalone (outside Filament so the panel middleware can
| redirect here), and strictly limited to the security_admin account.
*/
Route::middleware(['auth'])->prefix('security')->name('security.totp.')->group(function () {
    Route::get('/totp/enroll', [\App\Http\Controllers\Security\SecurityTotpController::class, 'enroll'])->name('enroll');
    Route::post('/totp/enroll/begin', [\App\Http\Controllers\Security\SecurityTotpController::class, 'begin'])->name('begin');
    Route::post('/totp/enroll', [\App\Http\Controllers\Security\SecurityTotpController::class, 'confirm'])->name('confirm');
    Route::get('/totp/challenge', [\App\Http\Controllers\Security\SecurityTotpController::class, 'challenge'])->name('challenge');
    Route::post('/totp/challenge', [\App\Http\Controllers\Security\SecurityTotpController::class, 'verify'])->name('verify');
});

// Staff downloads/previews are non-Filament routes: re-check account status
// (suspension) and verification on every request — a live session must not
// outlive a suspension, mirroring the Filament panel's per-request gate.
Route::middleware(['auth', 'verified.or.mobile'])->prefix('staff')->name('staff.')->group(function () {
    Route::get('/source-materials/{sourceMaterial}/download', SourceMaterialDownloadController::class)
        ->name('source-materials.download');
    Route::get('/profile-media/{media}/preview', ProfileMediaPreviewController::class)
        ->whereNumber('media')
        ->name('profile-media.preview');

    Route::get('/applications/{application}/presentation-preview', StaffProfilePresentationPreviewController::class)
        ->name('applications.presentation-preview');
});

Route::get('/apply', [ApplicationController::class, 'create'])->name('apply');
Route::post('/apply/intent', [ApplicationController::class, 'storeIntent'])->middleware('throttle:20,1')->name('apply.intent');
Route::get('/apply/email-status', [ApplicationController::class, 'emailStatus'])->middleware('throttle:30,1')->name('apply.email-status');

// P2-01 hotfix: email ownership verification for password-based members.
Route::middleware(['auth'])->group(function () {
    Route::get('/email/verify', [\App\Http\Controllers\Auth\EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::post('/email/verification/send', [\App\Http\Controllers\Auth\EmailVerificationController::class, 'send'])
        ->name('verification.send'); // limited in the controller (6/min per account, friendly message)
});
Route::get('/email/verify/{id}/{hash}', [\App\Http\Controllers\Auth\EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');

// P2-01 hotfix: password-gated Google account linking (never silent).
Route::get('/auth/google/link', [\App\Http\Controllers\Auth\GoogleLinkController::class, 'form'])->name('google.link.form');
Route::post('/auth/google/link', [\App\Http\Controllers\Auth\GoogleLinkController::class, 'link'])
    ->middleware('throttle:5,1')->name('google.link');
Route::get('/apply/url-suggestions', [\App\Http\Controllers\ProfileUrlController::class, 'suggest'])->middleware('throttle:30,1')->name('apply.url-suggestions');

Route::middleware(['auth', 'verified.or.mobile'])->group(function () {
    Route::get('/apply/continue', [ApplicationController::class, 'continueFromIntent'])->name('apply.continue');
    Route::post('/applications', [ApplicationController::class, 'store'])
        ->middleware('throttle:application-create')
        ->name('applications.store');

    Route::get('/applications/{application}', [ApplicationController::class, 'showOwn'])->name('applications.show');
    Route::get('/applications/{application}/upload', [ApplicationController::class, 'uploadsShow'])->name('applications.upload.show');
    Route::post('/applications/{application}/upload', [ApplicationController::class, 'uploadMaterial'])
        ->middleware('throttle:source-upload')
        ->name('applications.upload.material');

    Route::get('/applications/{application}/interview', [OnlineInterviewController::class, 'show'])->name('online-interview.show');
    Route::match(['put', 'patch', 'post'], '/applications/{application}/interview/save', [OnlineInterviewController::class, 'save'])
        ->middleware('throttle:interview-save')
        ->name('online-interview.save');
    Route::post('/applications/{application}/interview/submit', [OnlineInterviewController::class, 'submit'])
        ->middleware('throttle:interview-submit')
        ->name('online-interview.submit');

    Route::get('/applications/{application}/payment', [ApplicationController::class, 'showPayment'])->name('applications.payment');
    Route::post('/applications/{application}/payment/initiate', [ApplicationController::class, 'initiatePayment'])
        ->middleware('throttle:payment-initiate')
        ->name('applications.payment.initiate');

    Route::get('/applications/{application}/preview', [CustomerProfilePreviewController::class, 'show'])->name('applications.preview');
    Route::get('/applications/{application}/preview/photos/{media}', [CustomerProfilePreviewPhotoController::class, 'show'])
        ->whereNumber('media')
        ->name('applications.preview.photo');
    Route::post('/applications/{application}/preview/revision', [CustomerProfilePreviewController::class, 'requestRevision'])
        ->middleware('throttle:10,1')
        ->name('applications.preview.revision');
    Route::post('/applications/{application}/preview/approve', [CustomerProfilePreviewController::class, 'approve'])
        ->middleware('throttle:10,1')
        ->name('applications.preview.approve');

    // Post-publication profile maintenance (published profiles only).
    Route::get('/applications/{application}/maintenance', [ProfileMaintenanceController::class, 'show'])
        ->name('applications.maintenance.show');
    Route::post('/applications/{application}/maintenance', [ProfileMaintenanceController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('applications.maintenance.store');
    Route::post('/applications/{application}/maintenance/approve', [ProfileMaintenanceController::class, 'approve'])
        ->middleware('throttle:10,1')
        ->name('applications.maintenance.approve');
    Route::post('/applications/{application}/maintenance/correction', [ProfileMaintenanceController::class, 'correction'])
        ->middleware('throttle:10,1')
        ->name('applications.maintenance.correction');
    Route::post('/applications/{application}/maintenance/photo-replacement', [ProfileMaintenanceController::class, 'submitPhotoReplacement'])
        ->middleware('throttle:6,1')
        ->name('applications.maintenance.photo_replacement');

    Route::get('/applications/{application}/profile-url', [ProfileUrlController::class, 'show'])
        ->name('applications.profile-url');
    Route::post('/applications/{application}/profile-url', [ProfileUrlController::class, 'update'])
        ->middleware('throttle:20,1')
        ->name('applications.profile-url.update');
    Route::get('/applications/{application}/profile-url/availability', [ProfileUrlController::class, 'availability'])
        ->middleware('throttle:30,1')
        ->name('applications.profile-url.availability');
    Route::get('/applications/{application}/profile-qr', [ProfileUrlController::class, 'qr'])
        ->middleware('throttle:30,1')
        ->name('applications.profile-qr');

    Route::get('/applications/{application}/media', [ProfileMediaController::class, 'show'])
        ->name('applications.media');
    Route::post('/applications/{application}/media', [ProfileMediaController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('applications.media.store');
    Route::post('/applications/{application}/media/{media}/primary', [ProfileMediaController::class, 'setPrimary'])
        ->middleware('throttle:30,1')
        ->whereNumber('media')
        ->name('applications.media.primary');
    Route::delete('/applications/{application}/media/{media}', [ProfileMediaController::class, 'destroy'])
        ->middleware('throttle:30,1')
        ->whereNumber('media')
        ->name('applications.media.destroy');
    Route::post('/applications/{application}/media/video-links', [ProfileExternalVideoLinkController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('applications.media.video.store');

    Route::get('/payments/{payment}/receipt', [PaymentDocumentController::class, 'receipt'])->name('payments.receipt');
    Route::get('/payments/{payment}/tax-invoice', [PaymentDocumentController::class, 'taxInvoice'])->name('payments.tax-invoice');
    Route::get('/payments/{payment}/credit-note', [PaymentDocumentController::class, 'creditNote'])->name('payments.credit-note');
    Route::get('/payments/{payment}/documents/{kind}', [PaymentDocumentController::class, 'pdfDownload'])
        ->where('kind', 'receipt|tax-invoice|credit-note')
        ->name('payments.document.pdf');

    Route::get('/profiles/{profile}/membership', [MembershipController::class, 'show'])
        ->name('membership.show');
    Route::post('/profiles/{profile}/membership/renew', [MembershipController::class, 'renew'])
        ->middleware('throttle:10,1')
        ->name('membership.renew');
});

Route::get('/payments/razorpay/callback', [RazorpayCallbackController::class, 'show'])->name('payments.razorpay.callback');

// Finance administration: document downloads and document-email resend.
Route::middleware(['auth'])->group(function () {
    Route::get('/admin/payments/{payment}/documents/{kind}', [PaymentDocumentController::class, 'adminPdfDownload'])
        ->where('kind', 'receipt|tax-invoice|credit-note')
        ->name('admin.payments.document.pdf');
    Route::post('/admin/payments/{payment}/documents/resend', [PaymentDocumentController::class, 'adminResendDocuments'])
        ->middleware('throttle:10,1')
        ->name('admin.payments.documents.resend');
});

Route::middleware(['throttle:30,1'])->group(function () {
    Route::post('/payments/razorpay/webhook', [RazorpayWebhookController::class, 'handle'])->name('payments.razorpay.webhook');
});

// SEO-3: dynamic XML sitemap (must precede the /{slug} catch-all).
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap.xml');

// Public QR card (standard feature of every published profile; encodes only
// the canonical public URL and serves the approved card specimen).
Route::get('/{slug}/qr', [PublicProfileUrlController::class, 'qr'])
    ->where('slug', '[A-Za-z0-9][A-Za-z0-9.\-]*')
    ->name('profiles.public.qr')
    ->middleware('throttle:60,1');

Route::get('/{slug}', [PublicProfileUrlController::class, 'show'])
    ->where('slug', '[A-Za-z0-9][A-Za-z0-9.\-]*')
    ->name('profiles.public');
