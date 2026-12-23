<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('targets', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->enum('scope_type', ['individual', 'role', 'team'])->default('individual')->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('role_name', 30)->nullable()->index(); // booker, closer
            $table->string('metric', 60)->index();
            $table->enum('period_type', ['weekly', 'monthly', 'custom'])->default('monthly')->index();
            $table->date('period_start')->index();
            $table->date('period_end')->index();
            $table->decimal('target_value', 14, 2);
            $table->string('unit', 20)->default('count'); // count, currency, percent
            $table->enum('status', ['active', 'completed', 'archived'])->default('active')->index();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['scope_type', 'status', 'period_start', 'period_end'], 'targets_scope_period_idx');
        });

        Schema::create('target_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('target_id')->constrained('targets')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('target_value_snapshot', 14, 2);
            $table->decimal('achieved_value_snapshot', 14, 2)->default(0);
            $table->decimal('completion_percentage', 6, 2)->default(0);
            $table->string('event_type', 40)->default('target_modified');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['target_id', 'created_at'], 'target_hist_idx');
        });

        Schema::create('achievements', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('title');
            $table->text('description');
            $table->string('category', 30)->default('all')->index(); // booker, closer, all
            $table->string('icon', 50)->default('trophy');
            $table->string('color', 30)->default('amber');
            $table->string('metric_key', 60);
            $table->decimal('threshold_value', 14, 2)->default(1);
            $table->unsignedInteger('points')->default(100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('user_achievements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('achievement_id')->constrained('achievements')->cascadeOnDelete();
            $table->timestamp('unlocked_at')->useCurrent();
            $table->decimal('progress_value', 14, 2)->default(0);
            $table->timestamp('notified_at')->nullable();
            $table->boolean('celebration_seen')->default(false);
            $table->json('context_data')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'achievement_id'], 'user_ach_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_achievements');
        Schema::dropIfExists('achievements');
        Schema::dropIfExists('target_histories');
        Schema::dropIfExists('targets');
    }
};
