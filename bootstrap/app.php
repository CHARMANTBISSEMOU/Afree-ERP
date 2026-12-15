<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trimStrings(except: ['telegram_2fa_password']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['smtp_password','telegram_token','telegram_api_hash','telegram_phone','telegram_login_code','telegram_2fa_password','invitation_code']);
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if (! $request->is('api/v1/partners/*')) {
                return null;
            }

            return response()->json([
                'type' => 'about:blank',
                'title' => 'Authentification requise',
                'status' => 401,
            ], 401)->header('Content-Type', 'application/problem+json');
        });
    })->create();
