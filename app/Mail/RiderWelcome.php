<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Welcome email to a new rider, sent when they apply (Hub\RiderController@apply):
 * what happens next, the rider terms in short (incl. the 10% service fee) and how payment works.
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
            subject: 'Welcome to Smart Market Riders',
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
