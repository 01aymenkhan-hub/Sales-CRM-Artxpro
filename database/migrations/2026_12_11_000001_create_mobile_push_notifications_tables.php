<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_notification_preferences', function (Blueprint $table) {
            if (!Schema::hasColumn('user_notification_preferences', 'mobile_push_enabled')) {
                $table->boolean('mobile_push_enabled')->default(false)->after('browser_push_enabled');
            }
        });

        if (!Schema::hasTable('mobile_push_tokens')) {
            Schema::create('mobile_push_tokens', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('expo_push_token', 255);
                $table->char('token_hash', 64)->unique();
                $table->string('platform', 20)->default('unknown');
                $table->string('device_id', 128)->nullable();
                $table->string('device_name', 150)->nullable();
                $table->string('app_version', 40)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_used_at')->nullable();
                $table->string('last_error', 500)->nullable();
                $table->unsignedSmallInteger('failed_attempts')->default(0);
                $table->timestamps();

                $table->index(['user_id', 'is_active'], 'mob_push_user_active_idx');
                $table->index(['device_id'], 'mob_push_device_idx');
            });
        }

        if (!Schema::hasTable('mobile_push_deliveries')) {
            Schema::create('mobile_push_deliveries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('notification_id')->constrained('crm_notifications')->cascadeOnDelete();
                $table->foreignId('mobile_push_token_id')->constrained('mobile_push_tokens')->cascadeOnDelete();
                $table->string('status', 20)->default('pending');
                $table->string('ticket_id', 120)->nullable();
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->timestamp('sent_at')->nullable();
                $table->string('last_error', 500)->nullable();
                $table->timestamps();

                $table->unique(['notification_id', 'mobile_push_token_id'], 'mob_push_delivery_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_push_deliveries');
        Schema::dropIfExists('mobile_push_tokens');

        Schema::table('user_notification_preferences', function (Blueprint $table) {
            if (Schema::hasColumn('user_notification_preferences', 'mobile_push_enabled')) {
                $table->dropColumn('mobile_push_enabled');
            }
        });
    }
};
