<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\View\View;

/**
 * Customer registration: username + email + password.
 * Email ownership is proven via the signed verification link sent after
 * registration (P2-01 hotfix): email_verified_at stays NULL until the link
 * is clicked. Suspension rules unchanged.
 */
class RegisteredUserController extends Controller
{
    public function create(Request $request): View
    {
        // P2-03 (security-closeout-1, Workstream C): the register form used to
        // store the raw ?return= value as the post-authentication intended
        // URL, so an attacker-crafted registration link could redirect a new
        // member to an attacker-controlled destination after sign-in. The
        // login and Google flows already sanitise via SafeInternalUrl; the
        // register surface now does too — only same-origin destinations
        // survive; anything else is dropped and the flow uses its default.
        $rawReturn = $request->query('return');
        $return = is_string($rawReturn) ? \App\Support\SafeInternalUrl::intended($rawReturn) : null;
        if ($return !== null) {
            session()->put('url.intended', $return);
        }

        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        // Wave 3 follow-up: duplicate identification is explicit and
        // field-specific — the applicant is told whether the USERNAME or the
        // EMAIL is already registered (or both). Personal names are never a
        // uniqueness criterion: two applicants may share the same name.
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            // P2-05: uniqueness must be case-insensitive so a different-capital
            // duplicate fails validation cleanly instead of hitting the
            // database's case-insensitive index as a server error.
            'username' => ['required', 'string', 'min:3', 'max:32', 'regex:/^[A-Za-z0-9](?:[A-Za-z0-9._-]*[A-Za-z0-9])?$/',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (User::query()->whereRaw('lower(username) = ?', [mb_strtolower((string) $value)])->exists()) {
                        $fail('This username is already registered. Please choose a different username.');
                    }
                },
            ],
            'email' => ['required', 'string', 'email:strict', 'max:255',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (User::query()->whereRaw('lower(email) = ?', [mb_strtolower((string) $value)])->exists()) {
                        $fail('This email address is already registered. Please sign in instead.');
                    }
                    if (Application::emailIsAssociated((string) $value)) {
                        $fail('This email address is already associated with an existing application.');
                    }
                },
            ],
            'password' => ['required', 'string', 'confirmed', \Illuminate\Validation\Rules\Password::defaults()],
        ]);

        $user = User::query()->create([
            'name' => $validated['name'],
            'username' => strtolower($validated['username']),
            'email' => strtolower($validated['email']),
            // P2-01: no automatic verification — ownership is proven via the
            // emailed signed verification link.
            'password' => Hash::make($validated['password']),
            'role' => User::ROLE_MEMBER,
            'account_status' => 'active',
        ]);

        event(new Registered($user));

        Auth::login($user);
        $request->session()->regenerate();

        // A-flow — a registration that started from the tier/intent form
        // continues straight into the pending application (payment next),
        // instead of dropping the customer back on the tier page.
        if ($request->session()->has('apply.intent')) {
            return app(\App\Http\Controllers\ApplicationController::class)
                ->continueFromIntent($request)
                ->with('status', 'Welcome to JanNayaks! Your account has been created — complete payment to continue. Please also verify your email address.');
        }

        return redirect()->route('verification.notice')
            ->with('status', 'We have emailed your verification link. Please verify your email address.');
    }
}
