<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('whatsapp_accounts')) {
            Schema::create('whatsapp_accounts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->string('display_name', 120)->nullable();
                $table->string('phone_number', 40)->nullable();
                $table->string('phone_number_id', 120)->nullable()->index();
                $table->string('waba_id', 120)->nullable();
                $table->text('access_token')->nullable(); // encrypted cast
                $table->string('mode', 20)->default('sandbox'); // sandbox, official
                $table->boolean('coexistence_enabled')->default(true);
                $table->string('status', 25)->default('connected'); // connected, disconnected, error
                $table->json('business_profile')->nullable();
                $table->json('away_settings')->nullable();
                $table->timestamp('last_synced_at')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('whatsapp_labels')) {
            Schema::create('whatsapp_labels', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('name', 60);
                $table->string('color', 25)->default('blue');
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('whatsapp_conversations')) {
            Schema::create('whatsapp_conversations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('whatsapp_account_id')->constrained('whatsapp_accounts')->cascadeOnDelete();
                $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
                $table->foreignId('already_client_id')->nullable()->constrained('already_clients')->nullOnDelete();
                $table->string('wa_id', 60)->index();
                $table->string('contact_name', 150)->nullable();
                $table->string('contact_phone', 40);
                $table->unsignedInteger('unread_count')->default(0);
                $table->string('last_message_preview', 255)->nullable();
                $table->timestamp('last_message_at')->nullable()->index();
                $table->boolean('is_pinned')->default(false);
                $table->boolean('is_archived')->default(false);
                $table->boolean('is_muted')->default(false);
                $table->timestamp('window_24h_expires_at')->nullable();
                $table->timestamps();

                $table->unique(['whatsapp_account_id', 'wa_id'], 'wa_conv_account_waid_unique');
            });
        }

        if (!Schema::hasTable('whatsapp_conversation_labels')) {
            Schema::create('whatsapp_conversation_labels', function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')->constrained('whatsapp_conversations')->cascadeOnDelete();
                $table->foreignId('label_id')->constrained('whatsapp_labels')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['conversation_id', 'label_id'], 'wa_conv_label_unique');
            });
        }

        if (!Schema::hasTable('whatsapp_messages')) {
            Schema::create('whatsapp_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('conversation_id')->constrained('whatsapp_conversations')->cascadeOnDelete();
                $table->string('wa_message_id', 160)->nullable()->unique();
                $table->string('direction', 15)->index(); // inbound, outbound
                $table->string('origin', 25)->default('crm'); // crm, phone_echo, customer
                $table->string('message_type', 30)->default('text'); // text, image, document, audio, voice_note, video, call_recording, template
                $table->text('body')->nullable();
                $table->string('media_path', 500)->nullable();
                $table->string('media_original_name', 255)->nullable();
                $table->string('media_mime', 100)->nullable();
                $table->unsignedInteger('media_duration_sec')->nullable();
                $table->string('status', 25)->default('sent'); // queued, sent, delivered, read, failed
                $table->text('error_message')->nullable();
                $table->foreignId('sent_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('sent_at')->useCurrent()->index();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('whatsapp_quick_replies')) {
            Schema::create('whatsapp_quick_replies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('shortcut', 50);
                $table->string('title', 120);
                $table->text('body');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_quick_replies');
        Schema::dropIfExists('whatsapp_messages');
        Schema::dropIfExists('whatsapp_conversation_labels');
        Schema::dropIfExists('whatsapp_conversations');
        Schema::dropIfExists('whatsapp_labels');
        Schema::dropIfExists('whatsapp_accounts');
    }
};
