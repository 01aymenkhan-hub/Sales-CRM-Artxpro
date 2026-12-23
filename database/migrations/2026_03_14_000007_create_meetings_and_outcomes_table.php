<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('booked_by_id')->constrained('users')->cascadeOnDelete(); // Meeting Booker (attribution)
            $table->foreignId('closer_id')->constrained('users')->cascadeOnDelete(); // Assigned Closer (attendee)
            $table->foreignId('sales_head_id')->nullable()->constrained('users')->nullOnDelete(); // Sales Head (attendee)
            
            $table->string('title');
            $table->text('agenda')->nullable();
            $table->text('notes')->nullable();

            $table->dateTime('scheduled_start_utc')->index();
            $table->dateTime('scheduled_end_utc')->index();
            $table->unsignedSmallInteger('duration_minutes')->default(60);

            $table->string('client_timezone')->default('UTC');
            $table->string('closer_timezone')->default('UTC');

            $table->enum('status', ['confirmed', 'rescheduled', 'completed', 'cancelled'])->default('confirmed')->index();
            $table->boolean('is_first_meeting')->default(true);

            // Zoom Integration details
            $table->string('zoom_meeting_id')->nullable();
            $table->text('zoom_join_url')->nullable();
            $table->text('zoom_start_url')->nullable();
            $table->enum('zoom_status', ['pending', 'created', 'failed'])->default('pending');
            $table->text('zoom_error')->nullable();

            // Google Calendar Sync details
            $table->string('google_event_id_closer')->nullable();
            $table->string('google_event_id_saleshead')->nullable();
            $table->string('google_event_id_booker')->nullable();
            $table->enum('google_sync_status', ['pending', 'synced', 'failed'])->default('pending');
            $table->text('google_sync_error')->nullable();

            $table->text('cancellation_reason')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index(['closer_id', 'scheduled_start_utc']);
            $table->index(['booked_by_id', 'status']);
        });

        Schema::create('meeting_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->enum('overall_status', [
                'meeting_held',
                'client_no_show',
                'closer_did_not_join',
                'sales_head_did_not_join',
                'rescheduled',
                'cancelled'
            ]);
            $table->boolean('closer_attended')->default(false);
            $table->boolean('sales_head_attended')->default(false);
            $table->boolean('client_attended')->default(false);
            $table->foreignId('recorded_by')->constrained('users')->cascadeOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('meeting_outcomes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('closer_id')->constrained('users')->cascadeOnDelete();
            $table->enum('outcome', [
                'interested',
                'not_interested',
                'follow_up_required',
                'demo_requested',
                'proposal_requested',
                'negotiation',
                'deal_won',
                'deal_lost',
                'client_no_show',
                'client_requested_reschedule'
            ]);
            $table->text('outcome_notes');
            $table->text('client_feedback')->nullable();
            $table->string('next_action')->nullable();
            $table->dateTime('next_follow_up_at')->nullable();
            $table->timestamp('recorded_at')->useCurrent();
            $table->timestamps();

            $table->index(['lead_id', 'recorded_at']);
        });

        Schema::create('rescheduling_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete(); // Booker
            $table->dateTime('requested_start_utc');
            $table->dateTime('requested_end_utc');
            $table->string('client_timezone')->default('UTC');
            $table->text('reason');
            $table->enum('status', [
                'pending_admin',
                'admin_approved',
                'admin_declined',
                'admin_suggested_alternative',
                'booker_accepted_alternative',
                'booker_declined_alternative'
            ])->default('pending_admin');
            $table->dateTime('admin_suggested_start_utc')->nullable();
            $table->dateTime('admin_suggested_end_utc')->nullable();
            $table->text('admin_response_notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['meeting_id', 'status']);
        });

        Schema::create('meeting_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->enum('reminder_type', ['24_hours', '30_minutes']);
            $table->dateTime('scheduled_at_utc');
            $table->enum('status', ['pending', 'sent', 'cancelled'])->default('pending');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['meeting_id', 'reminder_type', 'status']);
            $table->index(['status', 'scheduled_at_utc']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_reminders');
        Schema::dropIfExists('rescheduling_requests');
        Schema::dropIfExists('meeting_outcomes');
        Schema::dropIfExists('meeting_attendances');
        Schema::dropIfExists('meetings');
    }
};
