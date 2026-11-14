<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A user may only open the pages of HIS OWN company.
 * The super admin may open every company. A deactivated user may open nothing.
 *
 * Applied to every address that contains a company number:  /companies/{company}/…
 */
class EnsureCompanyAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user      = $request->user();
        $parameter = $request->route('company');
        $companyId = $parameter instanceof Model ? (int) $parameter->getKey() : (int) $parameter;

        abort_unless($user && $user->hasCompanyAccess($companyId), 403, 'You do not have access to this company.');

        return $next($request);
    }
}
