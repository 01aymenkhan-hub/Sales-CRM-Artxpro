<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Drop Gamification tables (Points, Levels, Missions, Retention, Rule Revisions)
        Schema::dropIfExists('gamification_rule_revisions');
        Schema::dropIfExists('user_level_retention_logs');
        Schema::dropIfExists('user_level_unlocks');
        Schema::dropIfExists('user_mission_completions');
        Schema::dropIfExists('gamification_events');
        Schema::dropIfExists('gamification_missions');
        Schema::dropIfExists('gamification_point_rules');
        Schema::dropIfExists('gamification_levels');

        // 2. Drop ClickUp integration tables
        Schema::dropIfExists('clickup_task_syncs');
        Schema::dropIfExists('clickup_user_mappings');
        Schema::dropIfExists('clickup_connections');

        // 3. Drop Meeting Qualification Review columns safely (PostgreSQL, MySQL & SQLite safe)
        if (Schema::hasTable('meetings')) {
            $driver = DB::getDriverName();

            if ($driver === 'pgsql') {
                foreach (['qualification_reviewed_by', 'disqualification_requested_by', 'qualification_admin_by'] as $fkCol) {
                    DB::statement("ALTER TABLE meetings DROP CONSTRAINT IF EXISTS meetings_{$fkCol}_foreign");
                }
                DB::statement('DROP INDEX IF EXISTS meetings_qualification_status_index');
            } else {
                foreach (['qualification_reviewed_by', 'disqualification_requested_by', 'qualification_admin_by'] as $fkCol) {
                    if (Schema::hasColumn('meetings', $fkCol)) {
                        try {
                            Schema::table('meetings', function (Blueprint $table) use ($fkCol) {
                                $table->dropForeign([$fkCol]);
                            });
                        } catch (\Throwable $e) {
                        }
                    }
                }
                if (Schema::hasColumn('meetings', 'qualification_status')) {
                    try {
                        Schema::table('meetings', function (Blueprint $table) {
                            $table->dropIndex(['qualification_status']);
                        });
                    } catch (\Throwable $e) {
                    }
                }
            }

            $qualCols = [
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
            ];

            $existingQual = array_values(array_filter($qualCols, fn($c) => Schema::hasColumn('meetings', $c)));
            if (!empty($existingQual)) {
                Schema::table('meetings', function (Blueprint $table) use ($existingQual) {
                    $table->dropColumn($existingQual);
                });
            }

            if (!Schema::hasColumn('meetings', 'sales_person_id')) {
                Schema::table('meetings', function (Blueprint $table) {
                    $table->foreignId('sales_person_id')->nullable()->after('booked_by_id')->constrained('users')->nullOnDelete();
                });
                DB::statement('UPDATE meetings SET sales_person_id = COALESCE(closer_id, booked_by_id) WHERE sales_person_id IS NULL');
            }
        }

        // 4. Add unified assigned_sales_person_id on leads & sales_person_id on deal_closure_requests
        if (Schema::hasTable('leads') && !Schema::hasColumn('leads', 'assigned_sales_person_id')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->foreignId('assigned_sales_person_id')->nullable()->after('notes')->constrained('users')->nullOnDelete();
                $table->index(['phone_normalized', 'assigned_sales_person_id'], 'leads_phone_sales_person_idx');
            });
            DB::statement('UPDATE leads SET assigned_sales_person_id = COALESCE(assigned_booker_id, assigned_closer_id) WHERE assigned_sales_person_id IS NULL');
        }

        if (Schema::hasTable('deal_closure_requests') && !Schema::hasColumn('deal_closure_requests', 'sales_person_id')) {
            Schema::table('deal_closure_requests', function (Blueprint $table) {
                $table->foreignId('sales_person_id')->nullable()->after('lead_id')->constrained('users')->nullOnDelete();
            });
            DB::statement('UPDATE deal_closure_requests SET sales_person_id = closer_id WHERE sales_person_id IS NULL');
        }

        // 5. Collapse roles to 2 profiles (admin = Sales Head, sales_person = Sales Person) & remove gamification theme
        if (Schema::hasTable('roles')) {
            $now = now();
            DB::table('roles')->where('name', 'admin')->update([
                'display_name' => 'Sales Head',
                'description' => 'Full oversight over SalesCRM ArtxPro, lead distribution, team performance, mandatory meeting attendance, client projects, integrations, settings, and audit logs.',
                'updated_at' => $now,
            ]);

            $salesPersonRoleId = DB::table('roles')->where('name', 'sales_person')->value('id');
            if (!$salesPersonRoleId) {
                $salesPersonRoleId = DB::table('roles')->insertGetId([
                    'name' => 'sales_person',
                    'display_name' => 'Sales Person',
                    'description' => 'End-to-end sales ownership: lead import, Calling Board, WhatsApp inbox, online & physical meetings, pipeline, deal closures, client project updates, and daily EOD reports.',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $legacyRoleIds = DB::table('roles')->whereIn('name', ['booker', 'closer'])->pluck('id')->all();
            if (!empty($legacyRoleIds)) {
                DB::table('users')->whereIn('role_id', $legacyRoleIds)->update(['role_id' => $salesPersonRoleId]);
                DB::table('roles')->whereIn('id', $legacyRoleIds)->delete();
            }
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'theme_preference')) {
            DB::table('users')->where('theme_preference', 'gamification')->update(['theme_preference' => 'dark']);
        }

        // Normalize targets & achievements roles to sales_person / all
        if (Schema::hasTable('targets')) {
            DB::table('targets')->whereIn('role_name', ['booker', 'closer'])->update(['role_name' => 'sales_person']);
        }
        if (Schema::hasTable('achievements')) {
            DB::table('achievements')->whereIn('category', ['booker', 'closer'])->update(['category' => 'sales_person']);
        }
        if (Schema::hasTable('performance_reports')) {
            DB::table('performance_reports')->whereIn('role_name', ['booker', 'closer'])->update(['role_name' => 'sales_person']);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('deal_closure_requests') && Schema::hasColumn('deal_closure_requests', 'sales_person_id')) {
            Schema::table('deal_closure_requests', function (Blueprint $table) {
                $table->dropConstrainedForeignId('sales_person_id');
            });
        }
        if (Schema::hasTable('leads') && Schema::hasColumn('leads', 'assigned_sales_person_id')) {
            Schema::table('leads', function (Blueprint $table) {
                try {
                    $table->dropIndex('leads_phone_sales_person_idx');
                } catch (\Throwable $e) {
                }
                $table->dropConstrainedForeignId('assigned_sales_person_id');
            });
        }
        if (Schema::hasTable('meetings') && Schema::hasColumn('meetings', 'sales_person_id')) {
            Schema::table('meetings', function (Blueprint $table) {
                $table->dropConstrainedForeignId('sales_person_id');
            });
        }
    }
};
