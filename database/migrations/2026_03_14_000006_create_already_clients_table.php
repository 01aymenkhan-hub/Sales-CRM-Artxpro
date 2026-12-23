<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('already_clients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->unsignedBigInteger('deal_closure_request_id')->nullable(); // linked when created
            $table->string('business_name');
            $table->string('client_name')->nullable();
            $table->string('phone')->index();
            $table->string('phone_normalized')->index();
            $table->string('email')->nullable()->index();
            $table->string('website')->nullable();
            $table->string('website_domain')->nullable()->index();
            $table->decimal('approved_deal_amount', 12, 2)->default(0.00);
            $table->string('currency', 10)->default('USD');
            $table->foreignId('approved_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('approved_at')->useCurrent();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['phone_normalized', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('already_clients');
    }
};
