<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Global security response headers.
 *
 * - CSP is ENFORCED by default. The member policy covers everything the
 *   public/member pages actually load (self-hosted assets, Google Fonts, the
 *   homepage Google Translate widget, pervasive inline scripts/styles via
 *   'unsafe-inline'). The Filament admin panel gets a dedicated policy that
 *   additionally allows 'unsafe-eval' because Alpine evaluates expressions
 *   through the Function constructor. Set JANNAYAKS_CSP_ENFORCE=false to fall
 *   back to Report-Only while investigating a violation — see
 *   docs/security-headers-csp.md.
 * - X-Powered-By is removed at the application layer because expose_php is a
 *   PHP_INI_SYSTEM setting that cannot be changed at runtime.
 * - COOP is same-origin: Google sign-in is a top-level Socialite redirect
 *   (not a popup), and external links already use rel=noopener.
 * - CORP is same-origin by default (photographs are not generally hotlinkable
 *   from third-party origins; R2 is never exposed). A narrow carve-out may set
 *   Cross-Origin-Resource-Policy: cross-origin on the public photo stream for
 *   IconsHerald-hosted, publicly visible profiles only — see
 *   PublicProfileMediaController. This middleware preserves that value when
 *   already set to cross-origin and does not relax CORP globally.
 */
class SetSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        header_remove('X-Powered-By');

        // Security-closeout-1 (Workstream A): a 403 on the admin/staff
        // surface is a denied access attempt, whether produced by a policy
        // exception, abort() or a direct response. Filament answers panel
        // denials with a plain 403 response, so the record is taken here at
        // the response level — the one point every denial passes through.
        // Member/public-surface 403s are deliberately not recorded.
        if ($response->getStatusCode() === 403
            && ($request->is('admin') || $request->is('admin/*') || $request->is('staff') || $request->is('staff/*'))) {
            \App\Support\SecurityEventLogger::record('security.access_denied', 'blocked', $request->user()?->getAuthIdentifier(), [
                'path' => mb_substr($request->path(), 0, 120),
            ]);
        }

        $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set(
            'Permissions-Policy',
            'camera=(), microphone=(), geolocation=(), usb=(), magnetometer=(), accelerometer=(), gyroscope=(), interest-cohort=()'
        );
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $existingCorp = strtolower((string) $response->headers->get('Cross-Origin-Resource-Policy', ''));
        if ($existingCorp !== 'cross-origin') {
            $response->headers->set('Cross-Origin-Resource-Policy', 'same-origin');
        }

        $csp = $this->policyFor($request);
        if ($csp !== '') {
            if ((bool) config('jannayaks.security.headers.csp_enforce', true)) {
                $response->headers->set('Content-Security-Policy', $csp);
            } else {
                $response->headers->set('Content-Security-Policy-Report-Only', $csp);
            }
        }

        return $response;
    }

    /**
     * Admin pages use the Filament policy (adds 'unsafe-eval' for Alpine);
     * everything else uses the stricter member policy.
     */
    private function policyFor(Request $request): string
    {
        $key = ($request->is('admin') || $request->is('admin/*'))
            ? 'jannayaks.security.headers.csp_admin'
            : 'jannayaks.security.headers.csp';

        return (string) config($key, '');
    }
}
