<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Non-destructively extend existing crm_notifications table (preserves all historical rows)
        Schema::table('crm_notifications', function (Blueprint $table) {
            if (!Schema::hasColumn('crm_notifications', 'severity')) {
                $table->string('severity', 20)->default('info')->after('type');
            }
            if (!Schema::hasColumn('crm_notifications', 'category')) {
                $table->string('category', 40)->default('general')->after('severity');
            }
            if (!Schema::hasColumn('crm_notifications', 'actor_id')) {
                $table->foreignId('actor_id')->nullable()->after('category')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('crm_notifications', 'actor_name')) {
                $table->string('actor_name', 120)->nullable()->after('actor_id');
            }
            if (!Schema::hasColumn('crm_notifications', 'dedupe_key')) {
                $table->string('dedupe_key', 160)->nullable()->after('action_url');
                $table->index(['user_id', 'dedupe_key'], 'crm_notif_user_dedupe_idx');
            }
        });

        // 2. Per-user notification preferences (strictly isolated per CRM profile)
        if (!Schema::hasTable('user_notification_preferences')) {
            Schema::create('user_notification_preferences', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->boolean('in_app_enabled')->default(true);
                $table->boolean('sound_enabled')->default(true);
                $table->unsignedTinyInteger('sound_volume')->default(70); // 0 - 100
                $table->boolean('browser_push_enabled')->default(false);
                $table->json('categories')->nullable();
                $table->boolean('quiet_hours_enabled')->default(false);
                $table->string('quiet_hours_start', 5)->nullable()->default('22:00');
                $table->string('quiet_hours_end', 5)->nullable()->default('08:00');
                $table->timestamps();
            });
        }

        // 3. Multi-device / multi-browser Web Push subscriptions per user
        if (!Schema::hasTable('push_subscriptions')) {
            Schema::create('push_subscriptions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->text('endpoint');
                $table->char('endpoint_hash', 64)->unique();
                $table->text('public_key');
                $table->text('auth_token'); // Stored encrypted via model cast
                $table->string('content_encoding', 20)->default('aes128gcm');
                $table->string('device_label', 150)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->unsignedSmallInteger('failed_attempts')->default(0);
                $table->timestamps();

                $table->index(['user_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('user_notification_preferences');

        Schema::table('crm_notifications', function (Blueprint $table) {
            if (Schema::hasColumn('crm_notifications', 'dedupe_key')) {
                $table->dropIndex('crm_notif_user_dedupe_idx');
                $table->dropColumn('dedupe_key');
            }
            if (Schema::hasColumn('crm_notifications', 'actor_name')) {
                $table->dropColumn('actor_name');
            }
            if (Schema::hasColumn('crm_notifications', 'actor_id')) {
                $table->dropConstrainedForeignId('actor_id');
            }
            if (Schema::hasColumn('crm_notifications', 'category')) {
                $table->dropColumn('category');
            }
            if (Schema::hasColumn('crm_notifications', 'severity')) {
                $table->dropColumn('severity');
            }
        });
    }
};
