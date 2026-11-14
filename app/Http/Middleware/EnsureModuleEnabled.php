<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A company only reaches the modules the super admin switched on for it
 * (Companies → Platform Features). The side menu already hides the other modules;
 * this makes the SERVER refuse them too, so typing the address does not open them.
 *
 *   · a company with no list saved (created before the setting existed) has every module
 *   · the super admin has every module
 *   · Settings is always available
 */
class EnsureModuleEnabled
{
    /** Start of the route name  =>  module key (the same keys the menu and the company form use). */
    private const MODULE_OF_ROUTE = [
        'company.sales.'              => 'sales_analysis',
        'company.revenues.'           => 'revenues_analysis',
        'company.expenses.'           => 'expenses_analysis',
        'company.profitability.'      => 'expenses_analysis',     // one module with Expenses Analysis
        'company.financial-statements.' => 'financial_statements',
        'company.kpis.'               => 'financial_statements',  // one module with Financial Statements
        'company.financial-studies.'  => 'financial_studies',
        'company.projects.'           => 'projects_tasks',
        'company.statistica.'         => 'statistica',
        'loan-engine.'                => 'loan_calculator',
        'discount-calculator.'        => 'discount_calculator',
        'product-mix.'                => 'product_mix',
        'company.credit-rating.'      => 'credit_rating',
        'company.customer-credit.'    => 'customer_credit',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $name = (string) $request->route()?->getName();

        if (! $user || $user->is_super_admin) {
            return $next($request);
        }

        $enabled = $user->company?->enabled_features;
        if ($enabled === null) {
            return $next($request);                                                       // no list saved: everything is on
        }

        foreach (self::MODULE_OF_ROUTE as $prefix => $module) {
            if (str_starts_with($name, $prefix)) {
                abort_unless(in_array($module, $enabled, true), 403, 'This module is not enabled for your company.');
                break;
            }
        }

        return $next($request);
    }
}
