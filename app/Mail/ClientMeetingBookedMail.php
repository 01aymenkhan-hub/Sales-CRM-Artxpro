<?php

namespace App\Mail;

use App\Models\Meeting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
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
        $modeTag = $this->meeting->isPhysical() ? 'In-Person Meeting' : 'Online Meeting';

        return new Envelope(
            subject: "Meeting Confirmed with ArtxPro ({$modeTag}) — {$this->meeting->title}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.client_meeting_booked',
        );
    }
}
