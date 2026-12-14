<?php

use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureCapability;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\SetLocale;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureRole::class,
            'api.token' => AuthenticateApiToken::class,
            'mcp.auth' => \App\Http\Middleware\AuthenticateMcpToken::class,
            'capability' => EnsureCapability::class,
        ]);
        $middleware->web(append: [SetLocale::class, EnsureActiveAccount::class,
            \App\Http\Middleware\EnsureMcpOAuthConsentAdmin::class]);
        $middleware->append(\App\Http\Middleware\RequireMcpOAuthResource::class);
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()->defaultWorkspaceUrl());
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Credentials are never echoed into validation redirects or flash data.
        $exceptions->dontFlash([
            'access_key_id', 'secret_access_key', 'secret_key',
            'cf-turnstile-response', 'gateway', 'bakong_renewal',
            'client_secret', 'credential', 'credential_label',
            'credential_url', 'credential_username',
            'credential_password', 'credential_key',
        ]);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if (! $request->isMethod('GET') || $request->expectsJson()
                || ! $request->routeIs('builder', 'localized.*.builder')) {
                return null;
            }

            $route = $request->route()->getName();
            // Builder still accepts legacy links such as /builder?=123456789.
            // The normalized query string used by Laravel drops that parameter.
            $query = (string) $request->server('QUERY_STRING', '');
            redirect()->setIntendedUrl(route($route, absolute: false).($query === '' ? '' : '?'.$query));

            $login = $route === 'builder' ? 'login' : 'localized.'.$request->segment(1).'.login';

            return redirect()->route($login);
        });
        // A super-admin's manually submitted AI provider probe is throttled to
        // two attempts per minute. Keep the limit, but return a useful message
        // instead of leaving the administrator on the default 429 error page.
        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $exception, Request $request) {
            if (! $request->routeIs('dashboard.ai-draft.test')) {
                return null;
            }

            $retryAfter = max(1, (int) ($exception->getHeaders()['Retry-After'] ?? 60));

            return redirect()->route('dashboard.ai-draft.index')
                ->withErrors(['provider' => "Connection tests are limited to two per minute. Try again in {$retryAfter} seconds."])
                ->withHeaders(['Retry-After' => (string) $retryAfter]);
        });
    })->create();
