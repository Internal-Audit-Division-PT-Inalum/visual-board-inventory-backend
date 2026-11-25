<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\Core\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Prevents field PWA-only Sanctum tokens (`['inventory']`) and synthetic PWA accounts
 * (`@synthetic.inalum.id`) from calling privileged administrative/master-data APIs.
 */
class EnsureAdminApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        if ($user->isSyntheticPwaAccount()) {
            throw new AccessDeniedHttpException(
                'Akun PWA lapangan tidak memiliki izin untuk mengakses endpoint administrasi.'
            );
        }

        if (
            $user->tokenCan('inventory')
            && ! $user->tokenCan('*')
            && ! $user->tokenCan('admin')
        ) {
            throw new AccessDeniedHttpException(
                'Token PWA lapangan tidak memiliki izin untuk mengakses endpoint administrasi.'
            );
        }

        return $next($request);
    }
}
