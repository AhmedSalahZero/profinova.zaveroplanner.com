<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * What each role may CHANGE inside a company (reading is open to every member):
 *
 *   Viewer        read-only
 *   Analyst       enter and change data (save, calculate, upload)  — cannot delete, cannot change settings
 *   Manager       everything an analyst can + delete + change settings
 *   Company admin same as manager (+ manages users on the Users page)
 *   Super admin   everything
 *
 * The rules are the ones already written in User::canWrite() and User::canDelete().
 */
class EnforceRolePermissions
{
    /** Buttons that only CALCULATE and show a result — they save nothing, so a viewer may press them. */
    private const READ_ONLY_ACTIONS = [
        'company.sales.store-report',
        'company.revenues.run-report',
        'company.expenses.reports.run',
        'company.expenses.breakeven.calculate',
        'company.credit-rating.calculate',
        'company.customer-credit.calculate',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $user = $request->user();
        $name = (string) $request->route()?->getName();

        if (in_array($name, self::READ_ONLY_ACTIONS, true)) {
            return $next($request);
        }

        $allowed = match (true) {
            $request->isMethod('DELETE')              => $user->canDelete(),
            str_starts_with($name, 'company.settings.') => $user->canDelete(),   // settings: manager and above
            default                                     => $user->canWrite(),
        };

        abort_unless($allowed, 403, 'Your role does not allow this action.');

        return $next($request);
    }
}
