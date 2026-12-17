<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Set a new password from an emailed reset token.
 */
class NewPasswordController extends Controller
{
    public function create(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'confirmed', \Illuminate\Validation\Rules\Password::defaults()],
        ]);

        // Fail closed for suspended accounts: a suspension must not be
        // worked around by resetting credentials. Generic message — no
        // account-state enumeration. P2-06: resolve the account
        // case-insensitively and normalise to the stored address so the
        // broker matches even when the stored email has capitals.
        $target = User::query()
            ->whereRaw('lower(email) = ?', [mb_strtolower((string) $validated['email'])])
            ->first();

        if ($target !== null && $target->account_status !== 'active') {
            // Security-closeout-1 (Workstream A): a suspended account cannot
            // reset its way back in — record the blocked attempt.
            \App\Support\SecurityEventLogger::record(
                'auth.password_reset_complete',
                'blocked_suspended',
                $target->id,
                ['reason' => 'account_not_active'],
            );

            throw ValidationException::withMessages([
                'email' => trans(Password::INVALID_USER),
            ]);
        }

        if ($target !== null) {
            $validated['email'] = $target->email;
        }

        $status = Password::reset(
            $validated,
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                // P2-07: a password reset must end every OTHER signed-in
                // session for this account — sessions bound to the previous
                // password are a live exposure until invalidated here.
                DB::table('sessions')->where('user_id', $user->id)->delete();

                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            $user = $target ?? User::query()->where('email', $validated['email'])->first();
            if ($user !== null && $user->isActiveAccount()) {
                Auth::login($user);
                $request->session()->regenerate();

                return redirect()->intended(route('home'))->with('status', __($status));
            }

            return redirect()->route('login')->with('status', __($status));
        }

        // Security-closeout-1 (Workstream A): an invalid, expired or consumed
        // reset token — recorded without exposing the token itself.
        \App\Support\SecurityEventLogger::record(
            'auth.password_reset_complete',
            'failure',
            $target?->id,
            ['reason' => 'invalid_or_expired_token'],
        );

        throw ValidationException::withMessages([
            'email' => trans($status),
        ]);
    }
}
