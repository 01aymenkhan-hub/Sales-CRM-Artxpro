<?php

namespace Database\Seeders;

use App\Models\PipelineStage;
use Illuminate\Database\Seeder;

class PipelineStageSeeder extends Seeder
{
    public function run(): void
    {
        $stages = [
            ['name' => 'New Assigned Client', 'slug' => 'new-assigned-client', 'sort_order' => 1, 'color_hex' => '#6366F1'],
            ['name' => 'First Meeting Scheduled', 'slug' => 'first-meeting-scheduled', 'sort_order' => 2, 'color_hex' => '#3B82F6'],
            ['name' => 'Meeting Completed', 'slug' => 'meeting-completed', 'sort_order' => 3, 'color_hex' => '#06B6D4'],
            ['name' => 'Interested', 'slug' => 'interested', 'sort_order' => 4, 'color_hex' => '#10B981'],
            ['name' => 'Follow-up Required', 'slug' => 'follow-up-required', 'sort_order' => 5, 'color_hex' => '#F59E0B'],
            ['name' => 'Demo Requested', 'slug' => 'demo-requested', 'sort_order' => 6, 'color_hex' => '#8B5CF6'],
            ['name' => 'Demo Scheduled', 'slug' => 'demo-scheduled', 'sort_order' => 7, 'color_hex' => '#A855F7'],
            ['name' => 'Proposal Requested', 'slug' => 'proposal-requested', 'sort_order' => 8, 'color_hex' => '#EC4899'],
            ['name' => 'Proposal Sent', 'slug' => 'proposal-sent', 'sort_order' => 9, 'color_hex' => '#F43F5E'],
            ['name' => 'Negotiation', 'slug' => 'negotiation', 'sort_order' => 10, 'color_hex' => '#D97706'],
            ['name' => 'Deal Closure Submitted', 'slug' => 'deal-closure-submitted', 'sort_order' => 11, 'color_hex' => '#EAB308'],
            ['name' => 'Closure Pending', 'slug' => 'closure-pending', 'sort_order' => 12, 'color_hex' => '#F97316'],
            ['name' => 'Deal Won', 'slug' => 'deal-won', 'sort_order' => 13, 'color_hex' => '#16A34A'],
            ['name' => 'Deal Lost', 'slug' => 'deal-lost', 'sort_order' => 14, 'color_hex' => '#DC2626'],
            ['name' => 'Not Interested', 'slug' => 'not-interested', 'sort_order' => 15, 'color_hex' => '#64748B'],
        ];

        foreach ($stages as $stage) {
            PipelineStage::firstOrCreate(['slug' => $stage['slug']], $stage);
        }
    }
}
