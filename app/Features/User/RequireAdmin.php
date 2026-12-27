<?php

namespace App\Features\User;

use App\Common\ProblemException;
use App\Features\Auth\AuthenticatedUser;
use App\Features\Auth\AuthenticateToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Answers 403 to any caller that is not an admin, before the body or the path are looked at. Runs after AuthenticateToken. */
class RequireAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->attributes->get(AuthenticateToken::ATTRIBUTE);
        if (! $user instanceof AuthenticatedUser || ! $user->isAdmin()) {
            throw ProblemException::forbidden();
        }

        return $next($request);
    }
}
