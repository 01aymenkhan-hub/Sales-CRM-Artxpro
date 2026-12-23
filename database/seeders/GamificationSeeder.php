<?php

namespace Database\Seeders;

use App\Models\GamificationLevel;
use App\Models\GamificationMission;
use App\Models\GamificationPointRule;
use Illuminate\Database\Seeder;

class GamificationSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Starter Editable Point Rules (separate Booker & Closer rules; phone_copied & reschedules/cancellations default to 0 pts)
        $pointRules = [
            // Booker point rules
            ['role_name' => 'booker', 'event_key' => 'lead_imported', 'label' => 'Lead Imported / Assigned', 'description' => 'Credited when a valid prospect is imported or added.', 'points' => 2, 'counts_for_streak' => true],
            ['role_name' => 'booker', 'event_key' => 'lead_created', 'label' => 'Manual Lead Added', 'description' => 'Credited when a new lead is manually added.', 'points' => 5, 'counts_for_streak' => true],
            ['role_name' => 'booker', 'event_key' => 'logged_call', 'label' => 'Logged Prospect Call', 'description' => 'Credited strictly for logged calls (distinct from phone copies & status moves).', 'points' => 10, 'counts_for_streak' => true],
            ['role_name' => 'booker', 'event_key' => 'client_response', 'label' => 'Interested Client Response', 'description' => 'Credited when prospect interest & response notes are captured.', 'points' => 15, 'counts_for_streak' => true],
            ['role_name' => 'booker', 'event_key' => 'board_status_move', 'label' => 'Calling Board Status Update', 'description' => 'Distinct board status move record (tracked separately from calls).', 'points' => 2, 'counts_for_streak' => true],
            ['role_name' => 'booker', 'event_key' => 'phone_copied', 'label' => 'Phone Number Copied', 'description' => 'Tracked distinctly for audit & reporting; does not inflate call score.', 'points' => 0, 'counts_for_streak' => false],
            ['role_name' => 'booker', 'event_key' => 'meeting_booked', 'label' => 'First Meeting Booked', 'description' => 'Awarded only after the meeting record is successfully created.', 'points' => 40, 'counts_for_streak' => true],
            ['role_name' => 'booker', 'event_key' => 'meeting_qualified', 'label' => 'Booking Verified Qualified', 'description' => 'Bonus points when assigned Closer or Admin confirms booking as Qualified.', 'points' => 60, 'counts_for_streak' => true],
            ['role_name' => 'booker', 'event_key' => 'followup_completed', 'label' => 'Callback / Follow-Up Completed', 'description' => 'Credited when a scheduled callback task is completed.', 'points' => 10, 'counts_for_streak' => true],
            ['role_name' => 'booker', 'event_key' => 'meeting_rescheduled', 'label' => 'Meeting Reschedule Requested', 'description' => 'Tracked separately from new bookings.', 'points' => 0, 'counts_for_streak' => false],
            ['role_name' => 'booker', 'event_key' => 'meeting_cancelled', 'label' => 'Meeting Cancelled', 'description' => 'Tracked separately from new bookings.', 'points' => 0, 'counts_for_streak' => false],

            // Closer point rules
            ['role_name' => 'closer', 'event_key' => 'logged_call', 'label' => 'Closer Follow-Up Call', 'description' => 'Credited for logged prospect/client calls.', 'points' => 10, 'counts_for_streak' => true],
            ['role_name' => 'closer', 'event_key' => 'client_response', 'label' => 'Client Feedback / Response', 'description' => 'Credited when prospect feedback is recorded.', 'points' => 15, 'counts_for_streak' => true],
            ['role_name' => 'closer', 'event_key' => 'meeting_held', 'label' => 'Consultation Held (Attended)', 'description' => 'Credited when a scheduled consultation is recorded as Meeting Held.', 'points' => 35, 'counts_for_streak' => true],
            ['role_name' => 'closer', 'event_key' => 'meeting_outcome_recorded', 'label' => 'Meeting Outcome Logged', 'description' => 'Credited when structured consultation outcome notes are logged.', 'points' => 15, 'counts_for_streak' => true],
            ['role_name' => 'closer', 'event_key' => 'followup_completed', 'label' => 'Follow-Up Task Completed', 'description' => 'Credited when an assigned follow-up task is completed.', 'points' => 20, 'counts_for_streak' => true],
            ['role_name' => 'closer', 'event_key' => 'followup_meeting_booked', 'label' => 'Follow-Up Meeting Scheduled', 'description' => 'Credited when a Demo, Proposal, or Negotiation follow-up meeting is booked.', 'points' => 30, 'counts_for_streak' => true],
            ['role_name' => 'closer', 'event_key' => 'deal_won', 'label' => 'Admin-Approved Deal Won', 'description' => 'Credited strictly when Sales Head / Admin approves the Deal Closure.', 'points' => 250, 'counts_for_streak' => true],
            ['role_name' => 'closer', 'event_key' => 'meeting_rescheduled', 'label' => 'Meeting Rescheduled', 'description' => 'Tracked separately from attended consultations.', 'points' => 0, 'counts_for_streak' => false],
            ['role_name' => 'closer', 'event_key' => 'meeting_cancelled', 'label' => 'Meeting Cancelled', 'description' => 'Tracked separately from attended consultations.', 'points' => 0, 'counts_for_streak' => false],
        ];

        foreach ($pointRules as $rule) {
            GamificationPointRule::firstOrCreate(
                ['role_name' => $rule['role_name'], 'event_key' => $rule['event_key']],
                $rule
            );
        }

        // 2. Starter Editable Role Levels (Admin can edit names, thresholds, retention targets, icons, colors, profile titles & rewards)
        $levels = [
            // Booker Levels
            [
                'role_name' => 'booker', 'slug' => 'booker-silver', 'name' => 'Silver', 'display_order' => 1,
                'metric_key' => 'meetings_booked', 'threshold_value' => 3,
                'retention_metric_key' => 'meetings_booked', 'retention_threshold' => 2,
                'badge_name' => 'Silver Prospector',
                'icon' => 'shield', 'color' => 'slate', 'profile_title' => 'Silver Prospector',
                'reward_label' => 'Spotlight in Weekly Team Hub', 'bonus_points' => 100,
            ],
            [
                'role_name' => 'booker', 'slug' => 'booker-gold', 'name' => 'Gold', 'display_order' => 2,
                'metric_key' => 'meetings_booked', 'threshold_value' => 10,
                'retention_metric_key' => 'meetings_booked', 'retention_threshold' => 5,
                'badge_name' => 'Gold Pipeline Builder',
                'icon' => 'medal', 'color' => 'amber', 'profile_title' => 'Gold Pipeline Builder',
                'reward_label' => 'Priority Lead Batch Access', 'bonus_points' => 250,
            ],
            [
                'role_name' => 'booker', 'slug' => 'booker-platinum', 'name' => 'Platinum', 'display_order' => 3,
                'metric_key' => 'meetings_booked', 'threshold_value' => 25,
                'retention_metric_key' => 'meetings_booked', 'retention_threshold' => 10,
                'badge_name' => 'Platinum Appointment Setter',
                'icon' => 'gem', 'color' => 'purple', 'profile_title' => 'Platinum Setter',
                'reward_label' => 'Monthly Performance Bonus Tier', 'bonus_points' => 500,
            ],
            [
                'role_name' => 'booker', 'slug' => 'booker-expert', 'name' => 'Expert', 'display_order' => 4,
                'metric_key' => 'meetings_booked', 'threshold_value' => 50,
                'retention_metric_key' => 'meetings_booked', 'retention_threshold' => 18,
                'badge_name' => 'Elite Outreach Expert',
                'icon' => 'crown', 'color' => 'emerald', 'profile_title' => 'Outreach Expert',
                'reward_label' => 'Quarterly Executive Recognition Award', 'bonus_points' => 1000,
            ],

            // Closer Levels
            [
                'role_name' => 'closer', 'slug' => 'closer-silver', 'name' => 'Silver', 'display_order' => 1,
                'metric_key' => 'deals_won', 'threshold_value' => 1,
                'retention_metric_key' => 'deals_won', 'retention_threshold' => 1,
                'badge_name' => 'Silver Deal Maker',
                'icon' => 'shield', 'color' => 'slate', 'profile_title' => 'Silver Closer',
                'reward_label' => 'Spotlight in Weekly Team Hub', 'bonus_points' => 150,
            ],
            [
                'role_name' => 'closer', 'slug' => 'closer-gold', 'name' => 'Gold', 'display_order' => 2,
                'metric_key' => 'deals_won', 'threshold_value' => 5,
                'retention_metric_key' => 'deals_won', 'retention_threshold' => 2,
                'badge_name' => 'Gold Revenue Driver',
                'icon' => 'medal', 'color' => 'amber', 'profile_title' => 'Gold Closer',
                'reward_label' => 'Commission Accelerator Eligible', 'bonus_points' => 350,
            ],
            [
                'role_name' => 'closer', 'slug' => 'closer-pro', 'name' => 'Pro', 'display_order' => 3,
                'metric_key' => 'deals_won', 'threshold_value' => 12,
                'retention_metric_key' => 'deals_won', 'retention_threshold' => 4,
                'badge_name' => 'Pro Enterprise Closer',
                'icon' => 'gem', 'color' => 'purple', 'profile_title' => 'Pro Closer',
                'reward_label' => 'Executive President Club Nominee', 'bonus_points' => 750,
            ],
            [
                'role_name' => 'closer', 'slug' => 'closer-expert', 'name' => 'Expert', 'display_order' => 4,
                'metric_key' => 'deals_won', 'threshold_value' => 25,
                'retention_metric_key' => 'deals_won', 'retention_threshold' => 8,
                'badge_name' => 'Revenue Architect Expert',
                'icon' => 'crown', 'color' => 'emerald', 'profile_title' => 'Revenue Expert',
                'reward_label' => 'Annual Champions Retreat Award', 'bonus_points' => 1500,
            ],
        ];

        foreach ($levels as $lvl) {
            $level = GamificationLevel::firstOrCreate(
                ['role_name' => $lvl['role_name'], 'slug' => $lvl['slug']],
                $lvl
            );
            if ($level->retention_threshold === null) {
                $level->update([
                    'retention_metric_key' => $lvl['retention_metric_key'],
                    'retention_threshold' => $lvl['retention_threshold'],
                ]);
            }
        }

        // 3. Starter Editable Daily, Weekly & Monthly Missions for Bookers & Closers
        $missions = [
            // Booker Missions
            [
                'role_name' => 'booker', 'period_type' => 'daily', 'title' => 'Daily Call Momentum',
                'description' => 'Log 10 real discovery calls with prospects today.',
                'event_key' => 'logged_call', 'target_value' => 10, 'reward_points' => 50,
                'badge_name' => 'Daily Dialer', 'icon' => 'phone-call', 'color' => 'blue',
                'profile_title' => null, 'reward_label' => null,
            ],
            [
                'role_name' => 'booker', 'period_type' => 'weekly', 'title' => 'Weekly Qualified Bookings',
                'description' => 'Secure 5 Closer-verified Qualified meetings this week.',
                'event_key' => 'meeting_qualified', 'target_value' => 5, 'reward_points' => 200,
                'badge_name' => 'Weekly Setter', 'icon' => 'calendar-check', 'color' => 'teal',
                'profile_title' => 'Weekly Pace Setter', 'reward_label' => 'Team Shoutout',
            ],
            [
                'role_name' => 'booker', 'period_type' => 'monthly', 'title' => 'Monthly Pipeline Champion',
                'description' => 'Deliver 15 Closer-verified Qualified meetings this month.',
                'event_key' => 'meeting_qualified', 'target_value' => 15, 'reward_points' => 600,
                'badge_name' => 'Monthly Booker MVP', 'icon' => 'trophy', 'color' => 'amber',
                'profile_title' => 'Monthly Pipeline Champion', 'reward_label' => 'Monthly MVP Bonus',
            ],

            // Closer Missions
            [
                'role_name' => 'closer', 'period_type' => 'daily', 'title' => 'Daily Follow-Up Discipline',
                'description' => 'Complete 3 assigned client follow-up tasks today.',
                'event_key' => 'followup_completed', 'target_value' => 3, 'reward_points' => 60,
                'badge_name' => 'Sharp Closer', 'icon' => 'check-circle-2', 'color' => 'teal',
                'profile_title' => null, 'reward_label' => null,
            ],
            [
                'role_name' => 'closer', 'period_type' => 'weekly', 'title' => 'Weekly Consultation Mastery',
                'description' => 'Conduct and log 5 attended consultations this week.',
                'event_key' => 'meeting_held', 'target_value' => 5, 'reward_points' => 220,
                'badge_name' => 'Consultation Pro', 'icon' => 'video', 'color' => 'purple',
                'profile_title' => 'Consultation Pro', 'reward_label' => 'Weekly Closer Spotlight',
            ],
            [
                'role_name' => 'closer', 'period_type' => 'monthly', 'title' => 'Monthly Revenue Closer',
                'description' => 'Close 3 Admin-approved deals this month.',
                'event_key' => 'deal_won', 'target_value' => 3, 'reward_points' => 750,
                'badge_name' => 'Monthly Deal Champion', 'icon' => 'crown', 'color' => 'emerald',
                'profile_title' => 'Monthly Revenue Leader', 'reward_label' => 'Monthly Closer Award',
            ],
        ];

        foreach ($missions as $m) {
            GamificationMission::firstOrCreate(
                [
                    'role_name' => $m['role_name'],
                    'period_type' => $m['period_type'],
                    'title' => $m['title'],
                ],
                $m
            );
        }
    }
}
