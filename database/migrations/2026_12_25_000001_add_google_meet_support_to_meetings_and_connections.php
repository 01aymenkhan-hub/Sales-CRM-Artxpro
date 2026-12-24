<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Extend user_calendar_connections for unified Google Calendar + Google Meet OAuth state
        if (Schema::hasTable('user_calendar_connections')) {
            Schema::table('user_calendar_connections', function (Blueprint $table) {
                if (!Schema::hasColumn('user_calendar_connections', 'granted_scopes')) {
                    $table->text('granted_scopes')->nullable()->after('calendar_id');
                }
                if (!Schema::hasColumn('user_calendar_connections', 'calendar_authorized')) {
                    $table->boolean('calendar_authorized')->default(false)->after('granted_scopes');
                }
                if (!Schema::hasColumn('user_calendar_connections', 'meet_authorized')) {
                    $table->boolean('meet_authorized')->default(false)->after('calendar_authorized');
                }
                if (!Schema::hasColumn('user_calendar_connections', 'reauthorization_required')) {
                    $table->boolean('reauthorization_required')->default(false)->after('meet_authorized');
                }
                if (!Schema::hasColumn('user_calendar_connections', 'last_tested_at')) {
                    $table->timestamp('last_tested_at')->nullable()->after('last_synced_at');
                }
                if (!Schema::hasColumn('user_calendar_connections', 'last_sync_error_code')) {
                    $table->string('last_sync_error_code', 60)->nullable()->after('last_error');
                }
            });

            // Existing pre-Meet connected accounts retain Calendar access and are flagged for Meet reauthorization
            DB::table('user_calendar_connections')
                ->where('sync_status', 'connected')
                ->where('calendar_authorized', false)
                ->update([
                    'calendar_authorized' => true,
                    'reauthorization_required' => true,
                ]);
        }

        // 2. Extend meetings with Google Meet + future-ready recording/transcript/session columns
        //    STRICTLY non-destructive: all historical zoom_* columns and links remain preserved.
        if (Schema::hasTable('meetings')) {
            Schema::table('meetings', function (Blueprint $table) {
                if (!Schema::hasColumn('meetings', 'meeting_provider')) {
                    $table->string('meeting_provider', 25)->default('google_meet')->after('meeting_mode')->index();
                }
                if (!Schema::hasColumn('meetings', 'organizer_user_id')) {
                    $table->foreignId('organizer_user_id')->nullable()->after('sales_head_id')->constrained('users')->nullOnDelete();
                }
                if (!Schema::hasColumn('meetings', 'google_meet_url')) {
                    $table->string('google_meet_url', 500)->nullable()->after('zoom_error');
                }
                if (!Schema::hasColumn('meetings', 'google_meet_code')) {
                    $table->string('google_meet_code', 60)->nullable()->after('google_meet_url')->index();
                }
                if (!Schema::hasColumn('meetings', 'google_meet_space_name')) {
                    $table->string('google_meet_space_name', 180)->nullable()->after('google_meet_code');
                }
                if (!Schema::hasColumn('meetings', 'google_meet_conference_id')) {
                    $table->string('google_meet_conference_id', 160)->nullable()->after('google_meet_space_name');
                }
                if (!Schema::hasColumn('meetings', 'google_meet_request_id')) {
                    $table->string('google_meet_request_id', 120)->nullable()->after('google_meet_conference_id');
                }
                if (!Schema::hasColumn('meetings', 'google_meet_status')) {
                    $table->string('google_meet_status', 30)->default('pending')->after('google_meet_request_id')->index();
                }
                if (!Schema::hasColumn('meetings', 'google_meet_error')) {
                    $table->text('google_meet_error')->nullable()->after('google_meet_status');
                }
                if (!Schema::hasColumn('meetings', 'google_calendar_html_link')) {
                    $table->string('google_calendar_html_link', 500)->nullable()->after('google_sync_error');
                }
                if (!Schema::hasColumn('meetings', 'actual_started_at')) {
                    $table->timestamp('actual_started_at')->nullable()->after('google_calendar_html_link');
                }
                if (!Schema::hasColumn('meetings', 'actual_ended_at')) {
                    $table->timestamp('actual_ended_at')->nullable()->after('actual_started_at');
                }
                if (!Schema::hasColumn('meetings', 'actual_duration_minutes')) {
                    $table->unsignedInteger('actual_duration_minutes')->nullable()->after('actual_ended_at');
                }
                if (!Schema::hasColumn('meetings', 'recording_consent_required')) {
                    $table->boolean('recording_consent_required')->default(true)->after('actual_duration_minutes');
                }
                if (!Schema::hasColumn('meetings', 'recording_status')) {
                    $table->string('recording_status', 40)->default('unsupported_account')->after('recording_consent_required');
                }
                if (!Schema::hasColumn('meetings', 'transcript_status')) {
                    $table->string('transcript_status', 40)->default('unsupported_account')->after('recording_status');
                }
                if (!Schema::hasColumn('meetings', 'meet_metadata_synced_at')) {
                    $table->timestamp('meet_metadata_synced_at')->nullable()->after('transcript_status');
                }
                if (!Schema::hasColumn('meetings', 'meet_metadata_note')) {
                    $table->text('meet_metadata_note')->nullable()->after('meet_metadata_synced_at');
                }
            });

            // Backfill meeting_provider & google_meet_status cleanly without touching historical Zoom URLs
            DB::table('meetings')
                ->where('meeting_mode', 'physical')
                ->update([
                    'meeting_provider' => 'physical',
                    'google_meet_status' => 'not_applicable',
                ]);

            DB::table('meetings')
                ->where('meeting_mode', 'online')
                ->whereNotNull('zoom_join_url')
                ->where('zoom_join_url', '!=', '')
                ->whereNull('google_meet_url')
                ->update([
                    'meeting_provider' => 'zoom',
                    'google_meet_status' => 'not_applicable',
                ]);
        }

        // 3. Verified Google Meet participant sessions (populated solely via Google Meet API v2 when authorized)
        if (!Schema::hasTable('meeting_participants')) {
            Schema::create('meeting_participants', function (Blueprint $table) {
                $table->id();
                $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
                $table->string('external_participant_id', 180)->nullable();
                $table->string('display_name', 160)->nullable();
                $table->string('email', 255)->nullable();
                $table->string('participant_type', 40)->default('signed_in'); // signed_in, anonymous, phone
                $table->timestamp('joined_at')->nullable();
                $table->timestamp('left_at')->nullable();
                $table->unsignedInteger('duration_seconds')->nullable();
                $table->string('source', 40)->default('google_meet_api');
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['meeting_id', 'joined_at']);
            });
        }

        // 4. Future-ready Google Workspace recording & timestamped transcript artifacts (zero dummy rows)
        if (!Schema::hasTable('meeting_artifacts')) {
            Schema::create('meeting_artifacts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
                $table->string('artifact_type', 30); // recording, transcript
                $table->string('provider', 40)->default('google_meet'); // google_meet, google_drive
                $table->string('external_id', 180)->nullable();
                $table->string('drive_file_id', 180)->nullable();
                $table->string('title', 255)->nullable();
                $table->string('playback_url', 500)->nullable();
                $table->string('download_url', 500)->nullable();
                $table->string('mime_type', 100)->nullable();
                $table->string('status', 40)->default('unsupported_account');
                $table->json('entries_json')->nullable(); // future speaker-identified timestamped transcript entries
                $table->timestamp('started_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['meeting_id', 'artifact_type']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_artifacts');
        Schema::dropIfExists('meeting_participants');

        if (Schema::hasTable('meetings')) {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('ALTER TABLE meetings DROP CONSTRAINT IF EXISTS meetings_organizer_user_id_foreign');
            }
            Schema::table('meetings', function (Blueprint $table) {
                if (Schema::hasColumn('meetings', 'organizer_user_id') && DB::getDriverName() !== 'pgsql') {
                    try {
                        $table->dropForeign(['organizer_user_id']);
                    } catch (\Throwable $e) {
                    }
                }
                $cols = array_values(array_filter([
                    'meeting_provider', 'organizer_user_id', 'google_meet_url', 'google_meet_code',
                    'google_meet_space_name', 'google_meet_conference_id', 'google_meet_request_id',
                    'google_meet_status', 'google_meet_error', 'google_calendar_html_link',
                    'actual_started_at', 'actual_ended_at', 'actual_duration_minutes',
                    'recording_consent_required', 'recording_status', 'transcript_status',
                    'meet_metadata_synced_at', 'meet_metadata_note',
                ], fn($c) => Schema::hasColumn('meetings', $c)));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('user_calendar_connections')) {
            Schema::table('user_calendar_connections', function (Blueprint $table) {
                $cols = array_values(array_filter([
                    'granted_scopes', 'calendar_authorized', 'meet_authorized',
                    'reauthorization_required', 'last_tested_at', 'last_sync_error_code',
                ], fn($c) => Schema::hasColumn('user_calendar_connections', $c)));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
