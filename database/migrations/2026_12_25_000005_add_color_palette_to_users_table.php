<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && !Schema::hasColumn('users', 'color_palette')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('color_palette', 30)->default('cobalt')->after('theme_preference');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'color_palette')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('color_palette');
            });
        }
    }
};
