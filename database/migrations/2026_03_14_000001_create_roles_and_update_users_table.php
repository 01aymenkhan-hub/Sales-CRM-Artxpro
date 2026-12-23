<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique(); // admin, booker, closer
            $table->string('display_name');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('role_id')->nullable()->after('id')->constrained('roles')->nullOnDelete();
            $table->string('phone')->nullable()->after('email');
            $table->enum('status', ['active', 'inactive'])->default('active')->after('phone');
            $table->string('country')->default('United States')->after('status');
            $table->string('timezone')->default('UTC')->after('country');
            $table->string('avatar_path')->nullable()->after('timezone');
            $table->enum('theme_preference', ['light', 'dark'])->default('light')->after('avatar_path');
            $table->timestamp('last_login_at')->nullable()->after('remember_token');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['role_id']);
            $table->dropColumn([
                'role_id',
                'phone',
                'status',
                'country',
                'timezone',
                'avatar_path',
                'theme_preference',
                'last_login_at'
            ]);
        });

        Schema::dropIfExists('roles');
    }
};
