<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent when someone applies to be a rider (Hub\RiderController@apply): a short note that the
 * application was received and is being reviewed. The terms, the M-Pesa number and the rider
 * account come in the hub's activation email on approval.
 * From config('mail.team') — team@smartmarket.co.ke unless MAIL_TEAM_ADDRESS says otherwise.
 */
class RiderWelcome extends Mailable
{
    use Queueable, SerializesModels;

    public const SERVICE_FEE_PERCENT = 10;

    public function __construct(
        public string $name,
        public ?string $riderAccount,
        public ?string $mpesaNumber,
    ) {}

    public function envelope(): Envelope
    {
        $team = config('mail.team');

        return new Envelope(
            from: new Address($team['address'], $team['name']),
            replyTo: [new Address($team['address'], $team['name'])],
            subject: 'We have received your rider application',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.rider-welcome',
            text: 'emails.rider-welcome-text',
            with: [
                'firstName' => trim(strtok($this->name, ' ')) ?: $this->name,
                'fee' => self::SERVICE_FEE_PERCENT,
                'keep' => 100 - self::SERVICE_FEE_PERCENT,
                'teamEmail' => config('mail.team.address'),
                'hubUrl' => route('hub.account.rider.index'),
                'termsUrl' => url('/terms'),
            ],
        );
    }
}
