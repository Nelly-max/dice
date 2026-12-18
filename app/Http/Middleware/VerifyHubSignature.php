<?php

namespace App\Http\Middleware;

use App\Support\InternalSignature;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/** Only the hub (signed with HUB_PAY_SECRET) may call /internal/*. */
class VerifyHubSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!InternalSignature::valid($request)) {
            Log::warning('Internal call refused: bad or old signature.', ['ip' => $request->ip(), 'path' => $request->path()]);
            return response()->json(['success' => false, 'message' => 'Forbidden'], 403);
        }

        return $next($request);
    }
}
