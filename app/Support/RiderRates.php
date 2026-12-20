<?php

namespace App\Support;

use App\Models\ProductVariables\DistanceCost;

/**
 * What a rider earns per delivery distance, for the Finance page (web Hub/finance, the app's
 * team/finance through Api\V1\CrewController@finance).
 *
 * The delivery fee comes from the same distance bands checkout charges (product_variables
 * distance_costs: distance_from – distance_to, unit km or m, cost; Web\Cart\CheckoutController::
 * calculateGeneralDelivery). Smart Market keeps config smartmarket.rider_deduction_percent of it
 * (Hub\FinanceController), the rest is the rider's.
 */
class RiderRates
{
    public static function rate(): float
    {
        return (float) config('smartmarket.rider_deduction_percent', 10);
    }

    /** [['range' => '0 – 2 km', 'fee' => 100.0, 'deduction' => 10.0, 'earn' => 90.0], ...] nearest first */
    public static function bands(): array
    {
        try {
            $rows = DistanceCost::query()->get(['distance_from', 'distance_to', 'unit', 'cost']);
        } catch (\Throwable $e) {
            report($e);
            return [];
        }

        $rate = self::rate();
        $metres = fn ($u) => in_array(strtolower(trim((string) $u)), ['m', 'meter', 'meters', 'metre', 'metres'], true);
        $num = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');

        return $rows
            ->sortBy(fn ($b) => (float) $b->distance_from / ($metres($b->unit) ? 1000 : 1))
            ->map(function ($b) use ($rate, $metres, $num) {
                $fee = round((float) $b->cost, 2);
                $deduction = round($fee * $rate / 100, 2);
                $unit = $metres($b->unit) ? 'm' : 'km';

                return [
                    'range' => $num($b->distance_from) . ' – ' . $num($b->distance_to) . ' ' . $unit,
                    'fee' => $fee,
                    'deduction' => $deduction,
                    'earn' => round($fee - $deduction, 2),
                ];
            })
            ->values()
            ->all();
    }
}
