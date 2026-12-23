<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pipeline_stages', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->unsignedSmallInteger('sort_order')->default(1);
            $table->string('color_hex', 20)->default('#3B82F6');
            $table->boolean('is_system')->default(true);
            $table->timestamps();
        });

        Schema::create('follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('meeting_id')->nullable()->constrained('meetings')->nullOnDelete();
            $table->foreignId('assigned_to')->constrained('users')->cascadeOnDelete(); // Closer or Booker
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            
            $table->enum('task_type', ['follow_up', 'demo', 'proposal', 'negotiation', 'call', 'other'])->default('follow_up');
            $table->string('title');
            $table->text('description')->nullable();
            $table->dateTime('due_date')->index();
            $table->enum('status', ['pending', 'in_progress', 'completed', 'cancelled'])->default('pending')->index();
            $table->timestamp('completed_at')->nullable();
            $table->text('outcome_notes')->nullable();
            
            $table->timestamps();

            $table->index(['lead_id', 'status']);
            $table->index(['assigned_to', 'status', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_ups');
        Schema::dropIfExists('pipeline_stages');
    }
};
