<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\SafeInternalUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class GoogleController extends Controller
{
    public function redirect(): RedirectResponse|\Symfony\Component\HttpFoundation\RedirectResponse
    {
        // Fail safe: without client credentials the authorize URL would point
        // at Google with an empty client_id and strand the member on a Google
        // error page. Google is an OPTIONAL convenience login, so a
        // misconfiguration must send members back to username/password login.
        if (! $this->googleConfigured()) {
            report(new \RuntimeException('Google OAuth is not configured (missing client id/secret); sign-in attempt rejected.'));

            return redirect()->route('login')->withErrors([
                'google' => 'Google sign-in is not available right now. Please sign in with your username and password.',
            ]);
        }

        return Socialite::driver('google')->redirect();
    }

    private function googleConfigured(): bool
    {
        return (string) config('services.google.client_id', '') !== ''
            && (string) config('services.google.client_secret', '') !== '';
    }

    public function callback(): RedirectResponse
    {
        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable) {
            \App\Support\SecurityEventLogger::record('auth.oauth', 'failure', null, ['reason' => 'google_exchange_failed']);

            return redirect()->route('login')->withErrors([
                'google' => 'Google sign-in failed. Please try again.',
            ]);
        }

        $googleId = (string) $googleUser->getId();
        $email = $googleUser->getEmail();
        $name = $googleUser->getName() ?: 'JanNayaks Member';

        if (! is_string($email) || trim($email) === '') {
            \App\Support\SecurityEventLogger::record('auth.oauth', 'failure', null, ['reason' => 'google_email_missing']);

            return redirect()->route('login')->withErrors([
                'google' => 'Google did not provide an email address. Please use a different Google account.',
            ]);
        }

        $email = strtolower(trim($email));

        $byGoogle = User::query()->where('google_id', $googleId)->first();
        if ($byGoogle instanceof User) {
            $byGoogle->fill(['name' => $name]);
            if ($byGoogle->email_verified_at === null) {
                $byGoogle->email_verified_at = now();
            }
            if ($byGoogle->email === null || $byGoogle->email === '') {
                $byGoogle->email = $email;
            }
            $byGoogle->save();

            return $this->completeLogin($byGoogle);
        }

        $byEmail = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        if ($byEmail instanceof User) {
            // P2-01: Google never silently links to a password-based account.
            // Unverified accounts are refused outright; verified accounts must
            // prove account control with the existing password before the
            // Google identity is linked (password-gated linking form).
            if ($byEmail->email_verified_at === null) {
                \App\Support\SecurityEventLogger::record('auth.oauth', 'failure', $byEmail->id, ['reason' => 'unverified_account_no_autolink']);

                return redirect()->route('login')->withErrors([
                    'google' => 'This email belongs to an unverified account and cannot be linked automatically. Sign in with the original method or contact support.',
                ]);
            }

            if ($byEmail->google_id !== null && $byEmail->google_id !== '' && $byEmail->google_id !== $googleId) {
                \App\Support\SecurityEventLogger::record('auth.oauth', 'blocked', $byEmail->id, ['reason' => 'different_google_identity']);

                return redirect()->route('login')->withErrors([
                    'google' => 'This email is already linked to a different Google account. Sign-in was blocked for safety.',
                ]);
            }

            session()->put('google.link_pending', [
                'google_id' => $googleId,
                'email' => $email,
                'name' => $name,
            ]);

            return redirect()->route('google.link.form');
        }

        // P2-01: a Google-supplied email is trusted only when Google itself
        // confirms it is verified. Socialite 5.31 exposes the raw userinfo
        // payload on ->user, and Google's oauth2/v3/userinfo documents
        // `email_verified` as a boolean. A missing, false or malformed claim
        // fails safely: no account is created, so the unverified Google
        // identity can never reach protected functionality. The matching
        // password-based account flow above (password-gated linking) is not
        // affected — there the account password, not the email, is the proof.
        if (($googleUser->user['email_verified'] ?? null) !== true) {
            \App\Support\SecurityEventLogger::record('auth.oauth', 'failure', null, ['reason' => 'google_email_not_verified']);

            return redirect()->route('login')->withErrors([
                'google' => 'Google did not confirm this email address as verified. Please register with your username and password instead — we will email you a verification link.',
            ]);
        }

        $user = new User;
        $user->forceFill([
            'google_id' => $googleId,
            'name' => $name,
            'email' => $email,
            'email_verified_at' => now(),
            'role' => User::ROLE_MEMBER,
            'account_status' => 'active',
            'password' => null,
        ])->save();

        return $this->completeLogin($user);
    }

    private function completeLogin(User $user): RedirectResponse
    {
        if (! $user->isActiveAccount()) {
            \App\Support\SecurityEventLogger::record('auth.oauth', 'blocked', $user->id, ['reason' => 'account_suspended']);

            return redirect()->route('login')->withErrors([
                'google' => 'This account is suspended and cannot sign in. Contact support for assistance.',
            ]);
        }

        // Security-closeout-1 (Workstream A): successful Google sign-in —
        // covers both existing-account sign-in and first-time Google-created
        // accounts. The Auth::login() Login event fires below and is recorded
        // by the framework-event listener as well; this record captures the
        // OAuth provenance explicitly.
        \App\Support\SecurityEventLogger::record('auth.oauth', 'success', $user->id, ['reason' => 'google_sign_in']);

        // Bounded remember-me: 30 days instead of Laravel's ~5-year default.
        Auth::guard()->setRememberDuration(60 * 24 * 30);
        Auth::login($user, remember: true);
        request()->session()->regenerate();

        if (session()->has('apply.intent')) {
            return redirect()->route('apply.continue');
        }

        $fallback = route('apply');
        $intended = SafeInternalUrl::intended(session()->pull('url.intended'));
        if ($intended !== null) {
            return redirect()->to($intended);
        }

        return redirect()->to($fallback);
    }
}
