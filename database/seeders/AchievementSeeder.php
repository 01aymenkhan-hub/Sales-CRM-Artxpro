<?php

namespace Database\Seeders;

use App\Models\Achievement;
use Illuminate\Database\Seeder;

class AchievementSeeder extends Seeder
{
    public function run(): void
    {
        $achievements = [
            [
                'slug' => 'first-meeting-booked',
                'title' => 'First Consultation Booked',
                'description' => 'Booked your first client consultation (online or physical).',
                'category' => 'sales_person',
                'icon' => 'calendar-check',
                'color' => 'blue',
                'metric_key' => 'total_meetings_booked',
                'threshold_value' => 1,
                'points' => 0,
            ],
            [
                'slug' => 'meeting-momentum',
                'title' => 'Consistent Scheduler',
                'description' => 'Booked 10 or more client consultations.',
                'category' => 'sales_person',
                'icon' => 'calendar-days',
                'color' => 'teal',
                'metric_key' => 'total_meetings_booked',
                'threshold_value' => 10,
                'points' => 0,
            ],
            [
                'slug' => 'first-win',
                'title' => 'First Deal Won',
                'description' => 'Closed your first deal with verified client payment receipt.',
                'category' => 'sales_person',
                'icon' => 'trophy',
                'color' => 'emerald',
                'metric_key' => 'total_deals_won',
                'threshold_value' => 1,
                'points' => 0,
            ],
            [
                'slug' => 'deal-maker',
                'title' => 'Deal Maker',
                'description' => 'Closed 5 or more deals with payment receipts.',
                'category' => 'sales_person',
                'icon' => 'award',
                'color' => 'blue',
                'metric_key' => 'total_deals_won',
                'threshold_value' => 5,
                'points' => 0,
            ],
            [
                'slug' => 'cross-sell-specialist',
                'title' => 'Client Expansion Specialist',
                'description' => 'Closed 3 or more upsell / additional service deals with existing clients.',
                'category' => 'sales_person',
                'icon' => 'repeat',
                'color' => 'purple',
                'metric_key' => 'existing_client_deals_won',
                'threshold_value' => 3,
                'points' => 0,
            ],
            [
                'slug' => 'top-performer',
                'title' => 'Top Sales Performer',
                'description' => 'Ranked #1 on the Sales Team Leaderboard for a verified period.',
                'category' => 'sales_person',
                'icon' => 'crown',
                'color' => 'amber',
                'metric_key' => 'leaderboard_top_sales_person',
                'threshold_value' => 1,
                'points' => 0,
            ],
            [
                'slug' => 'goal-crusher',
                'title' => 'Target Achiever',
                'description' => 'Reached 100% or higher completion on an assigned sales target.',
                'category' => 'all',
                'icon' => 'target',
                'color' => 'emerald',
                'metric_key' => 'targets_completed',
                'threshold_value' => 1,
                'points' => 0,
            ],
            [
                'slug' => 'follow-up-pro',
                'title' => 'Follow-Up Discipline',
                'description' => 'Completed 10 or more scheduled follow-up activities on time.',
                'category' => 'all',
                'icon' => 'check-circle-2',
                'color' => 'teal',
                'metric_key' => 'followups_completed',
                'threshold_value' => 10,
                'points' => 0,
            ],
        ];

        // Remove legacy booker/closer slugs
        Achievement::whereIn('slug', ['first-booking', 'booking-momentum', 'conversion-master', 'top-booker', 'closer-streak', 'top-closer', 'deal-champion'])->delete();

        foreach ($achievements as $ach) {
            Achievement::updateOrCreate(['slug' => $ach['slug']], $ach);
        }
    }
}
