<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('documents') && !Schema::hasColumn('documents', 'file_contents')) {
            Schema::table('documents', function (Blueprint $table) {
                $table->longText('file_contents')->nullable()->after('category');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('documents') && Schema::hasColumn('documents', 'file_contents')) {
            Schema::table('documents', function (Blueprint $table) {
                $table->dropColumn('file_contents');
            });
        }
    }
};
