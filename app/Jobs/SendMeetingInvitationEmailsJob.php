<?php

namespace App\Jobs;

use App\Mail\ClientMeetingBookedMail;
use App\Mail\MeetingInvitedMail;
use App\Models\Meeting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Dispatches branded meeting emails to:
 * 1) Sales Head (mandatory attendee)
 * 2) Sales Person
 * 3) All external invited team members (Developer, Marketing, etc.) with client brief + agenda + link/map
 * 4) Client (meeting confirmation with time, location/link, and agenda)
 */
class SendMeetingInvitationEmailsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(public int $meetingId)
    {
    }

    public function handle(): void
    {
        $meeting = Meeting::with(['lead', 'salesPerson', 'closer', 'salesHead', 'invitees'])
            ->find($this->meetingId);

        if (!$meeting || $meeting->status === 'cancelled') {
            return;
        }

        $sentInternal = [];

        // 1. Sales Head (mandatory)
        if ($meeting->salesHead && filter_var($meeting->salesHead->email, FILTER_VALIDATE_EMAIL)) {
            $email = strtolower(trim($meeting->salesHead->email));
            $sentInternal[$email] = ['name' => $meeting->salesHead->name, 'role' => 'Sales Head'];
        }

        // 2. Sales Person
        $sp = $meeting->salesPerson ?? $meeting->closer;
        if ($sp && filter_var($sp->email, FILTER_VALIDATE_EMAIL)) {
            $email = strtolower(trim($sp->email));
            if (!isset($sentInternal[$email])) {
                $sentInternal[$email] = ['name' => $sp->name, 'role' => 'Sales Person'];
            }
        }

        // 3. Invited Members (Developer, Marketing, Designer, etc.)
        foreach ($meeting->invitees as $invitee) {
            if (!filter_var($invitee->email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $email = strtolower(trim($invitee->email));
            if (!isset($sentInternal[$email])) {
                $sentInternal[$email] = [
                    'name' => $invitee->name ?: 'Team Member',
                    'role' => $invitee->role_label ?: 'Invited Member',
                    'invitee_model' => $invitee,
                ];
            }
        }

        foreach ($sentInternal as $email => $meta) {
            try {
                Mail::to($email)->send(new MeetingInvitedMail($meeting, $meta['name'], $meta['role']));
                if (!empty($meta['invitee_model'])) {
                    $meta['invitee_model']->update(['notified_at' => now()]);
                }
            } catch (\Throwable $e) {
                Log::warning("Failed to send meeting invite email to {$email}: " . $e->getMessage());
            }
        }

        // 4. Client Meeting Confirmation Email
        $clientEmail = trim((string) ($meeting->lead?->email ?? ''));
        if ($clientEmail !== '' && filter_var($clientEmail, FILTER_VALIDATE_EMAIL)) {
            try {
                Mail::to($clientEmail)->send(new ClientMeetingBookedMail($meeting));
            } catch (\Throwable $e) {
                Log::warning("Failed to send client meeting confirmation to {$clientEmail}: " . $e->getMessage());
            }
        }
    }
}
