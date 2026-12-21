<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckIfAdmin
{
    /**
     * Only business owners and super admins may enter the admin suite.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        if (! in_array($user->role, ['owner', 'super_admin'], true)) {
            return redirect()->route('customer.dashboard')->with('error', 'Unauthorized access.');
        }

        return $next($request);
    }
}
