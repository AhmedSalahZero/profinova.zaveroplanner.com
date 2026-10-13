<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),

            'auth' => [
                'user' => $request->user() ? [
                    'id'             => $request->user()->id,
                    'name'           => $request->user()->name,
                    'email'          => $request->user()->email,
                    'role'           => $request->user()->role,
                    'is_super_admin' => $request->user()->is_super_admin,
                    'is_active'      => $request->user()->is_active,
                    'company_id'     => $request->user()->company_id,
                    'job_title'      => $request->user()->job_title,
                    'theme'          => $request->user()->theme,
                ] : null,
            ],

            'flash' => [
                'success' => $request->session()->get('success'),
                'error'   => $request->session()->get('error'),
            ],

            // ── Feature gates ─────────────────────────────────────────────
            // Tells AuthenticatedLayout which sidebar items to show.
            // null  = all features enabled (super admin or legacy company)
            // array = only the listed feature keys are visible
            'enabledFeatures' => function () use ($request) {
                $user = $request->user();
                if (!$user)               return null;
                if ($user->is_super_admin) return null;
                if (!$user->company_id)   return null;

                $company = \App\Models\Company::find($user->company_id);
                if (!$company) return null;

                // null means legacy company (column didn't exist yet) → show all
                return $company->enabled_features;
            },
        ];
    }
}