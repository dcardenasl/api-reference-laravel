<?php

namespace App\Features\Auth;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Requires a valid Bearer access token; the caller is then available as `$request->attributes->get('auth_user')`. */
class AuthenticateToken
{
    public const ATTRIBUTE = 'auth_user';

    public function __construct(private readonly AuthService $service) {}

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set(self::ATTRIBUTE, $this->service->authenticate($request->bearerToken()));

        return $next($request);
    }
}
