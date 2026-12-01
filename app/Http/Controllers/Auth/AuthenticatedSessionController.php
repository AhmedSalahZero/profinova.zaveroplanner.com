<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Company;
use App\Services\CompanySubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(Request $request): Response
    {
        // a background request that follows the redirect here must not use the reason up: a page visit asks for html
        $isPageVisit = str_contains((string) $request->header('Accept'), 'text/html');

        return Inertia::render('Auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => session('status'),
            'signedOutReason' => $isPageVisit ? $request->session()->pull('signed_out_reason') : null,
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request, CompanySubscriptionService $subscriptionService): RedirectResponse
    {
        $request->authenticate();

        $user = $request->user();
        if ($user && !$user->is_super_admin) {
            $company = Company::find($user->company_id);
            if ($subscriptionService->isExpired($company)) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                throw ValidationException::withMessages([
                    'email' => [(string) config('subscription.expired_message')],
                ]);
            }
        }

        $request->session()->regenerate();
        $request->session()->forget('signed_out_reason');

        return redirect()->route('dashboard');
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}