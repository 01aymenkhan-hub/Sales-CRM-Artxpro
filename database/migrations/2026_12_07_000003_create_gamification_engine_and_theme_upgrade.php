<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        // 1. Widen users.theme_preference from ENUM('light','dark') to VARCHAR(30) so 'gamification' persists cleanly across MySQL, PostgreSQL & SQLite
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'theme_preference')) {
            if ($driver === 'mysql' || $driver === 'mariadb') {
                DB::statement("ALTER TABLE users MODIFY COLUMN theme_preference VARCHAR(30) NOT NULL DEFAULT 'light'");
            } elseif ($driver === 'pgsql') {
                DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_theme_preference_check');
                DB::statement("ALTER TABLE users ALTER COLUMN theme_preference TYPE VARCHAR(30), ALTER COLUMN theme_preference SET DEFAULT 'light'");
            } else {
                Schema::table('users', function (Blueprint $table) {
                    $table->string('theme_preference', 30)->default('light')->change();
                });
            }
        }

        // 2. Widen targets.period_type so daily, weekly, monthly, and custom targets all work cleanly
        if (Schema::hasTable('targets') && Schema::hasColumn('targets', 'period_type')) {
            if ($driver === 'mysql' || $driver === 'mariadb') {
                DB::statement("ALTER TABLE targets MODIFY COLUMN period_type VARCHAR(20) NOT NULL DEFAULT 'monthly'");
            } elseif ($driver === 'pgsql') {
                DB::statement('ALTER TABLE targets DROP CONSTRAINT IF EXISTS targets_period_type_check');
                DB::statement("ALTER TABLE targets ALTER COLUMN period_type TYPE VARCHAR(20), ALTER COLUMN period_type SET DEFAULT 'monthly'");
            } else {
                Schema::table('targets', function (Blueprint $table) {
                    $table->string('period_type', 20)->default('monthly')->change();
                });
            }
        }

        // 3. Extend achievements with profile title, internal reward, ordering & rule versioning (additive)
        if (Schema::hasTable('achievements')) {
            Schema::table('achievements', function (Blueprint $table) {
                if (!Schema::hasColumn('achievements', 'profile_title')) {
                    $table->string('profile_title', 120)->nullable()->after('color');
                }
                if (!Schema::hasColumn('achievements', 'reward_label')) {
                    $table->string('reward_label', 255)->nullable()->after('profile_title');
                }
                if (!Schema::hasColumn('achievements', 'display_order')) {
                    $table->unsignedInteger('display_order')->default(0)->after('points');
                }
                if (!Schema::hasColumn('achievements', 'rule_version')) {
                    $table->unsignedInteger('rule_version')->default(1)->after('is_active');
                }
                if (!Schema::hasColumn('achievements', 'updated_by')) {
                    $table->foreignId('updated_by')->nullable()->after('rule_version')->constrained('users')->nullOnDelete();
                }
            });
        }

        // 4. Extend user_achievements with immutable earned snapshots so Admin rule edits never mutate historical awards
        if (Schema::hasTable('user_achievements')) {
            Schema::table('user_achievements', function (Blueprint $table) {
                if (!Schema::hasColumn('user_achievements', 'title_snapshot')) {
                    $table->string('title_snapshot', 255)->nullable()->after('progress_value');
                }
                if (!Schema::hasColumn('user_achievements', 'profile_title_snapshot')) {
                    $table->string('profile_title_snapshot', 120)->nullable()->after('title_snapshot');
                }
                if (!Schema::hasColumn('user_achievements', 'reward_snapshot')) {
                    $table->string('reward_snapshot', 255)->nullable()->after('profile_title_snapshot');
                }
                if (!Schema::hasColumn('user_achievements', 'points_snapshot')) {
                    $table->unsignedInteger('points_snapshot')->nullable()->after('reward_snapshot');
                }
                if (!Schema::hasColumn('user_achievements', 'threshold_snapshot')) {
                    $table->decimal('threshold_snapshot', 14, 2)->nullable()->after('points_snapshot');
                }
                if (!Schema::hasColumn('user_achievements', 'qualifying_activity_summary')) {
                    $table->text('qualifying_activity_summary')->nullable()->after('threshold_snapshot');
                }
            });
        }

        // 5. Role-specific configurable Gamification Levels
        if (!Schema::hasTable('gamification_levels')) {
            Schema::create('gamification_levels', function (Blueprint $table) {
                $table->id();
                $table->string('role_name', 20)->index(); // booker, closer
                $table->string('name', 100);
                $table->string('slug', 120);
                $table->unsignedInteger('display_order')->default(1)->index();
                $table->string('metric_key', 60)->default('points_total');
                $table->decimal('threshold_value', 14, 2)->default(0);
                $table->string('badge_name', 120)->nullable();
                $table->string('icon', 50)->default('award');
                $table->string('color', 30)->default('blue');
                $table->string('profile_title', 120)->nullable();
                $table->string('reward_label', 255)->nullable();
                $table->unsignedInteger('bonus_points')->default(0);
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('rule_version')->default(1);
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['role_name', 'slug'], 'gam_levels_role_slug_unique');
                $table->index(['role_name', 'is_active', 'display_order'], 'gam_levels_role_order_idx');
            });
        }

        // 6. Configurable Score / Points Rules per qualifying CRM activity
        if (!Schema::hasTable('gamification_point_rules')) {
            Schema::create('gamification_point_rules', function (Blueprint $table) {
                $table->id();
                $table->string('role_name', 20)->index(); // booker, closer, all
                $table->string('event_key', 60)->index();
                $table->string('label', 120);
                $table->string('description', 255)->nullable();
                $table->integer('points')->default(0);
                $table->boolean('counts_for_streak')->default(true);
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('rule_version')->default(1);
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['role_name', 'event_key'], 'gam_point_rules_role_event_unique');
            });
        }

        // 7. Configurable Daily, Weekly & Monthly Missions per role
        if (!Schema::hasTable('gamification_missions')) {
            Schema::create('gamification_missions', function (Blueprint $table) {
                $table->id();
                $table->string('role_name', 20)->index(); // booker, closer
                $table->string('period_type', 20)->index(); // daily, weekly, monthly
                $table->string('title', 160);
                $table->text('description')->nullable();
                $table->string('event_key', 60)->index(); // qualifying CRM activity
                $table->decimal('target_value', 14, 2)->default(1);
                $table->unsignedInteger('reward_points')->default(50);
                $table->string('badge_name', 120)->nullable();
                $table->string('icon', 50)->default('target');
                $table->string('color', 30)->default('blue');
                $table->string('profile_title', 120)->nullable();
                $table->string('reward_label', 255)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('rule_version')->default(1);
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['role_name', 'period_type', 'is_active'], 'gam_missions_role_period_idx');
            });
        }

        // 8. Immutable Server-Side Points & Qualifying CRM Activity Ledger (strict idempotency via dedupe_key)
        if (!Schema::hasTable('gamification_events')) {
            Schema::create('gamification_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('role_name', 20)->index();
                $table->string('event_key', 60)->index();
                $table->integer('points')->default(0);
                $table->boolean('counts_for_streak')->default(false)->index();
                $table->timestamp('occurred_at')->index();
                $table->date('occurred_date_local')->index();
                $table->string('subject_type', 120)->nullable();
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->unsignedBigInteger('lead_id')->nullable()->index();
                $table->string('summary', 255);
                $table->json('metadata')->nullable();
                $table->string('dedupe_key', 180)->unique();
                $table->timestamps();

                $table->index(['user_id', 'occurred_date_local'], 'gam_events_user_date_idx');
                $table->index(['user_id', 'event_key', 'occurred_at'], 'gam_events_user_key_time_idx');
            });
        }

        // 9. Immutable History of Completed Missions per period
        if (!Schema::hasTable('user_mission_completions')) {
            Schema::create('user_mission_completions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('mission_id')->nullable()->constrained('gamification_missions')->nullOnDelete();
                $table->string('period_type', 20)->index();
                $table->string('period_key', 25)->index();
                $table->string('mission_title_snapshot', 160);
                $table->string('event_key_snapshot', 60);
                $table->decimal('target_value_snapshot', 14, 2);
                $table->decimal('achieved_value', 14, 2);
                $table->unsignedInteger('points_awarded')->default(0);
                $table->string('badge_name_snapshot', 120)->nullable();
                $table->string('profile_title_snapshot', 120)->nullable();
                $table->string('reward_snapshot', 255)->nullable();
                $table->json('contributing_summary')->nullable();
                $table->timestamp('completed_at')->useCurrent();
                $table->boolean('celebration_seen')->default(false)->index();
                $table->timestamps();

                $table->unique(['user_id', 'mission_id', 'period_key'], 'user_mission_period_unique');
            });
        }

        // 10. Immutable History of Unlocked Levels, Badges, Profile Titles & Internal Rewards
        if (!Schema::hasTable('user_level_unlocks')) {
            Schema::create('user_level_unlocks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('level_id')->nullable()->constrained('gamification_levels')->nullOnDelete();
                $table->string('role_name', 20);
                $table->string('level_name_snapshot', 100);
                $table->string('badge_name_snapshot', 120)->nullable();
                $table->string('profile_title_snapshot', 120)->nullable();
                $table->string('reward_snapshot', 255)->nullable();
                $table->string('icon_snapshot', 50)->default('award');
                $table->string('color_snapshot', 30)->default('amber');
                $table->string('metric_key_snapshot', 60);
                $table->decimal('threshold_snapshot', 14, 2);
                $table->decimal('achieved_value', 14, 2);
                $table->unsignedInteger('points_awarded')->default(0);
                $table->timestamp('unlocked_at')->useCurrent();
                $table->boolean('celebration_seen')->default(false)->index();
                $table->timestamps();

                $table->unique(['user_id', 'level_id'], 'user_level_unique');
            });
        }

        // 11. Traceable Admin Rule Change Revision Log
        if (!Schema::hasTable('gamification_rule_revisions')) {
            Schema::create('gamification_rule_revisions', function (Blueprint $table) {
                $table->id();
                $table->string('rule_type', 40)->index(); // level, point_rule, mission, achievement
                $table->unsignedBigInteger('rule_id')->index();
                $table->string('action', 30); // created, updated, deleted, toggled
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->json('old_values')->nullable();
                $table->json('new_values')->nullable();
                $table->timestamp('effective_at')->useCurrent()->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gamification_rule_revisions');
        Schema::dropIfExists('user_level_unlocks');
        Schema::dropIfExists('user_mission_completions');
        Schema::dropIfExists('gamification_events');
        Schema::dropIfExists('gamification_missions');
        Schema::dropIfExists('gamification_point_rules');
        Schema::dropIfExists('gamification_levels');

        if (Schema::hasTable('user_achievements')) {
            Schema::table('user_achievements', function (Blueprint $table) {
                foreach (['qualifying_activity_summary', 'threshold_snapshot', 'points_snapshot', 'reward_snapshot', 'profile_title_snapshot', 'title_snapshot'] as $col) {
                    if (Schema::hasColumn('user_achievements', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('achievements')) {
            Schema::table('achievements', function (Blueprint $table) {
                if (Schema::hasColumn('achievements', 'updated_by')) {
                    $table->dropConstrainedForeignId('updated_by');
                }
                foreach (['rule_version', 'display_order', 'reward_label', 'profile_title'] as $col) {
                    if (Schema::hasColumn('achievements', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
