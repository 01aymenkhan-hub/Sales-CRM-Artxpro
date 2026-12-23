<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Add monthly retention/consistency configuration columns to gamification_levels
        if (Schema::hasTable('gamification_levels')) {
            Schema::table('gamification_levels', function (Blueprint $table) {
                if (!Schema::hasColumn('gamification_levels', 'retention_metric_key')) {
                    $table->string('retention_metric_key', 60)->nullable()->after('threshold_value');
                }
                if (!Schema::hasColumn('gamification_levels', 'retention_threshold')) {
                    $table->decimal('retention_threshold', 14, 2)->nullable()->after('retention_metric_key');
                }
            });
        }

        // 2. Track active vs stepped-down state and retention timestamps on user_level_unlocks
        if (Schema::hasTable('user_level_unlocks')) {
            Schema::table('user_level_unlocks', function (Blueprint $table) {
                if (!Schema::hasColumn('user_level_unlocks', 'is_currently_active')) {
                    $table->boolean('is_currently_active')->default(true)->index()->after('celebration_seen');
                }
                if (!Schema::hasColumn('user_level_unlocks', 'last_retained_period')) {
                    $table->string('last_retained_period', 20)->nullable()->after('is_currently_active');
                }
                if (!Schema::hasColumn('user_level_unlocks', 'demoted_at')) {
                    $table->timestamp('demoted_at')->nullable()->after('last_retained_period');
                }
                if (!Schema::hasColumn('user_level_unlocks', 'demoted_reason')) {
                    $table->string('demoted_reason', 255)->nullable()->after('demoted_at');
                }
            });

            DB::table('user_level_unlocks')->whereNull('is_currently_active')->update(['is_currently_active' => true]);
        }

        // 3. Create immutable Monthly Level Retention & Demotion/Regain audit log table
        if (!Schema::hasTable('user_level_retention_logs')) {
            Schema::create('user_level_retention_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('period_key', 20)->index(); // YYYY-MM
                $table->foreignId('previous_level_id')->nullable()->constrained('gamification_levels')->nullOnDelete();
                $table->string('previous_level_name', 100)->nullable();
                $table->foreignId('resulting_level_id')->nullable()->constrained('gamification_levels')->nullOnDelete();
                $table->string('resulting_level_name', 100)->nullable();
                $table->string('status', 30)->index(); // retained | demoted | regained
                $table->string('metric_key', 60);
                $table->decimal('achieved_value', 14, 2)->default(0);
                $table->decimal('required_value', 14, 2)->default(0);
                $table->string('notes', 255)->nullable();
                $table->string('dedupe_key', 160)->unique();
                $table->timestamp('evaluated_at')->useCurrent();
                $table->timestamps();

                $table->index(['user_id', 'period_key'], 'ul_retention_user_period_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_level_retention_logs');

        if (Schema::hasTable('user_level_unlocks')) {
            Schema::table('user_level_unlocks', function (Blueprint $table) {
                foreach (['demoted_reason', 'demoted_at', 'last_retained_period', 'is_currently_active'] as $col) {
                    if (Schema::hasColumn('user_level_unlocks', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('gamification_levels')) {
            Schema::table('gamification_levels', function (Blueprint $table) {
                foreach (['retention_threshold', 'retention_metric_key'] as $col) {
                    if (Schema::hasColumn('gamification_levels', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
