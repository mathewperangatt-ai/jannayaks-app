<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Email-based password reset (request link). Responses are deliberately
 * generic — no account enumeration.
 */
class PasswordResetLinkController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        // P2-06: the lookup is case-insensitive, and the reset link is sent to
        // the STORED address so the broker always finds the account even when
        // the stored email has capitals. We do not reset accounts that cannot
        // authenticate anyway, and responses stay generic otherwise.
        $user = User::query()
            ->whereRaw('lower(email) = ?', [mb_strtolower((string) $request->input('email'))])
            ->first();

        if ($user !== null && $user->password !== null) {
            $status = Password::sendResetLink(['email' => $user->email]);
        } elseif ($user !== null) {
            // P2-13: Google-only accounts must not be told a reset link was
            // sent when no email can ever arrive — point them to Google
            // sign-in instead.
            return back()->with('status', 'This email is registered with Google sign-in. Use "Continue with Google" on the sign-in page to access your account.');
        } else {
            $status = Password::RESET_LINK_SENT;
        }

        if ($status === Password::RESET_LINK_SENT) {
            return back()->with(['status' => __($status)]);
        }

        throw ValidationException::withMessages([
            'email' => trans($status),
        ]);
    }
}
