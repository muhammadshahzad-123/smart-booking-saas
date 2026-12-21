<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBusinessIsSetup
{
    /**
     * Routes an owner without a business must still be able to reach
     * (onboarding itself, logging out, verification/password flows and the
     * public booking pages).
     */
    private const EXEMPT_ROUTES = [
        'onboarding.*',
        'logout',
        'verification.*',
        'password.*',
        'booking.page',
        'api.slots',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->role === 'owner' && ! $user->business_id && ! $request->routeIs(...self::EXEMPT_ROUTES)) {
            // Self-heal accounts created before onboarding stored business_id.
            $business = $user->business;

            if ($business) {
                $user->forceFill(['business_id' => $business->id])->save();
            } else {
                return redirect()->route('onboarding.index');
            }
        }

        return $next($request);
    }
}
