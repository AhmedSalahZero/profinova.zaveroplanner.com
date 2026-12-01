<?php

namespace App\Http\Middleware;

use App\Services\CompanySubscriptionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanySubscriptionIsActive
{
    public function __construct(private readonly CompanySubscriptionService $subscriptionService)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user) {
            return $next($request);
        }

        // A user switched off on the Users page, or whose company was switched off, is signed out on the next request.
        if (self::isDeactivated($user->is_active) || (!$user->is_super_admin && $user->company && self::isDeactivated($user->company->is_active))) {
            return $this->signOut($request, 'Your account has been deactivated. Please contact your administrator.');
        }

        if ($user->is_super_admin) {
            return $next($request);
        }

        $company = $user->company;
        if (!$company) {
            return $next($request);
        }

        if (!$this->subscriptionService->isExpired($company)) {
            return $next($request);
        }

        return $this->signOut($request, (string) config('subscription.expired_message'));
    }

    /** Only an explicit "off" counts; a missing value (a just-created object) is treated as active. */
    private static function isDeactivated(mixed $flag): bool
    {
        return $flag !== null && ! (bool) $flag;
    }

    private function signOut(Request $request, string $message): Response
    {
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            // kept until the user opens the sign-in page: the request that signs them out can be a background one
            $request->session()->put('signed_out_reason', $message);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
            ], 403);
        }

        return redirect()->route('login');
    }
}

