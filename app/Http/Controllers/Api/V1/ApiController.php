<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer\ApiCustomer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shared by the mobile API controllers.
 *
 * Success: {"data": ...} (and "meta" for lists). Failure: {"message": "...", "code": "..."}
 * with a 4xx/5xx status; validation errors keep Laravel's {"message", "errors"} (422).
 */
abstract class ApiController extends Controller
{
    protected function ok($data = null, array $meta = [], int $status = 200): JsonResponse
    {
        $body = ['data' => $data];
        if ($meta) {
            $body['meta'] = $meta;
        }

        return response()->json($body, $status);
    }

    protected function fail(string $message, int $status = 422, ?string $code = null, array $extra = []): JsonResponse
    {
        return response()->json(array_filter([
            'message' => $message,
            'code' => $code,
        ], fn ($v) => $v !== null) + $extra, $status);
    }

    protected function customer(): ?ApiCustomer
    {
        $user = class_exists(\Laravel\Sanctum\Sanctum::class) ? auth('sanctum')->user() : null;

        return $user instanceof ApiCustomer ? $user : null;
    }

    /**
     * Run one of the website's own JSON actions (cart, checkout, payments) so the app follows
     * exactly the same rules, and hand its answer back in the API's shape:
     * {"success": false, "message"...} becomes an error, anything else becomes {"data": ...}.
     */
    protected function relay(Response $response): JsonResponse
    {
        if ($response instanceof RedirectResponse) {
            // a website action that answers with a page: its flash message is the reason
            $message = (string) (session()->pull('error') ?: 'Something went wrong. Please try again.');
            session()->forget('_flash');

            return $this->fail($message, 409, 'action_failed');
        }

        $status = $response->getStatusCode();
        $body = $response instanceof JsonResponse ? $response->getData(true) : json_decode((string) $response->getContent(), true);
        $body = is_array($body) ? $body : [];

        $failed = $status >= 400 || (array_key_exists('success', $body) && $body['success'] === false);

        if ($failed) {
            $message = (string) ($body['message'] ?? 'Something went wrong. Please try again.');
            unset($body['success'], $body['message']);
            $code = $body['code'] ?? null;
            unset($body['code']);

            return $this->fail($message, $status >= 400 ? $status : 422, $code, $body ? ['details' => $body] : []);
        }

        unset($body['success']);

        return $this->ok($body, [], $status);
    }
}
