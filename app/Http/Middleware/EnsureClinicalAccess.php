<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate for clinical records: OWNER accounts and STAFF accounts linked to a
 * doctor (`Staff.is_doctor`). RECEPTION is deliberately excluded — it only
 * sees the allergy banner on the patient page.
 *
 * Matches EnsureRole's shape: a GET redirects to /403 (soft), a mutation gets a
 * hard 403. Hiding the clinical link is never the control.
 */
class EnsureClinicalAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return redirect(login_path());
        }

        if (! $user->canAccessClinical()) {
            if ($request->isMethod('GET')) {
                return redirect('/403');
            }

            abort(403, 'This action is not allowed for your role.');
        }

        return $next($request);
    }
}
