<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deal_closure_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('closer_id')->constrained('users')->cascadeOnDelete();
            
            $table->string('deal_title');
            $table->text('description')->nullable();
            $table->text('services_sold');
            $table->decimal('deal_amount', 12, 2);
            $table->string('currency', 10)->default('USD');
            $table->json('pricing_breakdown')->nullable();
            $table->text('payment_terms');
            $table->date('expected_start_date')->nullable();
            $table->string('project_timeline')->nullable();
            $table->text('additional_notes')->nullable();

            $table->enum('status', [
                'pending_admin',
                'admin_approved',
                'admin_returned',
                'resubmitted',
                'cancelled'
            ])->default('pending_admin')->index();

            $table->unsignedSmallInteger('current_version')->default(1);
            $table->foreignId('admin_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('admin_review_notes')->nullable();
            $table->timestamp('admin_reviewed_at')->nullable();

            $table->timestamps();

            $table->index(['lead_id', 'status']);
            $table->index(['closer_id', 'status']);
        });

        Schema::create('deal_closure_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_closure_request_id')->constrained('deal_closure_requests')->cascadeOnDelete();
            $table->unsignedSmallInteger('version_number');
            $table->foreignId('submitted_by')->constrained('users')->cascadeOnDelete();
            $table->decimal('deal_amount', 12, 2);
            $table->string('currency', 10)->default('USD');
            $table->json('pricing_breakdown')->nullable();
            $table->text('services_sold');
            $table->text('payment_terms');
            $table->text('notes')->nullable();
            $table->string('status_at_version');
            $table->text('admin_question')->nullable();
            $table->text('closer_response')->nullable();
            $table->timestamps();

            $table->unique(['deal_closure_request_id', 'version_number'], 'deal_ver_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deal_closure_versions');
        Schema::dropIfExists('deal_closure_requests');
    }
};
