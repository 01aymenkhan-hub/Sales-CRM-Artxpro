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
                'slug' => 'first-booking',
                'title' => 'First Booking',
                'description' => 'Successfully booked your first verified client discovery meeting.',
                'category' => 'booker',
                'icon' => 'calendar-check',
                'color' => 'blue',
                'metric_key' => 'total_meetings_booked',
                'threshold_value' => 1,
                'points' => 100,
            ],
            [
                'slug' => 'booking-momentum',
                'title' => 'Consistency',
                'description' => 'Booked 10 or more verified client discovery meetings.',
                'category' => 'booker',
                'icon' => 'flame',
                'color' => 'amber',
                'metric_key' => 'total_meetings_booked',
                'threshold_value' => 10,
                'points' => 250,
            ],
            [
                'slug' => 'conversion-master',
                'title' => 'Conversion Master',
                'description' => 'Achieved at least 25% lead-to-meeting booking conversion with 5+ booked meetings.',
                'category' => 'booker',
                'icon' => 'trending-up',
                'color' => 'teal',
                'metric_key' => 'booker_conversion_master',
                'threshold_value' => 25,
                'points' => 400,
            ],
            [
                'slug' => 'top-booker',
                'title' => 'Top Booker',
                'description' => 'Ranked #1 on the Booker Leaderboard for a verified performance period.',
                'category' => 'booker',
                'icon' => 'crown',
                'color' => 'purple',
                'metric_key' => 'leaderboard_top_booker',
                'threshold_value' => 1,
                'points' => 500,
            ],
            [
                'slug' => 'first-win',
                'title' => 'First Win',
                'description' => 'Closed your first Admin-approved deal and welcomed a new client.',
                'category' => 'closer',
                'icon' => 'trophy',
                'color' => 'emerald',
                'metric_key' => 'total_deals_won',
                'threshold_value' => 1,
                'points' => 150,
            ],
            [
                'slug' => 'deal-champion',
                'title' => 'Deal Champion',
                'description' => 'Closed $50,000 or more in total Admin-approved deal value.',
                'category' => 'closer',
                'icon' => 'gem',
                'color' => 'purple',
                'metric_key' => 'total_approved_revenue',
                'threshold_value' => 50000,
                'points' => 600,
            ],
            [
                'slug' => 'closer-streak',
                'title' => 'Deal Maker',
                'description' => 'Secured 5 or more Admin-approved deals in the CRM.',
                'category' => 'closer',
                'icon' => 'award',
                'color' => 'blue',
                'metric_key' => 'total_deals_won',
                'threshold_value' => 5,
                'points' => 400,
            ],
            [
                'slug' => 'top-closer',
                'title' => 'Top Closer',
                'description' => 'Ranked #1 on the Closer Leaderboard for a verified performance period.',
                'category' => 'closer',
                'icon' => 'crown',
                'color' => 'amber',
                'metric_key' => 'leaderboard_top_closer',
                'threshold_value' => 1,
                'points' => 500,
            ],
            [
                'slug' => 'goal-crusher',
                'title' => 'Goal Crusher',
                'description' => 'Reached 100% or higher completion on an assigned sales target.',
                'category' => 'all',
                'icon' => 'target',
                'color' => 'rose',
                'metric_key' => 'targets_completed',
                'threshold_value' => 1,
                'points' => 300,
            ],
            [
                'slug' => 'follow-up-pro',
                'title' => 'Follow-Up Pro',
                'description' => 'Completed 10 or more scheduled follow-up activities on time.',
                'category' => 'all',
                'icon' => 'check-circle-2',
                'color' => 'teal',
                'metric_key' => 'followups_completed',
                'threshold_value' => 10,
                'points' => 200,
            ],
        ];

        foreach ($achievements as $ach) {
            Achievement::updateOrCreate(['slug' => $ach['slug']], $ach);
        }
    }
}
