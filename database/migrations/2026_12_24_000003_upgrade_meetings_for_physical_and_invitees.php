<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('meetings')) {
            Schema::table('meetings', function (Blueprint $table) {
                if (!Schema::hasColumn('meetings', 'meeting_mode')) {
                    $table->string('meeting_mode', 20)->default('online')->after('title')->index(); // online, physical
                }
                if (!Schema::hasColumn('meetings', 'location_address')) {
                    $table->string('location_address', 500)->nullable()->after('meeting_mode');
                }
                if (!Schema::hasColumn('meetings', 'location_place_id')) {
                    $table->string('location_place_id', 180)->nullable()->after('location_address');
                }
                if (!Schema::hasColumn('meetings', 'location_lat')) {
                    $table->decimal('location_lat', 10, 7)->nullable()->after('location_place_id');
                }
                if (!Schema::hasColumn('meetings', 'location_lng')) {
                    $table->decimal('location_lng', 10, 7)->nullable()->after('location_lat');
                }
                if (!Schema::hasColumn('meetings', 'location_maps_url')) {
                    $table->text('location_maps_url')->nullable()->after('location_lng');
                }
                if (!Schema::hasColumn('meetings', 'location_details')) {
                    $table->string('location_details', 255)->nullable()->after('location_maps_url');
                }
                if (!Schema::hasColumn('meetings', 'client_email_sent_at')) {
                    $table->timestamp('client_email_sent_at')->nullable()->after('google_sync_error');
                }
            });
        }

        if (!Schema::hasTable('meeting_invitees')) {
            Schema::create('meeting_invitees', function (Blueprint $table) {
                $table->id();
                $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
                $table->string('email', 255);
                $table->string('name', 120)->nullable();
                $table->string('role_label', 80)->nullable();
                $table->timestamp('notified_at')->nullable();
                $table->timestamps();

                $table->unique(['meeting_id', 'email'], 'meeting_invitees_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_invitees');
        if (Schema::hasTable('meetings')) {
            Schema::table('meetings', function (Blueprint $table) {
                $cols = array_values(array_filter([
                    'meeting_mode', 'location_address', 'location_place_id', 'location_lat',
                    'location_lng', 'location_maps_url', 'location_details', 'client_email_sent_at',
                ], fn($c) => Schema::hasColumn('meetings', $c)));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
