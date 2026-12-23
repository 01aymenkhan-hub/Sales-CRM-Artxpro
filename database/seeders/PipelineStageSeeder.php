<?php

namespace Database\Seeders;

use App\Models\PipelineStage;
use Illuminate\Database\Seeder;

class PipelineStageSeeder extends Seeder
{
    public function run(): void
    {
        $stages = [
            ['name' => 'New Lead', 'slug' => 'new', 'sort_order' => 1, 'color_hex' => '#6366F1'],
            ['name' => 'Contacted', 'slug' => 'contacted', 'sort_order' => 2, 'color_hex' => '#3B82F6'],
            ['name' => 'Interested', 'slug' => 'interested', 'sort_order' => 3, 'color_hex' => '#10B981'],
            ['name' => 'Meeting Scheduled', 'slug' => 'meeting-scheduled', 'sort_order' => 4, 'color_hex' => '#0EA5E9'],
            ['name' => 'Meeting Completed', 'slug' => 'meeting-completed', 'sort_order' => 5, 'color_hex' => '#06B6D4'],
            ['name' => 'Follow-up Required', 'slug' => 'follow-up-required', 'sort_order' => 6, 'color_hex' => '#F59E0B'],
            ['name' => 'Proposal Sent', 'slug' => 'proposal-sent', 'sort_order' => 7, 'color_hex' => '#EC4899'],
            ['name' => 'Negotiation', 'slug' => 'negotiation', 'sort_order' => 8, 'color_hex' => '#D97706'],
            ['name' => 'Deal Submitted (Awaiting Receipt)', 'slug' => 'awaiting-payment-receipt', 'sort_order' => 9, 'color_hex' => '#F97316'],
            ['name' => 'Deal Won', 'slug' => 'deal-won', 'sort_order' => 10, 'color_hex' => '#16A34A'],
            ['name' => 'Deal Lost', 'slug' => 'deal-lost', 'sort_order' => 11, 'color_hex' => '#DC2626'],
            ['name' => 'Not Interested', 'slug' => 'not-interested', 'sort_order' => 12, 'color_hex' => '#64748B'],
        ];

        foreach ($stages as $stage) {
            PipelineStage::updateOrCreate(['slug' => $stage['slug']], $stage);
        }
    }
}
