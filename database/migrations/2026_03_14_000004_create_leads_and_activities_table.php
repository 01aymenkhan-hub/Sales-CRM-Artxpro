<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('business_name');
            $table->string('phone');
            $table->string('phone_normalized')->index();
            $table->string('client_name')->nullable();
            $table->string('email')->nullable()->index();
            $table->string('website')->nullable();
            $table->string('website_domain')->nullable()->index();
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->string('location')->nullable();
            $table->string('industry')->nullable();
            $table->string('lead_source')->nullable();
            $table->text('notes')->nullable();

            $table->foreignId('assigned_booker_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_closer_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('status')->default('new')->index();
            // Statuses: new, contacted, meeting_scheduled, meeting_completed, interested, follow_up_required,
            // demo_requested, demo_scheduled, proposal_requested, proposal_sent, negotiation,
            // closure_pending, deal_won, deal_lost, not_interested, dnc

            // Not Interested 2-Month Restriction fields
            $table->timestamp('not_interested_at')->nullable();
            $table->timestamp('not_interested_expires_at')->nullable()->index();
            $table->foreignId('not_interested_by')->nullable()->constrained('users')->nullOnDelete();

            // Booker 2-Month Ownership fields
            $table->timestamp('ownership_started_at')->nullable();
            $table->timestamp('ownership_expires_at')->nullable()->index();

            $table->timestamp('last_contact_date')->nullable();
            $table->timestamp('next_follow_up_date')->nullable();
            $table->boolean('is_archived')->default(false);

            $table->timestamps();

            // Composite indexes for fast duplicate matching and ownership queries
            $table->index(['phone_normalized', 'assigned_booker_id']);
            $table->index(['email', 'assigned_booker_id']);
            $table->index(['status', 'ownership_expires_at']);
        });

        Schema::create('lead_ownership_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete(); // Booker
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('reason'); // initial_import, manual_create, reassigned, two_month_expiry_released, transferred
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['lead_id', 'user_id']);
        });

        Schema::create('lead_import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete(); // Booker who imported
            $table->string('filename');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->unsignedInteger('duplicate_rows')->default(0);
            $table->unsignedInteger('dnc_blocked_rows')->default(0);
            $table->unsignedInteger('already_client_blocked_rows')->default(0);
            $table->unsignedInteger('not_interested_blocked_rows')->default(0);
            $table->unsignedInteger('error_rows')->default(0);
            $table->string('status')->default('completed'); // pending, completed, failed
            $table->json('column_mapping')->nullable();
            $table->json('error_log')->nullable();
            $table->timestamps();
        });

        Schema::create('lead_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('lead_import_batches')->cascadeOnDelete();
            $table->unsignedInteger('row_index');
            $table->json('raw_data')->nullable();
            $table->string('business_name')->nullable();
            $table->string('phone')->nullable();
            $table->enum('status', ['imported', 'duplicate', 'dnc_blocked', 'already_client_blocked', 'not_interested_blocked', 'error']);
            $table->text('failure_reason')->nullable();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->timestamps();

            $table->index(['batch_id', 'status']);
        });

        Schema::create('contact_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('activity_type', ['call', 'email', 'note', 'status_change', 'whatsapp', 'other'])->default('call');
            $table->string('outcome')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('contact_date')->useCurrent();
            $table->timestamps();

            $table->index(['lead_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_activities');
        Schema::dropIfExists('lead_import_rows');
        Schema::dropIfExists('lead_import_batches');
        Schema::dropIfExists('lead_ownership_histories');
        Schema::dropIfExists('leads');
    }
};
