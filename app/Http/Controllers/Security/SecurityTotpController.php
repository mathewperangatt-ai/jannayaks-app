<?php

namespace App\Http\Controllers\Security;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Security\SecurityTotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * TOTP enrollment and per-login challenge for the Jannayaks Security
 * Administrator. Standalone pages, styled minimally; never reachable by
 * unauthenticated users (auth + the panel middleware chain apply).
 */
class SecurityTotpController extends Controller
{
    public function __construct(private SecurityTotpService $totp) {}

    public function enroll(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isSecurityAdmin(), 403);

        // READ-ONLY: rendering this page never generates, replaces or
        // disables credentials, and never displays an active or pending
        // secret or recovery codes — not even when a replacement or
        // enrollment has already been initiated. Status only: the next
        // action is always an explicit, CSRF-protected POST (begin is
        // password-gated for replacement; confirm completes a pending
        // enrollment). An administrator who lost a pending setup key or
        // recovery codes must begin again to generate fresh ones.
        return view('security.totp-enroll-start', [
            'mode' => $this->totp->needsEnrollment($user) ? 'enroll' : 'replace',
        ]);
    }

    /**
     * Explicitly begin enrollment or replacement. First-time enrollment
     * needs nothing but the session; replacing a working authenticator
     * requires the current password, so a hijacked session alone cannot
     * rotate the account's second factor.
     */
    public function begin(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isSecurityAdmin(), 403);

        $alreadyEnrolled = ! $this->totp->needsEnrollment($user);

        if ($alreadyEnrolled) {
            // Brute-force guard: 5 attempts per minute per account.
            if (RateLimiter::tooManyAttempts($this->beginThrottleKey($request), 5)) {
                throw ValidationException::withMessages([
                    'password' => 'Too many attempts. Wait a minute and try again.',
                ]);
            }

            $password = (string) $request->input('password', '');
            if ($password === '' || ! Hash::check($password, (string) $user->password)) {
                RateLimiter::hit($this->beginThrottleKey($request), 60);

                throw ValidationException::withMessages([
                    'password' => 'The provided password is incorrect.',
                ]);
            }

            RateLimiter::clear($this->beginThrottleKey($request));
        }

        $enrollment = $this->totp->beginEnrollment($user);

        return view('security.totp-enroll', [
            'secret' => $enrollment['secret'],
            'uri' => $enrollment['uri'],
            'recoveryCodes' => $enrollment['recovery_codes'],
            'replacing' => $alreadyEnrolled,
        ]);
    }

    private function beginThrottleKey(Request $request): string
    {
        // Bound to the ACCOUNT, not the session, mirroring the challenge
        // verification throttle.
        return 'security-totp-begin:'.($request->user()?->id ?? $request->ip());
    }

    public function confirm(Request $request): RedirectResponse
    {
        $validated = $request->validate(['code' => ['required', 'string']]);
        $user = $request->user();
        abort_unless($user instanceof User && $user->isSecurityAdmin(), 403);

        if (! $this->totp->confirmEnrollment($user, (string) $validated['code'])) {
            // Security-closeout-1 (Workstream A): failed enrolment confirmation.
            // Only the outcome is recorded — never the submitted code or the
            // TOTP secret.
            \App\Support\SecurityEventLogger::record('auth.totp_enroll', 'failure', $user->id);

            throw ValidationException::withMessages([
                'code' => 'That code did not match. Check your authenticator clock and try again.',
            ]);
        }

        \App\Support\SecurityEventLogger::record('auth.totp_enroll', 'success', $user->id);

        return redirect()->intended('/admin');
    }

    public function challenge(): View
    {
        return view('security.totp-challenge');
    }

    public function verify(Request $request): RedirectResponse
    {
        $validated = $request->validate(['code' => ['required', 'string']]);
        $user = $request->user();
        abort_unless($user instanceof User && $user->isSecurityAdmin(), 403);

        // Brute-force guard: 5 attempts per minute per session.
        if (RateLimiter::tooManyAttempts($this->throttleKey($request), 5)) {
            throw ValidationException::withMessages([
                'code' => 'Too many attempts. Wait a minute and try again.',
            ]);
        }

        if (! $this->totp->verifyChallenge($user, (string) $validated['code'])) {
            RateLimiter::hit($this->throttleKey($request), 60);

            // Security-closeout-1 (Workstream A): failed TOTP challenge — a
            // possible brute-force signal. The submitted code is never stored.
            \App\Support\SecurityEventLogger::record('auth.totp_challenge', 'failure', $user->id);

            throw ValidationException::withMessages([
                'code' => 'That code is not valid.',
            ]);
        }

        RateLimiter::clear($this->throttleKey($request));

        \App\Support\SecurityEventLogger::record('auth.totp_challenge', 'success', $user->id);

        return redirect()->intended('/admin');
    }

    private function throttleKey(Request $request): string
    {
        // Bound to the ACCOUNT, not the session: brute-force attempts against
        // the Security Administrator credential throttle regardless of how
        // many sessions or IPs the attacker rotates through.
        return 'security-totp:'.($request->user()?->id ?? $request->ip());
    }
}
