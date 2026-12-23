<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dnc_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->string('business_name')->nullable();
            $table->string('phone')->index();
            $table->string('phone_normalized')->index();
            $table->string('email')->nullable()->index();
            $table->string('website')->nullable();
            $table->text('reason');
            $table->foreignId('added_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('added_at')->useCurrent();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('removal_reason')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();

            $table->index(['phone_normalized', 'is_active']);
            $table->index(['email', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dnc_records');
    }
};
