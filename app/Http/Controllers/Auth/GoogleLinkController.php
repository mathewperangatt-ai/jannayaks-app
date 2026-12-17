<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\SafeInternalUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Password-gated Google account linking (P2-01 hotfix).
 *
 * When a Google sign-in matches an existing password-based account by email,
 * the Google identity is never linked silently. The member must prove
 * account control with the existing password on this form; only then is the
 * Google identity bound (atomically, rejecting duplicate identities) and
 * the member signed in. A lost password falls back to the normal reset flow.
 */
class GoogleLinkController extends Controller
{
    public function form(Request $request): View|RedirectResponse
    {
        $pending = $request->session()->get('google.link_pending');

        if (! is_array($pending) || ($pending['google_id'] ?? '') === '' || ($pending['email'] ?? '') === '') {
            return redirect()->route('login');
        }

        return view('auth.google-link', ['googleEmail' => (string) $pending['email']]);
    }

    public function link(Request $request): RedirectResponse
    {
        $pending = $request->session()->get('google.link_pending');

        if (! is_array($pending) || ($pending['google_id'] ?? '') === '') {
            return redirect()->route('login');
        }

        $throttleKey = 'google-link:'.strtolower((string) ($pending['email'] ?? $request->ip()));

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw ValidationException::withMessages([
                'password' => 'Too many attempts. Please wait a minute and try again.',
            ]);
        }

        $user = User::query()->where('email', strtolower((string) ($pending['email'] ?? '')))->first();

        if ($user === null) {
            $request->session()->forget('google.link_pending');

            return redirect()->route('login');
        }

        $password = (string) $request->input('password', '');

        if ($password === '' || ! Hash::check($password, (string) $user->password)) {
            RateLimiter::hit($throttleKey, 60);

            // Security-closeout-1 (Workstream A): failed password proof during
            // account linking is a security-relevant failure.
            \App\Support\SecurityEventLogger::record('auth.google_link', 'failure', $user->id, ['reason' => 'password_proof_failed']);

            throw ValidationException::withMessages([
                'password' => 'The provided password is incorrect.',
            ]);
        }

        if (! $user->isActiveAccount()) {
            $request->session()->forget('google.link_pending');

            \App\Support\SecurityEventLogger::record('auth.google_link', 'blocked', $user->id, ['reason' => 'account_suspended']);

            return redirect()->route('login')->withErrors([
                'google' => 'This account is suspended and cannot sign in. Contact support for assistance.',
            ]);
        }

        $linked = DB::transaction(function () use ($user, $pending) {
            $locked = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                return false;
            }

            if ($locked->google_id !== null && $locked->google_id !== '' && $locked->google_id !== (string) ($pending['google_id'] ?? '')) {
                return false; // Linked to a different Google identity meanwhile.
            }

            // The identity may have been bound to another account after the
            // callback stored it in the session; refuse under the row lock so
            // the partial unique index never surfaces as a 500.
            $identityTaken = User::query()
                ->where('google_id', (string) ($pending['google_id'] ?? ''))
                ->whereKeyNot($locked->getKey())
                ->exists();

            if ($identityTaken) {
                return false;
            }

            $locked->forceFill(['google_id' => (string) ($pending['google_id'] ?? '')])->save();

            return true;
        });

        if (! $linked) {
            RateLimiter::hit($throttleKey, 60);

            \App\Support\SecurityEventLogger::record('auth.google_link', 'blocked', $user->id, ['reason' => 'identity_conflict']);

            throw ValidationException::withMessages([
                'password' => 'This email is already linked to a different Google account. Sign-in was blocked for safety.',
            ]);
        }

        $request->session()->forget('google.link_pending');
        RateLimiter::clear($throttleKey);

        // Security-closeout-1 (Workstream A): the Google identity is now bound
        // to this account after password proof. The Auth::login() Login event
        // below is recorded separately by the framework listener.
        \App\Support\SecurityEventLogger::record('auth.google_link', 'success', $user->id);

        Auth::login($user);
        $request->session()->regenerate();

        if ($request->session()->has('apply.intent')) {
            return redirect()->route('apply.continue');
        }

        return redirect()->intended(SafeInternalUrl::intended(session()->pull('url.intended')) ?? route('apply'));
    }
}
