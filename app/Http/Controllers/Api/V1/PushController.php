<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Customer\CustomerPushToken;
use Illuminate\Http\Request;

/** The app registers the phone it is signed in on, so Hub notifications reach its notification panel. */
class PushController extends ApiController
{
    public function store(Request $request)
    {
        $v = $request->validate([
            'token' => ['required', 'string', 'max:255', 'regex:/^(ExponentPushToken|ExpoPushToken)\[[^\]]+\]$/'],
            'platform' => 'nullable|in:android,ios',
            'device' => 'nullable|string|max:120',
        ], ['token.regex' => 'That is not a phone notification address.']);

        $c = $this->customer();
        // one row per phone: a phone that changes hands follows the account signed in on it now
        CustomerPushToken::updateOrCreate(['token' => $v['token']], [
            'customer_id' => $c->id,
            'personal_access_token_id' => $c->currentAccessToken()?->id,
            'platform' => $v['platform'] ?? null,
            'device' => $v['device'] ?? null,
            'last_seen_at' => now(),
        ]);

        return $this->ok(['registered' => true]);
    }
}
