<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leaderboard_snapshots', function (Blueprint $table) {
            $table->id();
            $table->enum('board_type', ['booker', 'closer', 'overall'])->index();
            $table->enum('period_type', ['weekly', 'monthly'])->index();
            $table->date('period_start');
            $table->date('period_end');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('rank_position');
            $table->unsignedInteger('previous_rank')->nullable();
            $table->integer('rank_change')->default(0);
            $table->decimal('performance_score', 8, 2)->default(0);
            $table->decimal('target_completion_pct', 6, 2)->default(0);
            $table->json('metrics_json')->nullable();
            $table->timestamps();

            $table->index(['board_type', 'period_type', 'period_start'], 'lb_snap_period_idx');
            $table->unique(['board_type', 'period_type', 'period_start', 'user_id'], 'lb_snap_unique');
        });

        Schema::create('team_announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->enum('type', ['announcement', 'recognition', 'update', 'target_reminder', 'monthly_winner'])->default('announcement')->index();
            $table->string('title');
            $table->text('body');
            $table->foreignId('recognized_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_pinned')->default(false);
            $table->timestamp('published_at')->useCurrent();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['is_pinned', 'published_at'], 'team_ann_pub_idx');
        });

        Schema::table('lead_import_batches', function (Blueprint $table) {
            if (!Schema::hasColumn('lead_import_batches', 'file_format')) {
                $table->string('file_format', 20)->nullable()->after('filename');
            }
            if (!Schema::hasColumn('lead_import_batches', 'selected_sheet')) {
                $table->string('selected_sheet', 255)->nullable()->after('file_format');
            }
        });
    }

    public function down(): void
    {
        Schema::table('lead_import_batches', function (Blueprint $table) {
            if (Schema::hasColumn('lead_import_batches', 'selected_sheet')) {
                $table->dropColumn('selected_sheet');
            }
            if (Schema::hasColumn('lead_import_batches', 'file_format')) {
                $table->dropColumn('file_format');
            }
        });

        Schema::dropIfExists('team_announcements');
        Schema::dropIfExists('leaderboard_snapshots');
    }
};
