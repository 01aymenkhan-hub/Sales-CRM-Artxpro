<?php

namespace App\Mail;

use App\Models\Meeting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ClientMeetingBookedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Meeting $meeting
    ) {}

    public function envelope(): Envelope
    {
        $title = trim((string) $this->meeting->title) ?: 'Consultation';
        $fromAddress = (string) config('mail.from.address', 'noreply@artxpro.com');
        $fromName = (string) config('mail.from.name', 'SalesCRM ArtxPro');

        return new Envelope(
            from: new Address($fromAddress, $fromName ?: 'SalesCRM ArtxPro'),
            subject: "Meeting Confirmed: {$title} — ArtxPro",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.client_meeting_booked',
        );
    }
}
