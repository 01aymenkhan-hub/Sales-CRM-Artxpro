<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('meetings')) {
            return;
        }

        Schema::table('meetings', function (Blueprint $table) {
            if (!Schema::hasColumn('meetings', 'qualification_status')) {
                $table->string('qualification_status', 40)->default('qualified')->after('status')->index();
            }
            if (!Schema::hasColumn('meetings', 'qualification_reviewed_by')) {
                $table->foreignId('qualification_reviewed_by')->nullable()->after('qualification_status')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('meetings', 'qualification_reviewed_at')) {
                $table->timestamp('qualification_reviewed_at')->nullable()->after('qualification_reviewed_by');
            }
            if (!Schema::hasColumn('meetings', 'disqualification_reason')) {
                $table->text('disqualification_reason')->nullable()->after('qualification_reviewed_at');
            }
            if (!Schema::hasColumn('meetings', 'disqualification_requested_by')) {
                $table->foreignId('disqualification_requested_by')->nullable()->after('disqualification_reason')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('meetings', 'disqualification_requested_at')) {
                $table->timestamp('disqualification_requested_at')->nullable()->after('disqualification_requested_by');
            }
            if (!Schema::hasColumn('meetings', 'qualification_admin_decision')) {
                $table->string('qualification_admin_decision', 30)->nullable()->after('disqualification_requested_at');
            }
            if (!Schema::hasColumn('meetings', 'qualification_admin_notes')) {
                $table->text('qualification_admin_notes')->nullable()->after('qualification_admin_decision');
            }
            if (!Schema::hasColumn('meetings', 'qualification_admin_by')) {
                $table->foreignId('qualification_admin_by')->nullable()->after('qualification_admin_notes')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('meetings', 'qualification_admin_at')) {
                $table->timestamp('qualification_admin_at')->nullable()->after('qualification_admin_by');
            }
            if (!Schema::hasColumn('meetings', 'call_recording_url')) {
                $table->text('call_recording_url')->nullable()->after('qualification_admin_at');
            }
            if (!Schema::hasColumn('meetings', 'call_transcript')) {
                $table->text('call_transcript')->nullable()->after('call_recording_url');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('meetings')) {
            return;
        }

        Schema::table('meetings', function (Blueprint $table) {
            foreach (['qualification_reviewed_by', 'disqualification_requested_by', 'qualification_admin_by'] as $fkCol) {
                if (Schema::hasColumn('meetings', $fkCol)) {
                    try {
                        $table->dropForeign([$fkCol]);
                    } catch (\Throwable $e) {
                    }
                }
            }

            $cols = [
                'qualification_status',
                'qualification_reviewed_by',
                'qualification_reviewed_at',
                'disqualification_reason',
                'disqualification_requested_by',
                'disqualification_requested_at',
                'qualification_admin_decision',
                'qualification_admin_notes',
                'qualification_admin_by',
                'qualification_admin_at',
                'call_recording_url',
                'call_transcript',
            ];

            $existing = array_values(array_filter($cols, fn($c) => Schema::hasColumn('meetings', $c)));
            if (!empty($existing)) {
                $table->dropColumn($existing);
            }
        });
    }
};
