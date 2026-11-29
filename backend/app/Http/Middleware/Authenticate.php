<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use Closure;
use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Http\Request;
use Tymon\JWTAuth\JWTGuard;

class Authenticate
{
    /**
     * The authentication guard factory instance.
     *
     * @var Auth
     */
    protected Auth $auth;

    /**
     * Create a new middleware instance.
     *
     * @param Auth $auth
     * @return void
     */
    public function __construct(Auth $auth)
    {
        $this->auth = $auth;
    }

    /**
     * Handle an incoming request.
     *
     * @param Request $request
     * @param Closure $next
     * @param string|null $guard
     * @return mixed
     * @throws ApiException
     */
    public function handle(Request $request, Closure $next, ?string $guard = null): mixed
    {
        $guardInstance = $this->auth->guard($guard);

        if ($guardInstance->guest()) {
            throw new ApiException('Requires authentication', 401);
        }

        // Make auth()->user() / $request->user() (and broadcast auth) resolve
        // through this guard instead of the default "web" session guard.
        $this->auth->shouldUse($guard);

        if ($guardInstance instanceof JWTGuard && !$this->tokenVersionMatches($guardInstance)) {
            throw new ApiException('Token has been revoked', 401);
        }

        return $next($request);
    }

    /**
     * A token is only valid if it was issued for the user's current token
     * version (bumped on password change / reset).
     */
    private function tokenVersionMatches(JWTGuard $guard): bool
    {
        try {
            $tokenVersion = (int) ($guard->payload()->get('tv') ?? 0);
        } catch (\Throwable) {
            return false;
        }

        /** @var \App\Models\User|null $user */
        $user = $guard->user();
        $userVersion = $user && method_exists($user, 'currentTokenVersion')
            ? $user->currentTokenVersion()
            : 0;

        return $tokenVersion === $userVersion;
    }
}
