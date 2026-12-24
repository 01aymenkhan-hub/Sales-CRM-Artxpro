<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_calendar_connections')) {
            Schema::table('user_calendar_connections', function (Blueprint $table) {
                if (!Schema::hasColumn('user_calendar_connections', 'calendar_test_status')) {
                    $table->string('calendar_test_status', 30)->default('not_tested')->after('calendar_authorized');
                }
                if (!Schema::hasColumn('user_calendar_connections', 'calendar_last_error')) {
                    $table->text('calendar_last_error')->nullable()->after('calendar_test_status');
                }
                if (!Schema::hasColumn('user_calendar_connections', 'meet_test_status')) {
                    $table->string('meet_test_status', 30)->default('not_tested')->after('meet_authorized');
                }
                if (!Schema::hasColumn('user_calendar_connections', 'meet_last_error')) {
                    $table->text('meet_last_error')->nullable()->after('meet_test_status');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('user_calendar_connections')) {
            Schema::table('user_calendar_connections', function (Blueprint $table) {
                $cols = array_values(array_filter([
                    'calendar_test_status',
                    'calendar_last_error',
                    'meet_test_status',
                    'meet_last_error',
                ], fn($c) => Schema::hasColumn('user_calendar_connections', $c)));

                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
