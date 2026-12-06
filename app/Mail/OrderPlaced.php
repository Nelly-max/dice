<?php

namespace App\Mail;

use App\Http\Controllers\Web\Order\OrderController;
use App\Models\Customer\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * "Your order has been placed" email to the customer, sent once per order by
 * App\Services\OrderPayment\PaymentProcessingService::createOrder (with the SMS):
 * order number, items per shop, totals, payment and a link to the order in the Hub.
 * From config('mail.info') — info@smartmarket.co.ke unless MAIL_INFO_ADDRESS says otherwise.
 */
class OrderPlaced extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order) {}

    public function envelope(): Envelope
    {
        $info = config('mail.info');

        return new Envelope(
            from: new Address($info['address'], $info['name']),
            replyTo: [new Address($info['address'], $info['name'])],
            subject: 'Order ' . $this->order->order_id . ' placed — Smart Market',
        );
    }

    public function content(): Content
    {
        // the same figures as the order pages (items per shop, payment receipt)
        $data = app(OrderController::class)->details($this->order, withItems: true);
        $name = (string) ($this->order->customer?->name ?? '');

        return new Content(
            view: 'emails.order-placed',
            text: 'emails.order-placed-text',
            with: $data + [
                'firstName' => trim(strtok($name, ' ') ?: '') ?: 'there',
                'orderUrl' => route('hub.orders.show', $this->order),
                'infoEmail' => config('mail.info.address'),
                'cod' => ($this->order->payment_method ?? $data['invoice']?->payment_method) === 'cash-on-delivery',
            ],
        );
    }
}
