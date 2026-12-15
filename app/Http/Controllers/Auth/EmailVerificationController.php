<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/**
 * Email ownership verification for password-based member accounts (P2-01
 * hotfix): registration leaves email_verified_at NULL until the signed,
 * expiring link emailed to the address is used. The resend endpoint works
 * only for the authenticated session's own address (no enumeration).
 */
class EmailVerificationController extends Controller
{
    public function notice(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        if ($user->hasVerifiedEmail()) {
            return $request->session()->has('apply.intent')
                ? redirect()->route('apply')
                : redirect()->route('home');
        }

        return view('auth.verify-email', ['email' => $user->email]);
    }

    public function send(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->route('login');
        }

        if ($user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }

        // Same budget as the previous route middleware (6 per minute), now
        // keyed to the authenticated account and reported in plain language
        // instead of a bare 429 page. The request is only ACCEPTED and queued
        // here (G-1) — delivery is attempted by the worker, so this response
        // must not claim that an email has been delivered.
        if (! RateLimiter::attempt('verification-send:'.$user->id, 6, fn () => true, 60)) {
            return back()->with(
                'send_error',
                'Please wait about a minute before requesting another verification email. '
                .'മറ്റൊരു ലിങ്ക് ചോദിക്കുന്നതിന് മുമ്പ് ഏകദേശം ഒരു മിനിറ്റ് കാക്കുക.'
            );
        }

        $user->sendEmailVerificationNotification();

        return back()->with('status', 'verification-link-sent');
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = User::findOrFail($request->route('id'));

        if (! hash_equals(sha1($user->getEmailForVerification()), (string) $request->route('hash'))) {
            abort(403, 'The verification link is not valid for this account.');
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }

        return $request->session()->has('apply.intent')
            ? redirect()->route('apply')
            : redirect()->route('home')->with('verified', true);
    }
}
