<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The "verified" check, skipped while the super admin acts as someone else:
 * support must reach the user's screens whether or not they verified their email.
 */
class EnsureEmailIsVerifiedUnlessImpersonating extends EnsureEmailIsVerified
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle($request, Closure $next, $redirectToRoute = null): mixed
    {
        if (app('impersonate')->isImpersonating()) {
            return $next($request);
        }

        return parent::handle($request, $next, $redirectToRoute);
    }
}
