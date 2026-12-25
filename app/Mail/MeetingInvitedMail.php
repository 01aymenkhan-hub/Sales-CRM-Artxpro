<?php

namespace App\Mail;

use App\Models\Meeting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MeetingInvitedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Meeting $meeting,
        public string $recipientName,
        public string $recipientRole = 'Team Member'
    ) {}

    public function envelope(): Envelope
    {
        $company = $this->meeting->lead?->business_name ?? 'Client';
        $title = trim((string) $this->meeting->title);
        $label = ($title !== '' && stripos($title, $company) === false)
            ? "{$title} — {$company}"
            : ($title ?: $company);

        $fromAddress = (string) config('mail.from.address', 'noreply@artxpro.com');
        $fromName = (string) config('mail.from.name', 'SalesCRM ArtxPro');

        return new Envelope(
            from: new Address($fromAddress, $fromName ?: 'SalesCRM ArtxPro'),
            subject: "Meeting Invitation: {$label}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.meeting_invited',
        );
    }
}
