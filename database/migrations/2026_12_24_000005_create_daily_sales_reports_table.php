<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('daily_sales_reports')) {
            Schema::create('daily_sales_reports', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->date('report_date')->index(); // PKT date (Asia/Karachi)
                $table->string('status', 25)->default('draft')->index(); // draft, submitted
                $table->string('generation_mode', 30)->default('scheduled_eod'); // scheduled_eod, manual_early
                $table->json('auto_metrics'); // Immutable system-captured counts for transparency
                $table->json('final_metrics'); // Sales Person edited final counts (all 13 fields)
                $table->json('custom_addons')->nullable(); // Off-system tasks: internal meetings, discussions, etc.
                $table->text('summary_notes')->nullable();
                $table->timestamp('generated_at')->nullable();
                $table->timestamp('submitted_at')->nullable();
                $table->timestamp('shared_whatsapp_at')->nullable();
                $table->timestamp('sales_head_viewed_at')->nullable();
                $table->timestamp('reminder_sent_at')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'report_date'], 'daily_sales_reports_user_date_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_sales_reports');
    }
};
