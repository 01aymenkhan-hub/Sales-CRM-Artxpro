<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        // 1. Widen deal_closure_requests.status and add payment receipt + service + client_type columns
        if (Schema::hasTable('deal_closure_requests')) {
            if ($driver === 'pgsql') {
                DB::statement('ALTER TABLE deal_closure_requests DROP CONSTRAINT IF EXISTS deal_closure_requests_status_check');
                DB::statement("ALTER TABLE deal_closure_requests ALTER COLUMN status TYPE VARCHAR(40), ALTER COLUMN status SET DEFAULT 'awaiting_payment_receipt'");
            } elseif ($driver === 'mysql' || $driver === 'mariadb') {
                DB::statement("ALTER TABLE deal_closure_requests MODIFY COLUMN status VARCHAR(40) NOT NULL DEFAULT 'awaiting_payment_receipt'");
            } else {
                Schema::table('deal_closure_requests', function (Blueprint $table) {
                    $table->string('status', 40)->default('awaiting_payment_receipt')->change();
                });
            }

            Schema::table('deal_closure_requests', function (Blueprint $table) {
                if (!Schema::hasColumn('deal_closure_requests', 'service_id')) {
                    $table->foreignId('service_id')->nullable()->after('deal_title')->constrained('services')->nullOnDelete();
                }
                if (!Schema::hasColumn('deal_closure_requests', 'client_type')) {
                    $table->string('client_type', 25)->default('new_client')->after('service_id')->index();
                }
                if (!Schema::hasColumn('deal_closure_requests', 'already_client_id')) {
                    $table->foreignId('already_client_id')->nullable()->after('client_type')->constrained('already_clients')->nullOnDelete();
                }
                if (!Schema::hasColumn('deal_closure_requests', 'delivery_type')) {
                    $table->string('delivery_type', 30)->default('project_milestone')->after('project_timeline');
                }
                if (!Schema::hasColumn('deal_closure_requests', 'retainer_cadence')) {
                    $table->string('retainer_cadence', 20)->nullable()->after('delivery_type');
                }
                if (!Schema::hasColumn('deal_closure_requests', 'payment_receipt_document_id')) {
                    $table->foreignId('payment_receipt_document_id')->nullable()->after('retainer_cadence')->constrained('documents')->nullOnDelete();
                }
                if (!Schema::hasColumn('deal_closure_requests', 'payment_received_at')) {
                    $table->timestamp('payment_received_at')->nullable()->after('payment_receipt_document_id');
                }
                if (!Schema::hasColumn('deal_closure_requests', 'payment_reference')) {
                    $table->string('payment_reference', 120)->nullable()->after('payment_received_at');
                }
                if (!Schema::hasColumn('deal_closure_requests', 'won_at')) {
                    $table->timestamp('won_at')->nullable()->after('payment_reference')->index();
                }
            });

            // Normalize legacy approved deals cleanly
            DB::table('deal_closure_requests')
                ->where('status', 'admin_approved')
                ->whereNull('won_at')
                ->update(['won_at' => DB::raw('COALESCE(admin_reviewed_at, updated_at)')]);
        }

        // 2. Widen documents.category to allow payment_receipt, quotation, invoice, project_report
        if (Schema::hasTable('documents')) {
            if ($driver === 'pgsql') {
                DB::statement('ALTER TABLE documents DROP CONSTRAINT IF EXISTS documents_category_check');
                DB::statement("ALTER TABLE documents ALTER COLUMN category TYPE VARCHAR(40), ALTER COLUMN category SET DEFAULT 'general'");
            } elseif ($driver === 'mysql' || $driver === 'mariadb') {
                DB::statement("ALTER TABLE documents MODIFY COLUMN category VARCHAR(40) NOT NULL DEFAULT 'general'");
            } else {
                Schema::table('documents', function (Blueprint $table) {
                    $table->string('category', 40)->default('general')->change();
                });
            }
        }

        // 3. Extend already_clients with owner_sales_person_id (strict owner-only cross-sell)
        if (Schema::hasTable('already_clients')) {
            Schema::table('already_clients', function (Blueprint $table) {
                if (!Schema::hasColumn('already_clients', 'owner_sales_person_id')) {
                    $table->foreignId('owner_sales_person_id')->nullable()->after('deal_closure_request_id')->constrained('users')->nullOnDelete();
                }
                if (!Schema::hasColumn('already_clients', 'designation')) {
                    $table->string('designation', 120)->nullable()->after('client_name');
                }
                if (!Schema::hasColumn('already_clients', 'birthday')) {
                    $table->date('birthday')->nullable()->after('designation');
                }
            });
        }

        // 4. Post-close Client Projects, Milestones & Periodic Retainer Updates
        if (!Schema::hasTable('client_projects')) {
            Schema::create('client_projects', function (Blueprint $table) {
                $table->id();
                $table->foreignId('already_client_id')->constrained('already_clients')->cascadeOnDelete();
                $table->foreignId('deal_closure_request_id')->nullable()->constrained('deal_closure_requests')->nullOnDelete();
                $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
                $table->foreignId('owner_sales_person_id')->constrained('users')->cascadeOnDelete();
                $table->string('project_title', 255);
                $table->string('client_type', 25)->default('new_client')->index();
                $table->string('delivery_type', 30)->default('project_milestone'); // project_milestone, recurring_retainer
                $table->string('retainer_cadence', 20)->nullable(); // weekly, monthly
                $table->string('assigned_team_member', 150)->nullable(); // e.g. Developer / SEO Lead assigned by boss
                $table->string('assigned_team_role', 100)->nullable();
                $table->string('status', 30)->default('active')->index(); // active, on_hold, completed, cancelled
                $table->unsignedTinyInteger('progress_percent')->default(0);
                $table->date('start_date')->nullable();
                $table->date('expected_end_date')->nullable();
                $table->timestamp('last_client_update_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();

                $table->index(['owner_sales_person_id', 'status']);
            });
        }

        if (!Schema::hasTable('project_milestones')) {
            Schema::create('project_milestones', function (Blueprint $table) {
                $table->id();
                $table->foreignId('client_project_id')->constrained('client_projects')->cascadeOnDelete();
                $table->string('title', 255);
                $table->text('description')->nullable();
                $table->date('due_date')->nullable();
                $table->string('status', 30)->default('pending'); // pending, in_progress, review, completed
                $table->unsignedInteger('sort_order')->default(1);
                $table->text('developer_notes')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamp('client_notified_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('project_updates')) {
            Schema::create('project_updates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('client_project_id')->constrained('client_projects')->cascadeOnDelete();
                $table->foreignId('project_milestone_id')->nullable()->constrained('project_milestones')->nullOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('update_type', 40)->default('developer_followup'); // milestone_update, weekly_report, monthly_report, developer_followup, client_whatsapp_update
                $table->string('period_label', 80)->nullable(); // e.g., "Week 1 - Jan 2026" or "January 2026"
                $table->text('summary');
                $table->boolean('shared_in_client_group')->default(false);
                $table->timestamp('shared_at')->nullable();
                $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('project_updates');
        Schema::dropIfExists('project_milestones');
        Schema::dropIfExists('client_projects');
    }
};
