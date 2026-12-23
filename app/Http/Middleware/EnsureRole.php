<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Server-side role gate (legacy requirePageRole).
 *
 * Wrong role → 403 forbidden ("not authorized"), for both reads and
 * mutations. Hiding the UI is never the control.
 *
 * Password-change enforcement runs BEFORE this (see EnsurePasswordChanged),
 * matching legacy PASSWORD_CHANGE_REQUIRED-before-FORBIDDEN ordering.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$allowed): Response
    {
        $user = $request->user();

        if ($user === null) {
            return redirect(login_path());
        }

        $role = $user->role;

        if ($allowed !== [] && ! in_array($role, $allowed, true)) {
            abort(403, 'This action is not allowed for your role.');
        }

        return $next($request);
    }
}
