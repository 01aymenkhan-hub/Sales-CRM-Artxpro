<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('integration_logs') || !Schema::hasColumn('integration_logs', 'service')) {
            return;
        }

        $driver = DB::getDriverName();

        // Widen legacy enum(['google_calendar','zoom','slack','smtp']) so WhatsApp, Paid Ads & Push logs work on PostgreSQL & MySQL
        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE integration_logs DROP CONSTRAINT IF EXISTS integration_logs_service_check');
            DB::statement("ALTER TABLE integration_logs ALTER COLUMN service TYPE VARCHAR(50)");
        } elseif ($driver === 'mysql' || $driver === 'mariadb') {
            DB::statement("ALTER TABLE integration_logs MODIFY COLUMN service VARCHAR(50) NOT NULL");
        } else {
            Schema::table('integration_logs', function (Blueprint $table) {
                $table->string('service', 50)->change();
            });
        }
    }

    public function down(): void
    {
        // Intentionally non-destructive: widening VARCHAR(50) stays backward compatible
    }
};
