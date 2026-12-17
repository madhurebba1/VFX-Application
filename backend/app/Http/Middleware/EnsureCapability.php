<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCapability
{
    public function handle(Request $request, Closure $next, string $capability): Response
    {
        $user = $request->user();
        $allowed = match ($capability) {
            'hire' => (bool) $user?->can_hire,
            'provide' => (bool) $user?->can_provide_services,
            default => false,
        };

        if (! $allowed && ! $user?->isAdmin()) {
            abort(403, 'Your account does not have this capability.');
        }

        return $next($request);
    }
}
