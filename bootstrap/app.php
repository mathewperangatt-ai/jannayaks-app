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
    })->create();
