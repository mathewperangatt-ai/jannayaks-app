<?php

namespace App\Http\Controllers;

use App\Models\Profile;
use App\Services\ProfileQrCodeService;
use App\Services\ProfileUrlService;
use App\Services\PublicProfilePresentationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use InvalidArgumentException;

class PublicProfileUrlController extends Controller
{
    public function __construct(
        private ProfileUrlService $profileUrls,
        private PublicProfilePresentationService $presentation,
        private ProfileQrCodeService $qrCodes,
    ) {}

    /**
     * Resolve /{slug}: redirect historical URLs; render published profiles only.
     */
    public function show(Request $request, string $slug): View|RedirectResponse|Response
    {
        return $this->resolve($request, $slug, canonical: true);
    }

    /**
     * Legacy /p/{slug} always redirects to the canonical /{slug} when public.
     */
    public function legacyShow(Request $request, string $slug): RedirectResponse|Response
    {
        $resolved = $this->resolve($request, $slug, canonical: false);
        if ($resolved instanceof RedirectResponse || $resolved instanceof Response) {
            return $resolved;
        }

        abort(404);
    }

    private function resolve(Request $request, string $slug, bool $canonical): View|RedirectResponse|Response
    {
        $normalized = strtolower(trim($slug));
        if ($normalized === '' || str_contains($slug, '/') || str_contains($slug, '\\') || str_contains($slug, '..')) {
            abort(404);
        }

        $profile = Profile::query()
            ->whereRaw('LOWER(slug) = ?', [$normalized])
            ->first();

        if ($profile) {
            if (! $canonical) {
                return $this->redirectToCanonical($request, $profile);
            }

            return $this->renderOrHide($request, $profile);
        }

        $redirect = $this->profileUrls->findActiveRedirect($normalized);
        if ($redirect === null) {
            abort(404);
        }

        // Only living-profile redirects resolve; historical memorial redirect
        // rows (separate memorial product discontinued) are not followed.
        if ($redirect->redirectable_type !== Profile::class) {
            abort(404);
        }

        $target = $redirect->redirectable;
        if (! $target instanceof Profile) {
            abort(404);
        }

        if ((int) $redirect->redirectable_id !== (int) $target->id) {
            abort(404);
        }

        if (! filled($target->slug)) {
            abort(404);
        }

        if (! $this->profileUrls->isPubliclyVisible($target)) {
            abort(404);
        }

        return redirect()->route('profiles.public', [
            'slug' => $target->slug,
            'lang' => $request->query('lang'),
        ], 301);
    }

    private function redirectToCanonical(Request $request, Profile $profile): RedirectResponse|Response
    {
        if (! $this->profileUrls->isPubliclyVisible($profile)) {
            abort(404);
        }

        if (! filled($profile->slug)) {
            abort(404);
        }

        return redirect()->route('profiles.public', [
            'slug' => $profile->slug,
            'lang' => $request->query('lang'),
        ], 301);
    }

    /**
     * Public QR card for a published profile (standard, automatic feature).
     * Encodes only the canonical public URL; unpublished or unknown slugs
     * are indistinguishable 404s, exactly like the profile page itself.
     * `?download=1` serves the same approved card as a file download.
     */
    public function qr(Request $request, string $slug): Response
    {
        $normalized = strtolower(trim($slug));
        if ($normalized === '' || str_contains($slug, '/') || str_contains($slug, '\\') || str_contains($slug, '..')) {
            abort(404);
        }

        $profile = Profile::query()
            ->whereRaw('LOWER(slug) = ?', [$normalized])
            ->first();

        if (! $profile instanceof Profile
            || ! $this->profileUrls->isPubliclyVisible($profile)
            || ! filled($profile->slug)) {
            abort(404);
        }

        try {
            $png = $this->qrCodes->cardPngBytes($profile);
        } catch (InvalidArgumentException) {
            abort(404);
        }

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=3600',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline')
                .'; filename="jannayaks-qr-'.$profile->slug.'.png"',
        ]);
    }

    private function renderOrHide(Request $request, Profile $profile): View|Response
    {
        if (! $this->profileUrls->isPubliclyVisible($profile)) {
            abort(404);
        }

        // Demonstration profiles are owned by the locked internal demo account
        // and open in Malayalam unless a language is requested explicitly.
        $isDemonstration = str_ends_with(strtolower((string) $profile->user?->email), '@jannayaks.internal');
        $lang = (string) $request->query('lang', $isDemonstration ? 'ml' : 'en');
        $data = $this->presentation->present($profile, $lang);
        $data['tierLabel'] = $profile->tierLabel();
        $data['viewerReactions'] = $request->user()
            ? $profile->reactions()->where('user_id', $request->user()->id)->pluck('reaction')->all()
            : [];
        $data['isDemonstration'] = $isDemonstration;

        return response()
            ->view('public.profile', $data)
            ->header('Cache-Control', $request->user() ? 'private, max-age=60' : 'public, max-age=60');
    }
}
