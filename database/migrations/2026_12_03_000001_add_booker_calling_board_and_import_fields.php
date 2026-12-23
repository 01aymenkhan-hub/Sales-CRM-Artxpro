<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('calling_board_columns')) {
            Schema::create('calling_board_columns', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->string('slug', 100)->unique();
                $table->string('system_key', 50)->nullable()->unique();
                $table->string('color', 30)->default('blue');
                $table->unsignedInteger('sort_order')->default(0)->index();
                $table->timestamps();
            });
        }

        // Seed the 8 default Calling Board columns in exact workflow order (idempotent)
        $now = now();
        $defaults = [
            ['name' => 'New Leads', 'slug' => 'new-leads', 'system_key' => 'new_leads', 'color' => 'slate', 'sort_order' => 1],
            ['name' => 'Interested', 'slug' => 'interested', 'system_key' => 'interested', 'color' => 'teal', 'sort_order' => 2],
            ['name' => 'Not Interested', 'slug' => 'not-interested', 'system_key' => 'not_interested', 'color' => 'rose', 'sort_order' => 3],
            ['name' => 'Call Failed', 'slug' => 'call-failed', 'system_key' => 'call_failed', 'color' => 'amber', 'sort_order' => 4],
            ['name' => 'VM', 'slug' => 'vm', 'system_key' => 'vm', 'color' => 'purple', 'sort_order' => 5],
            ['name' => 'Email', 'slug' => 'email', 'system_key' => 'email', 'color' => 'sky', 'sort_order' => 6],
            ['name' => 'Send Proposal', 'slug' => 'send-proposal', 'system_key' => 'send_proposal', 'color' => 'indigo', 'sort_order' => 7],
            ['name' => 'Book Meeting', 'slug' => 'book-meeting', 'system_key' => 'book_meeting', 'color' => 'emerald', 'sort_order' => 8],
        ];

        foreach ($defaults as $col) {
            $exists = DB::table('calling_board_columns')->where('system_key', $col['system_key'])->exists();
            if (!$exists) {
                DB::table('calling_board_columns')->insert(array_merge($col, [
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
            }
        }

        Schema::table('leads', function (Blueprint $table) {
            if (!Schema::hasColumn('leads', 'source_of_lead')) {
                $table->string('source_of_lead', 60)->nullable()->after('lead_source');
            }
            if (!Schema::hasColumn('leads', 'source_of_person')) {
                $table->string('source_of_person', 60)->nullable()->after('source_of_lead');
            }
            if (!Schema::hasColumn('leads', 'calling_column_id')) {
                $table->foreignId('calling_column_id')->nullable()->after('status')
                    ->constrained('calling_board_columns')->nullOnDelete();
            }
            if (!Schema::hasColumn('leads', 'calling_status_updated_at')) {
                $table->timestamp('calling_status_updated_at')->nullable()->after('calling_column_id');
            }
            if (!Schema::hasColumn('leads', 'customer_response')) {
                $table->text('customer_response')->nullable()->after('notes');
            }
            if (!Schema::hasColumn('leads', 'document_link')) {
                $table->string('document_link', 500)->nullable()->after('customer_response');
            }

            $table->index(['assigned_booker_id', 'calling_column_id'], 'leads_booker_calling_col_idx');
            $table->index('industry', 'leads_industry_idx');
            $table->index('city', 'leads_city_idx');
            $table->index('location', 'leads_area_idx');
            $table->index('country', 'leads_country_idx');
            $table->index('created_at', 'leads_created_at_idx');
        });

        Schema::table('lead_import_batches', function (Blueprint $table) {
            if (!Schema::hasColumn('lead_import_batches', 'source_of_lead')) {
                $table->string('source_of_lead', 60)->nullable()->after('selected_sheet');
            }
            if (!Schema::hasColumn('lead_import_batches', 'source_of_person')) {
                $table->string('source_of_person', 60)->nullable()->after('source_of_lead');
            }
        });
    }

    public function down(): void
    {
        Schema::table('lead_import_batches', function (Blueprint $table) {
            $cols = array_values(array_filter(['source_of_lead', 'source_of_person'], fn($c) => Schema::hasColumn('lead_import_batches', $c)));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('leads', function (Blueprint $table) {
            if (Schema::hasColumn('leads', 'calling_column_id')) {
                $table->dropConstrainedForeignId('calling_column_id');
            }
            foreach (['leads_booker_calling_col_idx', 'leads_industry_idx', 'leads_city_idx', 'leads_area_idx', 'leads_country_idx', 'leads_created_at_idx'] as $idx) {
                try {
                    $table->dropIndex($idx);
                } catch (\Throwable $e) {
                }
            }
            $cols = array_values(array_filter(
                ['source_of_lead', 'source_of_person', 'calling_status_updated_at', 'customer_response', 'document_link'],
                fn($c) => Schema::hasColumn('leads', $c)
            ));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::dropIfExists('calling_board_columns');
    }
};
