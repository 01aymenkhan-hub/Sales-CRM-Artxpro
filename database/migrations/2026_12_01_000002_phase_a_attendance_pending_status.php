<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase A: Support 'pending' status on meeting_attendances so newly booked future meetings
     * are never falsely counted as 'meeting_held' in KPIs, Reports, Targets, or Leaderboards.
     */
    public function up(): void
    {
        // On PostgreSQL, Laravel enum() creates a CHECK constraint that must be dropped before allowing 'pending'
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE meeting_attendances DROP CONSTRAINT IF EXISTS meeting_attendances_overall_status_check');
        }

        Schema::table('meeting_attendances', function (Blueprint $table) {
            $table->string('overall_status', 40)->default('pending')->change();
        });

        // Safely backfill ONLY unrecorded future attendance rows (zero attendees checked + no outcome recorded)
        $futureUnrecordedIds = DB::table('meeting_attendances as ma')
            ->join('meetings as m', 'm.id', '=', 'ma.meeting_id')
            ->leftJoin('meeting_outcomes as mo', 'mo.meeting_id', '=', 'm.id')
            ->where('ma.overall_status', 'meeting_held')
            ->where('ma.closer_attended', false)
            ->where('ma.sales_head_attended', false)
            ->where('ma.client_attended', false)
            ->whereNull('mo.id')
            ->where('m.status', 'confirmed')
            ->where('m.scheduled_start_utc', '>', now())
            ->pluck('ma.id');

        if ($futureUnrecordedIds->isNotEmpty()) {
            DB::table('meeting_attendances')
                ->whereIn('id', $futureUnrecordedIds)
                ->update(['overall_status' => 'pending']);
        }
    }

    public function down(): void
    {
        DB::table('meeting_attendances')
            ->where('overall_status', 'pending')
            ->update(['overall_status' => 'meeting_held']);

        Schema::table('meeting_attendances', function (Blueprint $table) {
            $table->string('overall_status', 40)->default('meeting_held')->change();
        });
    }
};
