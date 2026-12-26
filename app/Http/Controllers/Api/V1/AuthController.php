<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Customer\ApiCustomer;
use App\Services\Auth\CustomerRegistrar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Sign-in for the mobile app (Laravel Sanctum bearer tokens), and the account itself.
 *
 *   POST   /auth/login              email or account number + password    -> token
 *   POST   /auth/register           new account                           -> token
 *   POST   /auth/password/forgot    email: a 6-character code by email (10 minutes)
 *   POST   /auth/password/verify    email + code                          -> reset_token
 *   POST   /auth/password/reset     email + reset_token + new password (signs out everywhere)
 *   GET    /auth/me                 the signed-in customer
 *   POST   /auth/refresh            a new token for this phone (the old one stops working)
 *   POST   /auth/logout             this phone
 *   POST   /auth/logout-all         every phone signed in to this account
 *   PUT    /account                 name, phone, email, gender, date of birth
 *   POST   /account/photo           profile photo (multipart "photo")
 *   PUT    /account/password        current + new password (other phones are signed out)
 *   DELETE /account                 password: closes the account (App Store / Play rule)
 *
 * A token lasts config('mobile.token_days') days; the app renews it with /auth/refresh.
 */
class AuthController extends ApiController
{
    public function login(Request $request)
    {
        if (!trait_exists(\Laravel\Sanctum\HasApiTokens::class)) {
            // composer require laravel/sanctum has not been run on this server yet
            return $this->fail('Signing in on the app is not available yet. Please try again later.', 503, 'auth_unavailable');
        }

        $data = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $login = trim($data['login']);
        $key = 'api-login:' . sha1(mb_strtolower($login)) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'login' => ['Too many attempts. Please try again in ' . RateLimiter::availableIn($key) . ' seconds.'],
            ]);
        }

        $customer = ApiCustomer::query()
            ->where(fn ($q) => $q->whereRaw('LOWER(email) = ?', [mb_strtolower($login)])->orWhere('account', $login))
            ->first();

        if (!$customer || !Hash::check($data['password'], $customer->password)) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages([
                'login' => ['The email / account number or password is not correct.'],
            ]);
        }

        if ($customer->status !== 'active') {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['login' => ['Your account is not active. Please contact Smart Market.']]);
        }

        RateLimiter::clear($key);

        return $this->ok($this->session($customer, $data['device_name'] ?? null));
    }

    public function register(Request $request, CustomerRegistrar $registrar)
    {
        if (!trait_exists(\Laravel\Sanctum\HasApiTokens::class)) {
            // composer require laravel/sanctum has not been run on this server yet
            return $this->fail('Signing in on the app is not available yet. Please try again later.', 503, 'auth_unavailable');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:customer.customer_accounts,email'],
            'phone_number' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ]{9,15}$/'],
            'gender' => ['nullable', 'string', 'in:male,female'],
            'date_of_birth' => ['nullable', 'date', 'after:1900-01-01', 'before_or_equal:' . now()->subYears(10)->toDateString()],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
            'device_name' => ['nullable', 'string', 'max:100'],
            'accept_terms' => ['accepted'],
        ], [
            'date_of_birth.before_or_equal' => 'You must be at least 10 years old to register.',
            'accept_terms.accepted' => 'Please accept the terms and privacy policy.',
            'phone_number.regex' => 'Enter a valid phone number, e.g. 0712 345 678.',
        ]);

        $key = 'api-register:' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return $this->fail('Too many sign-ups from this network. Please try again later.', 429, 'too_many');
        }
        RateLimiter::hit($key, 3600);

        try {
            $customer = $registrar->register($data);
        } catch (\Throwable $e) {
            Log::error('Mobile registration failed', ['error' => $e->getMessage()]);

            return $this->fail('We could not create your account. Please try again.', 500, 'register_failed');
        }

        return $this->ok($this->session($customer, $data['device_name'] ?? null), [], 201);
    }

    public function me(Request $request)
    {
        return $this->ok($this->profile($this->customer()));
    }

    public function refresh(Request $request)
    {
        $customer = $this->customer();
        $current = $customer->currentAccessToken();
        $name = $current->name ?? 'Smart Market app';

        $session = $this->session($customer, $name);
        $current?->delete();

        return $this->ok($session);
    }

    public function logout(Request $request)
    {
        $token = $this->customer()?->currentAccessToken();
        // this phone stops getting notifications with the sign-in
        if ($token) \App\Models\Customer\CustomerPushToken::where('personal_access_token_id', $token->id)->delete();
        $token?->delete();

        return $this->ok(['signed_out' => true]);
    }

    public function logoutAll(Request $request)
    {
        if ($c = $this->customer()) \App\Models\Customer\CustomerPushToken::where('customer_id', $c->id)->delete();
        $this->customer()?->tokens()->delete();

        return $this->ok(['signed_out' => true]);
    }

    /* ------------------------------------------------------------- password reset */

    public function forgot(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $email = mb_strtolower(trim($data['email']));

        $key = 'api-reset-send:' . sha1($email);
        if (RateLimiter::tooManyAttempts($key, 5) || RateLimiter::tooManyAttempts('api-reset-ip:' . $request->ip(), 20)) {
            return $this->fail('Too many requests. Please try again later.', 429, 'too_many');
        }
        RateLimiter::hit($key, 3600);
        RateLimiter::hit('api-reset-ip:' . $request->ip(), 3600);

        $customer = ApiCustomer::query()->whereRaw('LOWER(email) = ?', [$email])->where('status', 'active')->first();

        // the same answer whether or not the email has an account (no account discovery)
        if ($customer) {
            $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }

            Cache::put('api-reset-code:' . sha1($email), ['hash' => Hash::make($code), 'tries' => 0], now()->addMinutes(10));

            try {
                Mail::raw(
                    "Your Smart Market verification code is: {$code}\n\n"
                    . "Enter it in the Smart Market app to choose a new password. It expires in 10 minutes.\n\n"
                    . "If you did not ask for this, you can ignore this email.\n\nSmart Market",
                    function ($message) use ($customer) {
                        $from = config('mail.info', ['address' => config('mail.from.address'), 'name' => 'Smart Market']);
                        $message->from($from['address'], $from['name'] ?? 'Smart Market')
                            ->to($customer->email)
                            ->subject('Your Smart Market verification code');
                    }
                );
            } catch (\Throwable $e) {
                report($e);
                Cache::forget('api-reset-code:' . sha1($email));

                return $this->fail('We could not send the code right now. Please try again shortly.', 503, 'mail_failed');
            }
        }

        return $this->ok(['sent' => true, 'expires_in' => 600]);
    }

    public function verifyCode(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'code' => ['required', 'string', 'size:6'],
        ]);
        $email = mb_strtolower(trim($data['email']));
        $cacheKey = 'api-reset-code:' . sha1($email);
        $saved = Cache::get($cacheKey);

        if (!is_array($saved)) {
            return $this->fail('This code has expired. Please ask for a new one.', 422, 'code_expired');
        }

        if (($saved['tries'] ?? 0) >= 5) {
            Cache::forget($cacheKey);

            return $this->fail('Too many wrong codes. Please ask for a new one.', 422, 'code_expired');
        }

        if (!Hash::check(strtoupper(trim($data['code'])), $saved['hash'])) {
            $saved['tries'] = ($saved['tries'] ?? 0) + 1;
            Cache::put($cacheKey, $saved, now()->addMinutes(10));

            return $this->fail('That code is not correct.', 422, 'code_wrong');
        }

        Cache::forget($cacheKey);
        $token = Str::random(64);
        Cache::put('api-reset-token:' . sha1($email), Hash::make($token), now()->addMinutes(15));

        return $this->ok(['reset_token' => $token]);
    }

    public function reset(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'reset_token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
        ]);
        $email = mb_strtolower(trim($data['email']));
        $saved = Cache::get('api-reset-token:' . sha1($email));

        if (!$saved || !Hash::check($data['reset_token'], $saved)) {
            return $this->fail('This reset has expired. Please start again.', 422, 'reset_expired');
        }

        $customer = ApiCustomer::query()->whereRaw('LOWER(email) = ?', [$email])->where('status', 'active')->first();
        if (!$customer) {
            return $this->fail('This reset has expired. Please start again.', 422, 'reset_expired');
        }

        $customer->password = Hash::make($data['password']);
        $customer->save();
        Cache::forget('api-reset-token:' . sha1($email));

        // a new password signs the account out on every phone
        $customer->tokens()->delete();

        return $this->ok(['reset' => true]);
    }

    /* ------------------------------------------------------------- the account */

    public function updateProfile(Request $request)
    {
        $customer = $this->customer();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9 \'.-]+$/'],
            // same rule as the Hub's profile form (ProfileController::update)
            'username' => ['nullable', 'string', 'max:15', 'regex:/^[A-Za-z0-9 ]+$/'],
            'phone_number' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ]{9,15}$/'],
            'email' => ['required', 'email', 'max:255', 'unique:customer.customer_accounts,email,' . $customer->id],
            'gender' => ['nullable', 'in:male,female'],
            'date_of_birth' => ['nullable', 'date', 'after:1900-01-01', 'before_or_equal:' . now()->subYears(10)->toDateString()],
        ]);

        $customer->fill(collect($data)->except('username')->all());
        if ($request->has('username')) {
            $customer->username = $data['username'] ?? null;
        }
        $customer->save();

        return $this->ok($this->profile($customer->fresh()));
    }

    public function updatePhoto(Request $request)
    {
        $customer = $this->customer();
        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'photo.max' => 'The photo can be at most 5 MB.',
        ]);

        // the same folder and clean-up as the Hub's profile page
        $path = \App\Support\Api\Reuse::call(
            app(\App\Http\Controllers\Web\Hub\ProfileController::class),
            'storeProfilePhoto',
            $request->file('photo'),
            $customer
        );
        $customer->profile_image = $path;
        $customer->save();

        return $this->ok($this->profile($customer->fresh()));
    }

    public function changePassword(Request $request)
    {
        $customer = $this->customer();
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', Password::min(8), 'different:current_password'],
        ]);

        if (!Hash::check($data['current_password'], $customer->password)) {
            throw ValidationException::withMessages(['current_password' => ['Your current password is not correct.']]);
        }

        $customer->password = Hash::make($data['password']);
        $customer->save();

        // other phones are signed out; this one stays signed in
        $currentId = $customer->currentAccessToken()?->id;
        $customer->tokens()->when($currentId, fn ($q) => $q->where('id', '!=', $currentId))->delete();

        return $this->ok(['changed' => true]);
    }

    public function destroy(Request $request)
    {
        $customer = $this->customer();
        $data = $request->validate(['password' => ['required', 'string']]);

        if (!Hash::check($data['password'], $customer->password)) {
            throw ValidationException::withMessages(['password' => ['Your password is not correct.']]);
        }

        // past orders stay for the shops' and the law's records; the account can no longer be used
        $customer->tokens()->delete();
        // personal details go; the email is freed so it can sign up again later
        $customer->forceFill([
            'status' => 'closed',
            'email' => 'closed-' . strtolower((string) $customer->account) . '-' . $customer->id . '@closed.invalid',
            'phone_number' => null,
            'profile_image' => null,
            'date_of_birth' => null,
            'remember_token' => null,
        ])->save();
        $customer->delete();   // soft delete (CustomerAccount uses SoftDeletes)

        Log::info('Customer closed their account from the app', ['account' => $customer->account]);

        return $this->ok(['deleted' => true]);
    }

    /* ------------------------------------------------------------- helpers */

    /** a new token for this phone + the profile */
    private function session(ApiCustomer $customer, ?string $device): array
    {
        $cartNotices = $this->adoptGuestCart($customer);

        $expires = now()->addDays(max(1, (int) config('mobile.token_days', 60)));
        $token = $customer->createToken(mb_substr($device ?: 'Smart Market app', 0, 100), ['app'], $expires);

        return [
            'token' => $token->plainTextToken,
            'expires_at' => $expires->toIso8601String(),
            'customer' => $this->profile($customer),
            // the cart's delivery location (saved on the account): a phone without one takes it
            'delivery_location' => app(\App\Services\DeliveryLocationService::class)->details(request()),
            // e.g. "Your Home Market items from Naivas were replaced with the ones you just added."
            'cart_notices' => $cartNotices,
        ];
    }

    /**
     * What this phone put in the cart before signing in moves onto the account, exactly like the
     * website's login (Auth\AuthController), through App\Support\CartMerge: the same item gets the
     * quantities added together, and within a subdivision the shop just shopped from wins.
     * The phone's session is MobileSession's per-device session.
     */
    private function adoptGuestCart(ApiCustomer $customer): array
    {
        try {
            $sessionId = session()->getId();
            $notices = $sessionId ? \App\Support\CartMerge::adoptGuest($sessionId, (int) $customer->id) : [];

            // the delivery location follows the account (DeliveryLocationService::signedIn); the
            // customer guard is set for the rest of this request so it is saved on the account
            \Illuminate\Support\Facades\Auth::guard('customer')->setUser($customer);
            app(\App\Services\DeliveryLocationService::class)->signedIn(request());

            return $notices;
        } catch (\Throwable $e) {
            report($e);   // signing in never fails because of the cart

            return [];
        }
    }

    private function profile(ApiCustomer $c): array
    {
        $photo = $c->profile_image
            ? (preg_match('#^https?://#', $c->profile_image) ? $c->profile_image : rtrim((string) config('app.media_url'), '/') . '/' . ltrim($c->profile_image, '/'))
            : null;

        return [
            'account' => $c->account,
            'uuid' => $c->uuid,
            'name' => $c->name,
            'email' => $c->email,
            'phone_number' => $c->phone_number,
            'gender' => $c->gender,
            'date_of_birth' => $c->date_of_birth?->toDateString(),
            'photo' => $photo,
            'username' => $c->username,
            'member_since' => $c->created_at?->toIso8601String(),
            // the chips and shortcuts on the Hub's account page: rider, marketer, professional
            'roles' => $this->roles($c),
        ];
    }

    /** the customer's team accounts, with their status (null = none yet) */
    private function roles(ApiCustomer $c): array
    {
        $find = fn (string $model) => rescue(fn () => class_exists($model) ? $model::where('customer_id', $c->id)->first() : null, null, false);
        $rider = $find(\App\Models\Hub\Rider::class);
        $marketer = $find(\App\Models\Hub\Marketer::class);
        $pro = $find(\App\Models\Hub\Professional::class);

        return [
            'rider' => $rider ? ['status' => (string) ($rider->account_status ?: 'active')] : null,
            'marketer' => $marketer ? ['status' => 'active'] : null,
            'professional' => $pro ? [
                'status' => (string) $pro->account_status,
                'label' => \App\Support\Professionals::STATUSES[$pro->account_status][0] ?? ucfirst((string) $pro->account_status),
            ] : null,
        ];
    }
}
