<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Service-based editable Project Templates (Shared + Personal)
        if (!Schema::hasTable('project_templates')) {
            Schema::create('project_templates', function (Blueprint $table) {
                $table->id();
                $table->string('name', 180);
                $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
                $table->string('scope', 20)->default('shared')->index(); // shared, personal
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('delivery_type', 30)->default('project_milestone'); // project_milestone, recurring_retainer
                $table->string('retainer_cadence', 20)->nullable(); // weekly, monthly
                $table->text('description')->nullable();
                $table->json('default_milestones')->nullable();
                $table->boolean('is_default')->default(false);
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();

                $table->index(['scope', 'is_active']);
            });
        }

        // 2. Recurring Service Cycles (SEO, Social Media, Digital Marketing weekly/monthly history)
        if (!Schema::hasTable('project_service_cycles')) {
            Schema::create('project_service_cycles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('client_project_id')->constrained('client_projects')->cascadeOnDelete();
                $table->unsignedInteger('cycle_number')->default(1);
                $table->string('label', 120);
                $table->string('cadence', 20)->default('monthly'); // weekly, monthly
                $table->date('start_date');
                $table->date('end_date');
                $table->date('reporting_date')->nullable();
                $table->string('status', 25)->default('active')->index(); // active, completed, upcoming
                $table->unsignedTinyInteger('progress_percent')->default(0);
                $table->timestamp('completed_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['client_project_id', 'status']);
            });
        }

        // 3. Extend client_projects (backward-compatible additive columns)
        if (Schema::hasTable('client_projects')) {
            Schema::table('client_projects', function (Blueprint $table) {
                if (!Schema::hasColumn('client_projects', 'project_template_id')) {
                    $table->foreignId('project_template_id')->nullable()->after('service_id')->constrained('project_templates')->nullOnDelete();
                }
                if (!Schema::hasColumn('client_projects', 'template_snapshot')) {
                    $table->json('template_snapshot')->nullable()->after('project_template_id');
                }
                if (!Schema::hasColumn('client_projects', 'use_weighted_progress')) {
                    $table->boolean('use_weighted_progress')->default(false)->after('progress_percent');
                }
                if (!Schema::hasColumn('client_projects', 'next_followup_at')) {
                    $table->timestamp('next_followup_at')->nullable()->after('last_client_update_at');
                }
                if (!Schema::hasColumn('client_projects', 'next_reporting_date')) {
                    $table->date('next_reporting_date')->nullable()->after('next_followup_at');
                }
                if (!Schema::hasColumn('client_projects', 'renewal_date')) {
                    $table->date('renewal_date')->nullable()->after('next_reporting_date');
                }
                if (!Schema::hasColumn('client_projects', 'pending_client_approval')) {
                    $table->boolean('pending_client_approval')->default(false)->after('renewal_date');
                }
                if (!Schema::hasColumn('client_projects', 'completed_at')) {
                    $table->timestamp('completed_at')->nullable()->after('pending_client_approval');
                }
            });
        }

        // 4. Extend project_milestones (cycle link, per-milestone assignee, weight, client approval)
        if (Schema::hasTable('project_milestones')) {
            Schema::table('project_milestones', function (Blueprint $table) {
                if (!Schema::hasColumn('project_milestones', 'project_service_cycle_id')) {
                    $table->foreignId('project_service_cycle_id')->nullable()->after('client_project_id')->constrained('project_service_cycles')->nullOnDelete();
                }
                if (!Schema::hasColumn('project_milestones', 'assigned_to_name')) {
                    $table->string('assigned_to_name', 150)->nullable()->after('description');
                }
                if (!Schema::hasColumn('project_milestones', 'weight')) {
                    $table->unsignedTinyInteger('weight')->default(1)->after('sort_order');
                }
                if (!Schema::hasColumn('project_milestones', 'client_approval_required')) {
                    $table->boolean('client_approval_required')->default(false)->after('client_notified_at');
                }
                if (!Schema::hasColumn('project_milestones', 'client_approved_at')) {
                    $table->timestamp('client_approved_at')->nullable()->after('client_approval_required');
                }
            });
        }

        // 5. Extend project_updates (channel separation: internal vs client, source tracking, cycle link, follow-up date)
        if (Schema::hasTable('project_updates')) {
            Schema::table('project_updates', function (Blueprint $table) {
                if (!Schema::hasColumn('project_updates', 'project_service_cycle_id')) {
                    $table->foreignId('project_service_cycle_id')->nullable()->after('project_milestone_id')->constrained('project_service_cycles')->nullOnDelete();
                }
                if (!Schema::hasColumn('project_updates', 'channel')) {
                    $table->string('channel', 20)->default('internal')->after('update_type')->index(); // internal, client
                }
                if (!Schema::hasColumn('project_updates', 'source')) {
                    $table->string('source', 30)->default('manual')->after('channel'); // manual, auto_milestone, whatsapp_sync
                }
                if (!Schema::hasColumn('project_updates', 'next_followup_at')) {
                    $table->timestamp('next_followup_at')->nullable()->after('shared_at');
                }
            });
        }

        // 6. Extend documents with direct client_project_id link for Files & Reports tab
        if (Schema::hasTable('documents')) {
            Schema::table('documents', function (Blueprint $table) {
                if (!Schema::hasColumn('documents', 'client_project_id')) {
                    $table->foreignId('client_project_id')->nullable()->after('deal_closure_request_id')->constrained('client_projects')->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('documents') && Schema::hasColumn('documents', 'client_project_id')) {
            Schema::table('documents', function (Blueprint $table) {
                $table->dropConstrainedForeignId('client_project_id');
            });
        }

        if (Schema::hasTable('project_updates')) {
            Schema::table('project_updates', function (Blueprint $table) {
                if (Schema::hasColumn('project_updates', 'project_service_cycle_id')) {
                    $table->dropConstrainedForeignId('project_service_cycle_id');
                }
                foreach (['channel', 'source', 'next_followup_at'] as $col) {
                    if (Schema::hasColumn('project_updates', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('project_milestones')) {
            Schema::table('project_milestones', function (Blueprint $table) {
                if (Schema::hasColumn('project_milestones', 'project_service_cycle_id')) {
                    $table->dropConstrainedForeignId('project_service_cycle_id');
                }
                foreach (['assigned_to_name', 'weight', 'client_approval_required', 'client_approved_at'] as $col) {
                    if (Schema::hasColumn('project_milestones', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('client_projects')) {
            Schema::table('client_projects', function (Blueprint $table) {
                if (Schema::hasColumn('client_projects', 'project_template_id')) {
                    $table->dropConstrainedForeignId('project_template_id');
                }
                foreach (['template_snapshot', 'use_weighted_progress', 'next_followup_at', 'next_reporting_date', 'renewal_date', 'pending_client_approval', 'completed_at'] as $col) {
                    if (Schema::hasColumn('client_projects', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        Schema::dropIfExists('project_service_cycles');
        Schema::dropIfExists('project_templates');
    }
};
