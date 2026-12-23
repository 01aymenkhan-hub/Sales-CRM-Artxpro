<?php

namespace App\Mail;

use App\Models\Meeting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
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
        $modeTag = $this->meeting->isPhysical() ? 'Physical Meeting' : 'Online Meeting';
        $company = $this->meeting->lead?->business_name ?? 'Client';

        return new Envelope(
            subject: "[SalesCRM ArtxPro] {$modeTag} Invitation: {$company} — {$this->meeting->title}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.meeting_invited',
        );
    }
}
