<?php

namespace App\Http\Middleware;

use App\Models\Customer\ApiCustomer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signed-in routes of the app API. Used instead of auth:sanctum because Laravel runs its
 * own auth middleware before MobileSession and, for a guest, builds a redirect to the
 * website's login page. The app always gets a plain 401 it can act on (sign in again).
 */
class MobileAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::guard('sanctum')->user() instanceof ApiCustomer) {
            return response()->json([
                'message' => 'Please sign in again.',
                'code' => 'unauthenticated',
            ], 401);
        }

        return $next($request);
    }
}
