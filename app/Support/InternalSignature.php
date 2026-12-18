<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Signed calls between the hub and smartmarket (same file in both apps).
 *
 *   X-Pay-Timestamp: unix seconds
 *   X-Pay-Signature: hex HMAC-SHA256 of "{timestamp}.{raw body}" with HUB_PAY_SECRET
 *
 * A request is accepted only within 5 minutes of its timestamp, and each signature
 * only once (replays are refused).
 */
class InternalSignature
{
    public const WINDOW = 300;

    public static function secret(): string
    {
        return (string) config('hub.secret', '');
    }

    public static function sign(string $timestamp, string $body): string
    {
        return hash_hmac('sha256', $timestamp . '.' . $body, self::secret());
    }

    /** POST $payload as JSON, signed. */
    public static function post(string $url, array $payload, int $timeout = 15)
    {
        if (strlen(self::secret()) < 32) {
            throw new \RuntimeException('Set HUB_PAY_SECRET (at least 32 characters) in .env.');
        }

        $body = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $ts = (string) time();

        return Http::acceptJson()
            ->timeout($timeout)
            ->withHeaders([
                'X-Pay-Timestamp' => $ts,
                'X-Pay-Signature' => self::sign($ts, $body),
            ])
            ->withBody($body, 'application/json')
            ->post($url);
    }

    public static function valid(Request $request): bool
    {
        $secret = self::secret();
        $ts = (string) $request->header('X-Pay-Timestamp', '');
        $sig = (string) $request->header('X-Pay-Signature', '');

        if (strlen($secret) < 32 || !ctype_digit($ts) || strlen($sig) !== 64) {
            return false;
        }
        if (abs(time() - (int) $ts) > self::WINDOW) {
            return false;
        }
        if (!hash_equals(self::sign($ts, (string) $request->getContent()), $sig)) {
            return false;
        }

        // each signature works once
        return Cache::add('pay-sig:' . $sig, 1, self::WINDOW * 2);
    }
}
