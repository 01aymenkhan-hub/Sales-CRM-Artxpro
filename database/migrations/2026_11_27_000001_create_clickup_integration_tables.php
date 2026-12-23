<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // On PostgreSQL, Laravel enum() creates a CHECK constraint that must be dropped before widening to string(40)
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE integration_logs DROP CONSTRAINT IF EXISTS integration_logs_service_check');
        }

        // Non-destructively expand integration_logs.service from narrow enum to string(40)
        // Preserves 100% of historical rows while allowing 'clickup' logs
        Schema::table('integration_logs', function (Blueprint $table) {
            $table->string('service', 40)->change();
        });

        Schema::create('clickup_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('clickup_user_id', 80)->nullable();
            $table->string('clickup_username')->nullable();
            $table->string('clickup_email')->nullable();

            // Encrypted at rest via Laravel model encrypted casts
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();

            // Selected ClickUp Hierarchy (Workspace / Space / Folder / List)
            $table->string('workspace_id', 80)->nullable();
            $table->string('workspace_name')->nullable();
            $table->string('space_id', 80)->nullable();
            $table->string('space_name')->nullable();
            $table->string('folder_id', 80)->nullable();
            $table->string('folder_name')->nullable();
            $table->string('list_id', 80)->nullable();
            $table->string('list_name')->nullable();

            // Webhook Registration & Verification Secret (encrypted)
            $table->string('webhook_id', 120)->nullable();
            $table->text('webhook_secret')->nullable();
            $table->string('webhook_endpoint', 500)->nullable();

            // Connection Status & Configuration
            $table->enum('status', ['connected', 'disconnected', 'revoked', 'error'])->default('disconnected')->index();
            $table->timestamp('last_tested_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->text('last_error')->nullable();
            $table->json('event_settings')->nullable();
            $table->json('status_mappings')->nullable();
            $table->boolean('include_contact_name')->default(false);

            $table->timestamps();
        });

        Schema::create('clickup_user_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('clickup_user_id', 80)->index();
            $table->string('clickup_username')->nullable();
            $table->string('clickup_email')->nullable();
            $table->timestamps();

            $table->unique('user_id', 'cu_user_map_unique');
        });

        Schema::create('clickup_task_syncs', function (Blueprint $table) {
            $table->id();
            $table->string('idempotency_key', 150)->unique('cu_sync_idem_unique');
            $table->string('event_type', 60)->index();
            $table->string('entity_type', 60);
            $table->unsignedBigInteger('entity_id');
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();

            $table->string('clickup_task_id', 80)->nullable()->index();
            $table->string('clickup_task_url', 500)->nullable();
            $table->string('clickup_list_id', 80)->nullable();
            $table->string('task_name');
            $table->string('clickup_status', 80)->nullable();
            $table->unsignedTinyInteger('priority')->nullable(); // 1=Urgent, 2=High, 3=Normal, 4=Low
            $table->timestamp('due_date_utc')->nullable();
            $table->json('assigned_clickup_user_ids')->nullable();
            $table->json('payload_snapshot')->nullable();

            $table->enum('sync_status', ['pending', 'synced', 'retrying', 'failed'])->default('pending')->index();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamp('last_webhook_at')->nullable();
            $table->timestamps();

            $table->index(['entity_type', 'entity_id'], 'cu_sync_entity_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clickup_task_syncs');
        Schema::dropIfExists('clickup_user_mappings');
        Schema::dropIfExists('clickup_connections');
    }
};
