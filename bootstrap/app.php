<?php

use App\Http\Middleware\NoStoreWhenAuthenticated;
use App\Http\Middleware\SetSecurityHeaders;
use App\Http\Middleware\VerifiedOrMobileVerified;
use App\Support\TrustedProxiesConfig;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: TrustedProxiesConfig::fromEnv());
        $middleware->append(SetSecurityHeaders::class);
        $middleware->alias([
            'verified.or.mobile' => VerifiedOrMobileVerified::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        // P2-11 (Phase 2 QA): no-store on every authenticated response.
        $middleware->web(append: [NoStoreWhenAuthenticated::class]);
        $middleware->validateCsrfTokens(except: [
            'payments/razorpay/webhook',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*')
                || $request->expectsJson(),
        );

        // B10 (Phase 1 QA): a wrong-method request (e.g. GET /profiles/{slug}/contact,
        // which is POST-only) used to fall through to the framework's plain
        // error page. Browser visitors get the branded error presentation with
        // the real 405 status; JSON/API clients keep their JSON response.
        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) {
            if ($request->expectsJson()) {
                return null;
            }

            return response()->view('errors.405', [], 405);
        });

        // Security-closeout-1 (Workstream A): durable record of rate-limit
        // trips on sensitive authentication/abuse-prone routes — the brute-
        // force evidence that previously vanished with the rate-limiter's
        // cache entry. Deliberately limited to these routes so harmless
        // public bursts (e.g. QR images, served via edge cache) do not
        // flood the table. Recording only; the response continues unchanged.
        // Admin/staff 403 access denials are recorded at the response level
        // in SetSecurityHeaders (Filament answers denials with a plain 403
        // response, which never reaches an exception renderable).
        $exceptions->render(function (Illuminate\Http\Exceptions\ThrottleRequestsException $e, Request $request) {
            $routeName = (string) optional($request->route())->getName();

            if (in_array($routeName, ['login.attempt', 'register.store', 'password.email'], true)) {
                \App\Support\SecurityEventLogger::record('security.rate_limited', 'blocked', $request->user()?->getAuthIdentifier(), [
                    'route' => $routeName,
                ]);
            }

            return null;
        });
    })->create();
