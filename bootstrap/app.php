<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        
        // Verificăm conturile blocate înainte de a înregistra vizitele.
        $middleware->web(append: [
            \App\Http\Middleware\EnsureUserIsActive::class,
            \App\Http\Middleware\TrackVisit::class,
        ]);

        // Alias pentru Admin
        $middleware->alias([
            'admin.access' => \App\Http\Middleware\AdminAccess::class,
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->dontFlash(['api_token']);

        $exceptions->render(function (InvalidSignatureException|AccessDeniedHttpException $error, Request $request) {
            if (!$request->routeIs('verification.verify') || $request->expectsJson()) {
                return null;
            }

            if ($error instanceof InvalidSignatureException) {
                $reason = URL::hasCorrectSignature($request) && !URL::signatureHasNotExpired($request)
                    ? 'expired' : 'invalid';
            } else {
                $reason = (string) $request->route('id') !== (string) $request->user()?->getKey()
                    ? 'wrong-account' : 'invalid';
            }

            return response()->view('auth.verification-error', ['reason' => $reason], 403, [
                'Cache-Control' => 'private, no-store',
                'Referrer-Policy' => 'no-referrer',
            ]);
        });
    })->create();
