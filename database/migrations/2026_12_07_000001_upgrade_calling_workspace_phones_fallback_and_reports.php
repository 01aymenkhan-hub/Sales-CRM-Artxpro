<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('lead_phones')) {
            Schema::create('lead_phones', function (Blueprint $table) {
                $table->id();
                $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
                $table->string('phone', 50);
                $table->string('phone_normalized', 50)->index();
                $table->string('label', 50)->nullable();
                $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['lead_id', 'phone_normalized'], 'lead_phones_lead_norm_unique');
            });
        }

        // Allow meetings.closer_id to be NULL when Sales Head fallback applies, and flag fallback cleanly
        if (Schema::hasTable('meetings')) {
            $driver = DB::getDriverName();
            if ($driver === 'mysql' || $driver === 'mariadb') {
                // Drop FK first, alter column nullable, re-add FK with nullOnDelete
                try {
                    Schema::table('meetings', function (Blueprint $table) {
                        $table->dropForeign(['closer_id']);
                    });
                } catch (\Throwable $e) {
                }

                Schema::table('meetings', function (Blueprint $table) {
                    $table->unsignedBigInteger('closer_id')->nullable()->change();
                });

                try {
                    Schema::table('meetings', function (Blueprint $table) {
                        $table->foreign('closer_id')->references('id')->on('users')->nullOnDelete();
                    });
                } catch (\Throwable $e) {
                }
            } elseif ($driver === 'pgsql') {
                DB::statement('ALTER TABLE meetings ALTER COLUMN closer_id DROP NOT NULL');
            } else {
                Schema::table('meetings', function (Blueprint $table) {
                    $table->unsignedBigInteger('closer_id')->nullable()->change();
                });
            }

            Schema::table('meetings', function (Blueprint $table) {
                if (!Schema::hasColumn('meetings', 'assigned_to_sales_head')) {
                    $table->boolean('assigned_to_sales_head')->default(false)->after('sales_head_id')->index();
                }
            });
        }

        if (!Schema::hasTable('performance_reports')) {
            Schema::create('performance_reports', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('role_name', 30)->index();
                $table->string('period_type', 20)->index(); // daily, weekly, monthly
                $table->string('period_key', 32)->index();  // 2026-12-06, 2026-W49, 2026-11
                $table->dateTime('period_start_utc');
                $table->dateTime('period_end_utc');
                $table->string('reporting_timezone', 64)->default('UTC');
                $table->json('metrics');
                $table->timestamp('delivered_at')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'period_type', 'period_key'], 'perf_reports_user_period_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('performance_reports');

        if (Schema::hasTable('meetings') && Schema::hasColumn('meetings', 'assigned_to_sales_head')) {
            Schema::table('meetings', function (Blueprint $table) {
                $table->dropColumn('assigned_to_sales_head');
            });
        }

        Schema::dropIfExists('lead_phones');
    }
};
