<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Web\BookingController;
use App\Support\Api\Reuse;
use App\Support\Bookings;
use Illuminate\Http\Request;

/**
 * The customer's Airbnb stays and Home City viewings (customer DB: bookings, booking_events).
 *
 *   GET  /bookings                      ?status=&page=
 *   GET  /bookings/{reference}          one booking with its history
 *   POST /bookings/{reference}/cancel   reason?
 */
class BookingsController extends ApiController
{
    public function index(Request $request)
    {
        if (!Bookings::ready()) {
            return $this->ok([], ['page' => 1, 'has_more' => false, 'statuses' => $this->statuses()]);
        }
        $customer = $this->customer();
        $status = array_key_exists($request->query('status'), Bookings::STATUSES) ? $request->query('status') : '';
        $key = Bookings::phoneKey($customer->phone_number);

        $page = Bookings::db()->table('bookings')
            ->where(fn ($q) => $q->where('customer_id', $customer->id)->when(strlen($key) === 9, fn ($q) => $q->orWhere('customer_phone', 'like', '%' . $key)))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByRaw("case when status in ('pending','confirmed') then 0 else 1 end")
            ->orderByDesc('id')
            ->simplePaginate(20);

        return $this->ok(
            collect($page->items())->map(fn ($b) => $this->shape($b))->values(),
            ['page' => $page->currentPage(), 'has_more' => $page->hasMorePages(), 'statuses' => $this->statuses()],
        );
    }

    public function show(Request $request, BookingController $web, string $reference)
    {
        try {
            $b = Reuse::call($web, 'mine', $request, $reference);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return $this->fail('Booking not found.', 404, 'not_found');
        }
        $events = Bookings::db()->table('booking_events')->where('booking_id', $b->id)->orderBy('id')->get();

        return $this->ok($this->shape($b) + [
            'events' => $events->map(fn ($e) => ['action' => $e->action, 'by' => $e->by_name ?? null, 'note' => $e->note ?? null, 'at' => optional($e->created_at)->toString() ?? (string) $e->created_at])->values(),
            'notes' => $b->notes,
            'host_phone' => $b->business_phone,
        ]);
    }

    public function cancel(Request $request, string $reference)
    {
        try {
            $response = app()->call([app(BookingController::class), 'cancel'], ['reference' => $reference]);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return $this->fail('Booking not found.', 404, 'not_found');
        }
        if (session()->pull('success')) {
            session()->forget('_flash.new');

            return $this->ok(['message' => 'Your booking is cancelled.']);
        }

        return $this->relay($response);
    }

    private function shape(object $b): array
    {
        $s = Bookings::STATUSES[$b->status] ?? [ucfirst((string) $b->status), null, '#64748b'];

        return [
            'reference' => $b->reference,
            'kind' => $b->kind,                       // stay | viewing
            'subdivision' => $b->subdivision,         // airbnb | homecity
            'title' => $b->property_title,
            'unit' => trim(($b->unit_label ?? '') . ($b->unit_number ? ' ' . $b->unit_number : '')) ?: null,
            'host' => $b->business_name,
            'when' => Bookings::when($b),
            'check_in' => $b->check_in,
            'check_out' => $b->check_out,
            'viewing_at' => $b->viewing_at,
            'guests' => (int) $b->guests,
            'nights' => $b->nights !== null ? (int) $b->nights : null,
            'amount' => (float) $b->amount,
            'status' => $b->status,
            'status_label' => $s[0],
            'status_color' => $s[2],
            'payment' => Bookings::PAYMENT[$b->payment_status] ?? $b->payment_status,
            'cancellable' => Bookings::cancellable($b),
            'stay_id' => $b->subdivision === 'airbnb' && $b->property_id && $b->unit_key ? $b->property_id . '-' . $b->unit_key : null,
            'listing_id' => $b->subdivision === 'homecity' ? $b->listing_id : null,
            'created_at' => (string) $b->created_at,
        ];
    }

    private function statuses(): array
    {
        return collect(Bookings::STATUSES)->map(fn ($s, $key) => ['key' => $key, 'label' => $s[0], 'color' => $s[2]])->values()->all();
    }
}
