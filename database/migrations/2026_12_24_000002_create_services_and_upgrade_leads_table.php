<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('services')) {
            Schema::create('services', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120)->unique();
                $table->string('slug', 140)->unique();
                $table->string('default_delivery_type', 30)->default('project_milestone'); // project_milestone, recurring_retainer
                $table->string('default_cadence', 20)->nullable(); // weekly, monthly
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('leads')) {
            Schema::table('leads', function (Blueprint $table) {
                if (!Schema::hasColumn('leads', 'designation')) {
                    $table->string('designation', 120)->nullable()->after('client_name');
                }
                if (!Schema::hasColumn('leads', 'birthday')) {
                    $table->date('birthday')->nullable()->after('designation');
                }
                if (!Schema::hasColumn('leads', 'client_type')) {
                    $table->string('client_type', 25)->default('new_client')->after('source_of_person')->index();
                }
                if (!Schema::hasColumn('leads', 'already_client_id')) {
                    $table->foreignId('already_client_id')->nullable()->after('client_type')->constrained('already_clients')->nullOnDelete();
                }
                if (!Schema::hasColumn('leads', 'service_id')) {
                    $table->foreignId('service_id')->nullable()->after('already_client_id')->constrained('services')->nullOnDelete();
                }
                if (!Schema::hasColumn('leads', 'campaign_name')) {
                    $table->string('campaign_name', 180)->nullable()->after('service_id');
                }
                if (!Schema::hasColumn('leads', 'ad_name')) {
                    $table->string('ad_name', 180)->nullable()->after('campaign_name');
                }
                if (!Schema::hasColumn('leads', 'external_lead_id')) {
                    $table->string('external_lead_id', 120)->nullable()->after('ad_name')->index();
                }
                if (!Schema::hasColumn('leads', 'lead_pool_status')) {
                    $table->string('lead_pool_status', 25)->default('assigned')->after('external_lead_id')->index();
                }
            });
        }

        if (!Schema::hasTable('ad_lead_sources')) {
            Schema::create('ad_lead_sources', function (Blueprint $table) {
                $table->id();
                $table->string('provider', 40)->unique(); // meta_ads, google_ads, generic_webhook
                $table->string('display_name', 100);
                $table->boolean('is_active')->default(false);
                $table->string('auto_distribute_mode', 30)->default('manual'); // manual, equal_round_robin
                $table->text('webhook_secret')->nullable();
                $table->string('verify_token', 120)->nullable();
                $table->text('access_token')->nullable();
                $table->json('config')->nullable();
                $table->unsignedInteger('leads_received_count')->default(0);
                $table->timestamp('last_received_at')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('lead_import_batches')) {
            Schema::table('lead_import_batches', function (Blueprint $table) {
                if (!Schema::hasColumn('lead_import_batches', 'assignment_mode')) {
                    $table->string('assignment_mode', 30)->default('self')->after('source_of_person');
                }
                if (!Schema::hasColumn('lead_import_batches', 'assigned_user_ids')) {
                    $table->json('assigned_user_ids')->nullable()->after('assignment_mode');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_lead_sources');
        if (Schema::hasTable('leads')) {
            Schema::table('leads', function (Blueprint $table) {
                foreach (['already_client_id', 'service_id'] as $fk) {
                    if (Schema::hasColumn('leads', $fk)) {
                        try {
                            $table->dropConstrainedForeignId($fk);
                        } catch (\Throwable $e) {
                        }
                    }
                }
                $cols = array_values(array_filter(
                    ['designation', 'birthday', 'client_type', 'campaign_name', 'ad_name', 'external_lead_id', 'lead_pool_status'],
                    fn($c) => Schema::hasColumn('leads', $c)
                ));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
        Schema::dropIfExists('services');
    }
};
