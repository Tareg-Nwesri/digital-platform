<?php

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\InvalidTransition;
use App\Http\Middleware\EnsureEmailIsVerifiedUnlessImpersonating;
use App\Http\Middleware\EnsureNotImpersonating;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\EnsureTeamActive;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ProtectAgainstBots;
use App\Http\Middleware\ResolveWorkspace;
use App\Http\Middleware\SetLocale;
use App\Http\Responses\ErrorPage;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT,
        );

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'locale']);

        $middleware->alias([
            'workspace' => ResolveWorkspace::class,
            'team.active' => EnsureTeamActive::class,
            'super-admin' => EnsureSuperAdmin::class,
            'not-impersonating' => EnsureNotImpersonating::class,
            'verified' => EnsureEmailIsVerifiedUnlessImpersonating::class,
            'bot-protected' => ProtectAgainstBots::class,
        ]);

        $middleware->web(append: [
            EnsureUserIsActive::class,
            HandleAppearance::class,
            SetLocale::class,
            ProtectAgainstBots::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->map(DomainRuleViolation::class, fn (DomainRuleViolation $violation) => $violation->toValidationException());
        $exceptions->map(InvalidTransition::class, fn (InvalidTransition $invalid) => ValidationException::withMessages(['status' => $invalid->getMessage()]));

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            return ErrorPage::shouldRender($request, $response->getStatusCode())
                ? ErrorPage::render($request, $response->getStatusCode())
                : $response;
        });
    })->create();
