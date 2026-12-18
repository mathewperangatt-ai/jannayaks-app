<?php

namespace App\Providers;

use App\Contracts\EditorialAiClient;
use App\Contracts\PhotoEnhancementClient;
use App\Contracts\PhotoPlacementAiClient;
use App\Services\Ai\FakePhotoPlacementClient;
use App\Services\Ai\OpenAiPhotoPlacementClient;
use App\Models\Application;
use App\Services\Ai\AnthropicEditorialClient;
use App\Services\Ai\FakeEditorialAiClient;
use App\Services\Ai\FakePhotoEnhancementClient;
use App\Services\Ai\OpenAiEditorialClient;
use App\Services\Ai\OpenAiPhotoEnhancementClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(EditorialAiClient::class, function ($app) {
            $provider = (string) config('jannayaks.ai.provider', 'gpt');

            if ($provider === 'fake' || $app->environment('testing')) {
                return $app->make(FakeEditorialAiClient::class);
            }

            return match ($provider) {
                'claude' => $app->make(AnthropicEditorialClient::class),
                'gpt' => $app->make(OpenAiEditorialClient::class),
                default => throw new \InvalidArgumentException('Unsupported Jannayaks editorial AI provider: '.$provider),
            };
        });

        // Independent image-enhancement provider selection — deliberately
        // NOT coupled to the editorial AI provider above.
        $this->app->bind(PhotoEnhancementClient::class, function ($app) {
            $provider = (string) config('jannayaks.ai.image_enhancement.provider', 'fake');

            if ($provider === 'openai' && ! $app->environment('testing')) {
                return $app->make(OpenAiPhotoEnhancementClient::class);
            }

            return $app->make(FakePhotoEnhancementClient::class);
        });

        // Photograph-placement recommendations: vision-capable client, same
        // OpenAI credentials/model config. Defaults to fake; testing always
        // gets the deterministic fake.
        $this->app->bind(PhotoPlacementAiClient::class, function ($app) {
            $provider = (string) config('jannayaks.ai.photo_placement.provider', 'fake');

            if ($provider === 'openai' && ! $app->environment('testing')) {
                return $app->make(OpenAiPhotoPlacementClient::class);
            }

            return $app->make(FakePhotoPlacementClient::class);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Wave 3 — event-driven integrity triggers. Whenever a published
        // profile's public-state inputs change through the application, a
        // queued verification runs against the trusted snapshot. Legitimate
        // workflows refresh the baseline in-flow, so no false alarms.
        \App\Models\Profile::observe(\App\Observers\PublishedProfileIntegrityObserver::class);
        \App\Models\EditorialContent::observe(\App\Observers\EditorialContentIntegrityObserver::class);
        \App\Models\MediaItem::observe(\App\Observers\MediaItemIntegrityObserver::class);

        // Applicant-UX fix: a User without a name crashes Filament's
        // dashboard (getUserName() requires a non-null string). No in-app
        // path creates a nameless user, but any future import/console path
        // must never produce one either.
        \App\Models\User::creating(function (\App\Models\User $user): void {
            if (trim((string) $user->name) === '') {
                $user->name = trim((string) $user->username) !== ''
                    ? (string) $user->username
                    : 'JanNayaks Member';
            }
        });

        // Security-closeout-1 (Workstream A): durable security-event records
        // for authentication outcomes. See app/Listeners/RecordSecurityEvents.php.
        \Illuminate\Support\Facades\Event::listen(
            \Illuminate\Auth\Events\Login::class,
            \App\Listeners\RecordSecurityEvents::class.'@handleLogin',
        );
        \Illuminate\Support\Facades\Event::listen(
            \Illuminate\Auth\Events\Failed::class,
            \App\Listeners\RecordSecurityEvents::class.'@handleFailed',
        );
        \Illuminate\Support\Facades\Event::listen(
            \Illuminate\Auth\Events\PasswordReset::class,
            \App\Listeners\RecordSecurityEvents::class.'@handlePasswordReset',
        );

        // A1 — authed users hitting guest-only pages (e.g. /login) go to
        // their existing application dashboard, never a bare home page.
        \Illuminate\Auth\Middleware\RedirectIfAuthenticated::redirectUsing(function ($request) {
            $user = $request->user();

            if ($user) {
                $application = Application::query()
                    ->where('user_id', $user->id)
                    ->orderByDesc('id')
                    ->first();

                if ($application !== null) {
                    return route('applications.show', $application);
                }
            }

            return route('apply');
        });

        // Named, per-user limiters for authenticated write endpoints. Plain
        // `throttle:N,M` shares one counter per IP across ALL routes — the
        // autosave budget would silently exhaust the submit/payment budgets
        // of every member behind the same address. Per-user keys isolate
        // routes and survive shared-NAT households.
        \Illuminate\Support\Facades\RateLimiter::for('application-create', function ($request) {
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by('app-create:'.$request->user()?->id ?: $request->ip());
        });
        \Illuminate\Support\Facades\RateLimiter::for('source-upload', function ($request) {
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by('src-upload:'.$request->user()?->id ?: $request->ip());
        });
        \Illuminate\Support\Facades\RateLimiter::for('interview-save', function ($request) {
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(60)->by('int-save:'.$request->user()?->id ?: $request->ip());
        });
        \Illuminate\Support\Facades\RateLimiter::for('interview-submit', function ($request) {
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by('int-submit:'.$request->user()?->id ?: $request->ip());
        });
        \Illuminate\Support\Facades\RateLimiter::for('payment-initiate', function ($request) {
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by('pay-init:'.$request->user()?->id ?: $request->ip());
        });

        // S2 — password strength baseline. Password::defaults() was never
        // configured, so registration and reset accepted any non-empty
        // password. Length + letters + numbers keeps friction low for the
        // member demographic; no HIBP network dependency. (The per-username
        // login throttle lives in LoginController::authenticate — it must
        // count FAILED attempts per credential, which middleware cannot do.)
        \Illuminate\Validation\Rules\Password::defaults(function () {
            return \Illuminate\Validation\Rules\Password::min(10)->letters()->numbers();
        });

        // Legal pages render inside their own @section blocks, and the
        // homepage carries the temporary launch contact block, so the
        // operator contact details must reach those views directly.
        \Illuminate\Support\Facades\View::composer(['legal.*', 'home.index'], function ($view) {
            $view->with([
                'legalAddress' => (string) config('jannayaks.contact.legal_address'),
                'contactEmail' => (string) config('jannayaks.contact.public_email'),
                'contactPhone' => (string) config('jannayaks.contact.public_phone'),
                'contactTel' => (string) config('jannayaks.contact.public_phone_tel'),
                'legalUpdated' => (string) config('jannayaks.contact.legal_updated'),
                'refundPercent' => app(\App\Services\RefundService::class)->refundBasisConfigPercent(),
            ]);
        });
    }
}
