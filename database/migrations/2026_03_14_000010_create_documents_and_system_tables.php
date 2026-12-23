<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->cascadeOnDelete();
            $table->foreignId('deal_closure_request_id')->nullable()->constrained('deal_closure_requests')->nullOnDelete();
            $table->foreignId('meeting_id')->nullable()->constrained('meetings')->nullOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();

            $table->string('file_name');
            $table->string('original_name');
            $table->string('file_path');
            $table->unsignedBigInteger('file_size_bytes');
            $table->string('mime_type');
            $table->string('file_extension', 20);
            $table->enum('category', ['proposal', 'contract', 'pricing', 'demo_notes', 'general'])->default('general');
            $table->timestamps();

            $table->index(['lead_id', 'category']);
        });

        Schema::create('crm_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->text('message');
            $table->string('type')->default('general'); 
            // meeting_booked, meeting_rescheduled, reschedule_requested, deal_submitted, deal_approved, deal_returned, dnc_alert, reminder, general
            $table->string('action_url')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->json('data')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at']);
        });

        Schema::create('integration_logs', function (Blueprint $table) {
            $table->id();
            $table->enum('service', ['google_calendar', 'zoom', 'slack', 'smtp']);
            $table->string('event_name');
            $table->enum('status', ['success', 'failure', 'retry']);
            $table->json('payload')->nullable();
            $table->json('response')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['service', 'status', 'created_at']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action'); // e.g. login, lead_created, dnc_added, dnc_removed, meeting_booked, deal_approved
            $table->string('entity_type')->nullable(); // Lead, Meeting, DealClosureRequest, DncRecord, etc.
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();

            $table->index(['entity_type', 'entity_id']);
            $table->index(['user_id', 'action']);
        });

        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('group')->default('general');
            $table->string('description')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('integration_logs');
        Schema::dropIfExists('crm_notifications');
        Schema::dropIfExists('documents');
    }
};
