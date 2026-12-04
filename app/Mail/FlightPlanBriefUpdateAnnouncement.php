<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * Product update: faster scanned-page reading in Flight Plan Brief and delay reporting.
 * Each recipient's copy carries their own unsubscribe link and one-click unsubscribe
 * headers; a review copy without a recipient account links to the profile preferences.
 */
class FlightPlanBriefUpdateAnnouncement extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 120, 300, 600];

    public function __construct(public string $recipientName, public ?string $unsubscribeUrl = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address('crewcompass@gmail.com', 'Dave')],
            subject: 'Flight Plan Brief loads scanned pages faster, and delay reports build as the delay happens',
        );
    }

    public function headers(): Headers
    {
        if ($this->unsubscribeUrl === null) {
            return new Headers;
        }

        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->unsubscribeUrl.'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.flight-plan-brief-update-announcement',
            with: [
                'preferencesUrl' => $this->unsubscribeUrl ?? route('profile.edit').'#email-preferences',
            ],
        );
    }

    /**
     * @return array<int, never>
     */
    public function attachments(): array
    {
        return [];
    }
}
