<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\GoogleOnlyResetNoticeMail;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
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
            try {
                $status = Password::sendResetLink(['email' => $user->email]);
            } catch (\Throwable $mailFailure) {
                // G-1: a mail-transport outage must not surface as an HTTP 500.
                // The public response stays generic and identical; the failure
                // is logged server-side for the operator.
                report($mailFailure);
                $status = Password::RESET_LINK_SENT;
            }
        } elseif ($user !== null) {
            // P2-13 (owner decision): the PUBLIC response must be identical for
            // unknown and Google-only addresses — the form may not disclose
            // account existence or authentication method. The truthful
            // explanation is emailed to the submitted mailbox instead: only the
            // real owner of that mailbox can ever receive it.
            try {
                Mail::to($user->email)->send(new GoogleOnlyResetNoticeMail($user->email));
            } catch (\Throwable $mailFailure) {
                report($mailFailure);
            }
            $status = Password::RESET_LINK_SENT;
        } else {
            $status = Password::RESET_LINK_SENT;
        }

        // Security-closeout-1 (Workstream A): durable record of the reset
        // request for IP-based abuse investigation. The submitted email is
        // an identifier stored in a restricted table; the public response
        // remains generic in every branch.
        \App\Support\SecurityEventLogger::record(
            'auth.password_reset_request',
            match (true) {
                $user === null => 'no_matching_account',
                $user->password === null => 'google_only_notice',
                isset($mailFailure) => 'mail_transport_failure',
                default => 'success',
            },
            $user?->id,
            ['email' => mb_substr((string) $request->input('email'), 0, 255)],
        );

        if ($status === Password::RESET_LINK_SENT) {
            return back()->with(['status' => __($status)]);
        }

        throw ValidationException::withMessages([
            'email' => trans($status),
        ]);
    }
}
