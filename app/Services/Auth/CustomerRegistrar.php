<?php

namespace App\Services\Auth;

use App\Models\Customer\ApiCustomer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Creates a customer account for the mobile app with the same account number scheme as the
 * website's sign-up (Auth\AuthController@register): month letter + 3-digit monthly sequence
 * + "A" + year code, e.g. S001A02. The monthly counter row is locked so two sign-ups at the
 * same moment never get the same number.
 */
class CustomerRegistrar
{
    private const MONTH_CODES = [
        1 => 'S', 2 => 'Q', 3 => 'R', 4 => 'H', 5 => 'T', 6 => 'U',
        7 => 'V', 8 => 'W', 9 => 'X', 10 => 'N', 11 => 'Y', 12 => 'P',
    ];

    public function register(array $data): ApiCustomer
    {
        return DB::connection('customer')->transaction(function () use ($data) {
            $connection = DB::connection('customer');
            $now = now();
            $yearCode = str_pad((string) ($now->year - 2025), 2, '0', STR_PAD_LEFT);

            $connection->table('account_monthly_counter')->insertOrIgnore([
                'year' => $now->year,
                'month' => $now->month,
                'last_sequence' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $counter = $connection->table('account_monthly_counter')
                ->where('year', $now->year)
                ->where('month', $now->month)
                ->lockForUpdate()
                ->first();

            if (!$counter) {
                throw new \RuntimeException('Unable to retrieve monthly account counter.');
            }

            $sequence = $counter->last_sequence + 1;
            if ($sequence > 999) {
                throw new \RuntimeException('Monthly account registration limit reached.');
            }

            $connection->table('account_monthly_counter')
                ->where('id', $counter->id)
                ->update(['last_sequence' => $sequence, 'updated_at' => $now]);

            return ApiCustomer::create([
                'account' => self::MONTH_CODES[$now->month] . str_pad((string) $sequence, 3, '0', STR_PAD_LEFT) . 'A' . $yearCode,
                'name' => $data['name'],
                'email' => $data['email'],
                'phone_number' => $data['phone_number'],
                'gender' => $data['gender'] ?? null,
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'password' => Hash::make($data['password']),
                'status' => 'active',
            ]);
        });
    }
}
