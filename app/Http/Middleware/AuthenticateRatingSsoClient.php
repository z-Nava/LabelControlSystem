<?php

namespace App\Http\Middleware;

use App\Services\Auth\RatingSsoService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateRatingSsoClient
{
    public function __construct(private readonly RatingSsoService $sso) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->sso->ensureConfigured();
        abort_unless(hash_equals((string) config('services.rating_sso.secret'), (string) $request->bearerToken()), 401);

        return $next($request);
    }
}
