<?php

namespace Tests\Feature;

use App\Models\CrmNotification;
use App\Models\FollowUp;
use App\Models\GamificationEvent;
use App\Models\GamificationLevel;
use App\Models\GamificationMission;
use App\Models\GamificationRuleRevision;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\PerformanceReport;
use App\Models\UserLevelRetentionLog;
use App\Models\UserLevelUnlock;
use App\Models\UserMissionCompletion;
use App\Models\UserWorkingSchedule;
use App\Services\GamificationService;
use App\Services\NormalizationService;
use App\Services\PerformanceReportService;
use Carbon\Carbon;
use Tests\TestCase;

class GamificationAndThemeUpgradeTest extends TestCase
{
    private function seedSchedule(int $userId): void
    {
        for ($d = 0; $d <= 6; $d++) {
            UserWorkingSchedule::create([
                'user_id' => $userId,
                'day_of_week' => $d,
                'is_working_day' => true,
                'start_time' => '08:00:00',
                'end_time' => '20:00:00',
            ]);
        }
    }

    public function test_three_theme_switching_persists_and_renders_consistent_parity_across_light_dark_and_gamification(): void
    {
        $admin = $this->createAdmin(['theme_preference' => 'light']);
        $booker = $this->createBooker(['theme_preference' => 'light']);
        $closer = $this->createCloser(['theme_preference' => 'light']);

        // Switch Booker to Gamification via theme switcher endpoint
        $this->actingAs($booker)
            ->postJson(route('theme.toggle'), ['theme' => 'gamification'])
            ->assertOk()
            ->assertJson(['success' => true, 'theme' => 'gamification']);

        $booker->refresh();
        $this->assertEquals('gamification', $booker->theme_preference);

        // Booker dashboard renders Gamification theme with 3-theme controls, dedicated My Score hero, Next Achievement ring, rebuilt sidebar & calendar
        $gamDash = $this->actingAs($booker)->get(route('dashboard'));
        $gamDash->assertOk()
            ->assertSee('data-theme="gamification"', false)
            ->assertSee('data-theme-select="light"', false)
            ->assertSee('data-theme-select="dark"', false)
            ->assertSee('data-theme-select="gamification"', false)
            ->assertSee('My Score')
            ->assertSee('Next Achievement')
            ->assertSee('gam-score-hero', false)
            ->assertSee('data-segmented-ring', false)
            ->assertSee('sidebar-icon-tile', false)
            ->assertSee('crm-sidebar-footer-card', false)
            ->assertSee('Active &amp; Completed Missions', false)
            ->assertSee('Activity Calendar');

        // Switch to Dark, then Light -> same features remain available while data-theme adapts
        $this->actingAs($booker)->postJson(route('theme.toggle'), ['theme' => 'dark'])->assertOk()->assertJson(['theme' => 'dark']);
        $this->actingAs($booker)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-theme="dark"', false)
            ->assertSee('My Score')
            ->assertSee('Next Achievement')
            ->assertSee('Activity Calendar');

        $this->actingAs($booker)->postJson(route('theme.toggle'), ['theme' => 'light'])->assertOk()->assertJson(['theme' => 'light']);
        $this->actingAs($booker)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-theme="light"', false)
            ->assertSee('My Score')
            ->assertSee('Next Achievement');

        // Profile update persists Gamification preference cleanly
        $this->actingAs($closer)->put(route('profile.update'), [
            'name' => $closer->name,
            'phone' => '+15550001111',
            'country' => 'United States',
            'timezone' => 'America/New_York',
            'theme_preference' => 'gamification',
        ])->assertRedirect();

        $closer->refresh();
        $this->assertEquals('gamification', $closer->theme_preference);

        // Admin & Closer dashboards also render cleanly in Gamification theme
        $this->actingAs($closer)->get(route('dashboard'))->assertOk()->assertSee('data-theme="gamification"', false);
        $this->actingAs($admin)->postJson(route('theme.toggle'), ['theme' => 'gamification'])->assertOk();
        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertSee('data-theme="gamification"', false);
    }

    public function test_admin_gamification_settings_rbac_empty_setup_state_and_rule_revisions(): void
    {
        $admin = $this->createAdmin();
        $booker = $this->createBooker();
        $closer = $this->createCloser();

        // Strict RBAC: Booker & Closer blocked from Admin Gamification Settings
        $this->actingAs($booker)->get(route('gamification.settings'))->assertStatus(403);
        $this->actingAs($closer)->get(route('gamification.settings'))->assertStatus(403);
        $this->actingAs($booker)->post(route('gamification.settings.levels.store'), [])->assertStatus(403);

        // When no rules exist yet, Admin sees a helpful empty setup state
        $emptyRes = $this->actingAs($admin)->get(route('gamification.settings'));
        $emptyRes->assertOk()
            ->assertSee('Set Up Booker Gamification Rules')
            ->assertSee('Load Recommended Starter Rules');

        // Admin creates custom Level, edits it, and revision log records both changes
        $this->actingAs($admin)->post(route('gamification.settings.levels.store'), [
            'role_name' => 'booker',
            'name' => 'Emerald Tier',
            'display_order' => 1,
            'metric_key' => 'logged_calls',
            'threshold_value' => 5,
            'badge_name' => 'Emerald Caller',
            'profile_title' => 'Emerald Prospector',
            'reward_label' => 'Team Lunch Voucher',
            'bonus_points' => 75,
            'icon' => 'gem',
            'color' => 'emerald',
        ])->assertRedirect();

        $level = GamificationLevel::where('name', 'Emerald Tier')->firstOrFail();
        $this->assertDatabaseHas('gamification_rule_revisions', [
            'rule_type' => 'level',
            'rule_id' => $level->id,
            'action' => 'created',
            'changed_by' => $admin->id,
        ]);

        // Admin updates Level -> version increments & revision is logged
        $this->actingAs($admin)->put(route('gamification.settings.levels.update', $level->id), [
            'name' => 'Emerald Elite',
            'display_order' => 1,
            'metric_key' => 'logged_calls',
            'threshold_value' => 8,
            'badge_name' => 'Emerald Elite Caller',
            'profile_title' => 'Emerald Elite',
            'reward_label' => 'VIP Recognition',
            'bonus_points' => 100,
            'is_active' => 1,
        ])->assertRedirect();

        $level->refresh();
        $this->assertEquals('Emerald Elite', $level->name);
        $this->assertEquals(2, $level->rule_version);
        $this->assertEquals(2, GamificationRuleRevision::where('rule_type', 'level')->where('rule_id', $level->id)->count());
    }

    public function test_booker_and_closer_complete_admin_configured_missions_through_real_crm_actions_with_no_duplicates_and_report_reconciliation(): void
    {
        $admin = $this->createAdmin(['name' => 'Executive Admin', 'timezone' => 'America/New_York']);
        $booker = $this->createBooker(['name' => 'Maya Booker', 'timezone' => 'America/New_York']);
        $otherBooker = $this->createBooker(['name' => 'Other Booker', 'timezone' => 'America/New_York']);
        $closer = $this->createCloser(['name' => 'Devon Closer', 'timezone' => 'America/New_York']);
        $this->seedSchedule($booker->id);
        $this->seedSchedule($closer->id);

        // 1. Admin configures separate Booker & Closer point rules, levels & missions
        $this->actingAs($admin)->post(route('gamification.settings.point_rules.store'), [
            'role_name' => 'booker',
            'event_key' => 'logged_call',
            'label' => 'Logged Prospect Call',
            'points' => 25,
            'counts_for_streak' => 1,
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('gamification.settings.point_rules.store'), [
            'role_name' => 'booker',
            'event_key' => 'phone_copied',
            'label' => 'Phone Copied',
            'points' => 0,
            'counts_for_streak' => 0,
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('gamification.settings.point_rules.store'), [
            'role_name' => 'closer',
            'event_key' => 'followup_completed',
            'label' => 'Follow-Up Completed',
            'points' => 30,
            'counts_for_streak' => 1,
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('gamification.settings.point_rules.store'), [
            'role_name' => 'closer',
            'event_key' => 'followup_meeting_booked',
            'label' => 'Follow-Up Meeting Scheduled',
            'points' => 50,
            'counts_for_streak' => 1,
        ])->assertRedirect();

        // Booker Levels: Level 1 at 2 calls, Level 2 at 5 calls (to verify "2 of 5 logged calls · 3 to unlock"!)
        $this->actingAs($admin)->post(route('gamification.settings.levels.store'), [
            'role_name' => 'booker',
            'name' => 'Silver',
            'display_order' => 1,
            'metric_key' => 'logged_calls',
            'threshold_value' => 2,
            'badge_name' => 'Silver Dialer',
            'profile_title' => 'Silver Prospector',
            'reward_label' => 'Priority Leads',
            'bonus_points' => 50,
            'icon' => 'shield',
            'color' => 'slate',
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('gamification.settings.levels.store'), [
            'role_name' => 'booker',
            'name' => 'Gold',
            'display_order' => 2,
            'metric_key' => 'logged_calls',
            'threshold_value' => 5,
            'badge_name' => 'Gold Dialer',
            'profile_title' => 'Gold Prospector',
            'bonus_points' => 150,
            'icon' => 'medal',
            'color' => 'amber',
        ])->assertRedirect();

        // Booker Daily Mission: 2 logged calls -> +100 pts + Badge "Daily Sprint"
        $this->actingAs($admin)->post(route('gamification.settings.missions.store'), [
            'role_name' => 'booker',
            'period_type' => 'daily',
            'title' => 'Daily Dial Sprint',
            'description' => 'Log 2 real discovery calls today.',
            'event_key' => 'logged_call',
            'target_value' => 2,
            'reward_points' => 100,
            'badge_name' => 'Daily Sprint',
            'profile_title' => 'Daily Dial Master',
            'reward_label' => 'Coffee Voucher',
        ])->assertRedirect();

        // Closer Level + Weekly Mission on Follow-Up Meeting Booked
        $this->actingAs($admin)->post(route('gamification.settings.levels.store'), [
            'role_name' => 'closer',
            'name' => 'Pro Closer',
            'display_order' => 1,
            'metric_key' => 'followup_meetings_booked',
            'threshold_value' => 1,
            'badge_name' => 'Closer Accelerator',
            'profile_title' => 'Pro Closer',
            'reward_label' => 'Executive Spotlight',
            'bonus_points' => 120,
            'icon' => 'crown',
            'color' => 'purple',
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('gamification.settings.missions.store'), [
            'role_name' => 'closer',
            'period_type' => 'weekly',
            'title' => 'Weekly Follow-Up Builder',
            'description' => 'Schedule 1 follow-up consultation this week.',
            'event_key' => 'followup_meeting_booked',
            'target_value' => 1,
            'reward_points' => 150,
            'badge_name' => 'Follow-Up Champion',
            'profile_title' => 'Weekly Follow-Up Pro',
            'reward_label' => 'Closer Bonus Star',
        ])->assertRedirect();

        $bookerMission = GamificationMission::where('title', 'Daily Dial Sprint')->firstOrFail();
        $closerMission = GamificationMission::where('title', 'Weekly Follow-Up Builder')->firstOrFail();

        // 2. Booker performs REAL CRM actions
        $lead = Lead::create([
            'business_name' => 'Northstar Clinics',
            'phone' => '+15559991122',
            'phone_normalized' => NormalizationService::normalizePhone('+15559991122'),
            'assigned_booker_id' => $booker->id,
            'assigned_closer_id' => $closer->id,
            'status' => 'new',
        ]);

        // Phone copy -> recorded distinctly with 0 pts and must NOT count toward logged_call mission
        $this->actingAs($booker)->postJson(route('calling_board.lead.phone_copy', $lead->id), [
            'phone' => $lead->phone,
        ])->assertOk();

        $this->assertEquals(0, UserMissionCompletion::where('user_id', $booker->id)->count());
        $this->assertDatabaseHas('gamification_events', [
            'user_id' => $booker->id,
            'event_key' => 'phone_copied',
            'points' => 0,
        ]);

        // Log 2 real calls via Calling Board -> completes Daily Mission (+100) + unlocks Silver Level (+50) + 2*25=50 = 200 pts!
        $this->actingAs($booker)->postJson(route('calling_board.lead.log_call', $lead->id), [
            'outcome' => 'Connected',
            'notes' => 'Spoke with clinic director about digital growth.',
        ])->assertStatus(201);

        $this->actingAs($booker)->postJson(route('calling_board.lead.log_call', $lead->id), [
            'outcome' => 'Interested',
            'notes' => 'Director requested walkthrough details.',
        ])->assertStatus(201);

        /** @var GamificationService $gamService */
        $gamService = app(GamificationService::class);

        // Reassign lead to another Booker -> original Booker MUST keep 100% of their earned credit!
        $lead->update(['assigned_booker_id' => $otherBooker->id]);

        // Duplicate/retry guard: re-evaluating progress multiple times MUST NOT duplicate points, unlocks or notifications!
        $gamService->evaluateUserProgress($booker);
        $gamService->evaluateUserProgress($booker);

        $this->assertEquals(200, $gamService->computeTotalScore($booker));
        $this->assertEquals(1, UserMissionCompletion::where('user_id', $booker->id)->where('mission_id', $bookerMission->id)->count());
        $this->assertEquals(1, UserLevelUnlock::where('user_id', $booker->id)->count());

        // Verify exact gap string for Next Level (Gold: 2 of 5 logged calls · 3 to unlock)
        $bookerSummary = $gamService->getUserGamificationSummary($booker);
        $this->assertEquals('Silver', $bookerSummary['current_level']['level']->name);
        $this->assertEquals('2 of 5 logged calls · 3 to unlock', $bookerSummary['next_level']['exact_requirement_text']);
        $this->assertGreaterThanOrEqual(1, $bookerSummary['streak']['current_days']);

        // Verify Mission Detail JSON shows contributing CRM events
        $this->actingAs($booker)->getJson(route('gamification.missions.show', $bookerMission->id))
            ->assertOk()
            ->assertJsonPath('mission.is_completed', true)
            ->assertJsonCount(2, 'mission.contributing_events');

        // Verify notifications created once for mission + level
        $this->assertEquals(2, CrmNotification::where('user_id', $booker->id)->where('category', 'achievements')->count());

        // Verify Booker Profile displays earned badge & title
        $this->actingAs($booker)->get(route('profile'))
            ->assertOk()
            ->assertSee('Silver Dialer')
            ->assertSee('Silver Prospector');

        // Admin edits Silver level title later -> Booker's historical earned snapshot remains preserved!
        $silverLevel = GamificationLevel::where('role_name', 'booker')->where('name', 'Silver')->firstOrFail();
        $this->actingAs($admin)->put(route('gamification.settings.levels.update', $silverLevel->id), [
            'name' => 'Renamed Tier',
            'display_order' => 1,
            'metric_key' => 'logged_calls',
            'threshold_value' => 2,
            'badge_name' => 'Renamed Badge',
            'profile_title' => 'Renamed Title',
            'bonus_points' => 50,
            'is_active' => 1,
        ])->assertRedirect();

        $this->assertDatabaseHas('user_level_unlocks', [
            'user_id' => $booker->id,
            'level_name_snapshot' => 'Silver',
            'badge_name_snapshot' => 'Silver Dialer',
            'profile_title_snapshot' => 'Silver Prospector',
        ]);

        // Celebration pops strictly ONCE across page loads
        $firstVisit = $this->actingAs($booker)->get(route('dashboard'));
        $firstVisit->assertOk()->assertSee('achievement-celebration-stack');
        $secondVisit = $this->actingAs($booker)->get(route('dashboard'));
        $secondVisit->assertOk()->assertDontSee('achievement-celebration-stack');

        // 3. Closer performs REAL CRM actions: Complete Follow-Up (+30) + Book Follow-Up Meeting (+50) -> Mission (+150) + Level (+120) = 350 pts!
        $followUp = FollowUp::create([
            'lead_id' => $lead->id,
            'assigned_to' => $closer->id,
            'created_by' => $closer->id,
            'task_type' => 'proposal',
            'title' => 'Send Enterprise Proposal',
            'due_date' => now()->addHour(),
            'status' => 'pending',
        ]);

        $this->actingAs($closer)->post(route('followups.complete', $followUp->id))->assertRedirect();
        $this->actingAs($closer)->post(route('meetings.followup.store', $lead->id), [
            'meeting_date' => Carbon::now('America/New_York')->addDays(2)->format('Y-m-d'),
            'meeting_time' => '11:00',
            'client_timezone' => 'America/New_York',
            'meeting_type' => 'proposal',
            'agenda' => 'Review enterprise proposal & pricing',
        ])->assertRedirect();

        $gamService->evaluateUserProgress($closer);
        $this->assertEquals(350, $gamService->computeTotalScore($closer));
        $this->assertEquals(1, UserMissionCompletion::where('user_id', $closer->id)->where('mission_id', $closerMission->id)->count());
        $this->assertEquals(1, UserLevelUnlock::where('user_id', $closer->id)->count());

        $this->actingAs($closer)->get(route('profile'))
            ->assertOk()
            ->assertSee('Closer Accelerator')
            ->assertSee('Pro Closer');

        // 4. Generate Daily, Weekly & Monthly Reports and confirm reconciliation + idempotency + RBAC
        /** @var PerformanceReportService $reportService */
        $reportService = app(PerformanceReportService::class);
        $todayRef = now('UTC');

        foreach ([PerformanceReport::PERIOD_DAILY, PerformanceReport::PERIOD_WEEKLY, PerformanceReport::PERIOD_MONTHLY] as $period) {
            $res1 = $reportService->generateAllCompletedReports($todayRef, $period, true);
            $this->assertGreaterThanOrEqual(2, $res1['created']);
            // Re-running must be strictly idempotent (0 new reports, 0 duplicate notifications!)
            $res2 = $reportService->generateAllCompletedReports($todayRef, $period, true);
            $this->assertEquals(0, $res2['created']);
            $this->assertEquals(0, $res2['delivered']);
        }

        $bookerDailyReport = PerformanceReport::where('user_id', $booker->id)
            ->where('period_type', PerformanceReport::PERIOD_DAILY)
            ->firstOrFail();

        $this->assertEquals(2, $bookerDailyReport->metrics['logged_calls']);
        $this->assertEquals(1, $bookerDailyReport->metrics['phone_copies']);
        $this->assertEquals(200, $bookerDailyReport->metrics['gamification']['points_earned']);
        $this->assertEquals(1, $bookerDailyReport->metrics['gamification']['missions_completed']);

        $closerMonthlyReport = PerformanceReport::where('user_id', $closer->id)
            ->where('period_type', PerformanceReport::PERIOD_MONTHLY)
            ->firstOrFail();
        $this->assertEquals(1, $closerMonthlyReport->metrics['follow_ups_completed']);
        $this->assertEquals(1, $closerMonthlyReport->metrics['follow_up_meetings_booked']);
        $this->assertEquals(350, $closerMonthlyReport->metrics['gamification']['points_earned']);

        // RBAC on Periodic Reports & Gamification History
        $this->actingAs($booker)->get(route('reports.periodic.show', $closerMonthlyReport->id))->assertStatus(403);
        $this->actingAs($booker)->get(route('reports.periodic.show', $bookerDailyReport->id))
            ->assertOk()
            ->assertSee('Gamification Progress')
            ->assertSee('+200');

        // Admin Dashboard reconciles team performance by role & person cleanly
        $this->actingAs($admin)->get(route('dashboard', ['range' => 'today', 'role' => 'booker', 'user_id' => $booker->id]))
            ->assertOk()
            ->assertSee('Maya Booker')
            ->assertSee('Team Performance by Role');
    }

    public function test_level_retention_demotes_when_monthly_consistency_is_missed_and_restores_when_regained(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 10, 15, 14, 0, 0, 'America/New_York'));

        try {
            $admin = $this->createAdmin(['name' => 'Head Admin', 'timezone' => 'America/New_York']);
            $booker = $this->createBooker(['name' => 'Tariq Booker', 'timezone' => 'America/New_York']);
            $closer = $this->createCloser(['name' => 'Nadia Closer', 'timezone' => 'America/New_York']);

            // Admin configures Booker levels with monthly consistency rules
            $this->actingAs($admin)->post(route('gamification.settings.levels.store'), [
                'role_name' => 'booker',
                'name' => 'Silver',
                'display_order' => 1,
                'metric_key' => 'meetings_booked',
                'threshold_value' => 2,
                'retention_metric_key' => 'meetings_booked',
                'retention_threshold' => 1,
                'badge_name' => 'Silver Setter',
                'profile_title' => 'Silver Prospector',
                'bonus_points' => 50,
                'icon' => 'shield',
                'color' => 'slate',
            ])->assertRedirect();

            $this->actingAs($admin)->post(route('gamification.settings.levels.store'), [
                'role_name' => 'booker',
                'name' => 'Gold',
                'display_order' => 2,
                'metric_key' => 'meetings_booked',
                'threshold_value' => 5,
                'retention_metric_key' => 'meetings_booked',
                'retention_threshold' => 3,
                'badge_name' => 'Gold Setter',
                'profile_title' => 'Gold Pipeline Builder',
                'bonus_points' => 200,
                'icon' => 'medal',
                'color' => 'amber',
            ])->assertRedirect();

            $silverLvl = GamificationLevel::where('role_name', 'booker')->where('name', 'Silver')->firstOrFail();
            $goldLvl = GamificationLevel::where('role_name', 'booker')->where('name', 'Gold')->firstOrFail();

            $createQualifiedMeeting = function (Carbon $at, int $idx) use ($booker, $closer): void {
                $phone = '+1555400' . str_pad((string) $idx, 4, '0', STR_PAD_LEFT);
                $lead = Lead::create([
                    'business_name' => "Consistency Corp #{$idx}",
                    'phone' => $phone,
                    'phone_normalized' => NormalizationService::normalizePhone($phone),
                    'assigned_booker_id' => $booker->id,
                    'assigned_closer_id' => $closer->id,
                    'status' => 'meeting_scheduled',
                ]);
                Meeting::create([
                    'lead_id' => $lead->id,
                    'booked_by_id' => $booker->id,
                    'closer_id' => $closer->id,
                    'title' => "Discovery Call #{$idx}",
                    'is_first_meeting' => true,
                    'client_timezone' => 'America/New_York',
                    'scheduled_start_utc' => $at->copy()->addDay()->setTimezone('UTC'),
                    'scheduled_end_utc' => $at->copy()->addDay()->addHour()->setTimezone('UTC'),
                    'status' => 'confirmed',
                    'qualification_status' => Meeting::QUALIFICATION_QUALIFIED,
                    'created_at' => $at->copy()->setTimezone('UTC'),
                    'updated_at' => $at->copy()->setTimezone('UTC'),
                ]);
            };

            // Month 1 (October 2026): Book 5 qualifying meetings -> unlocks BOTH Silver & Gold
            for ($i = 1; $i <= 5; $i++) {
                $createQualifiedMeeting(Carbon::create(2026, 10, 10 + $i, 11, 0, 0, 'America/New_York'), $i);
            }

            /** @var GamificationService $gamService */
            $gamService = app(GamificationService::class);
            $gamService->evaluateUserProgress($booker);

            $scoreAfterOctUnlock = $gamService->computeTotalScore($booker);
            $this->assertGreaterThanOrEqual(250, $scoreAfterOctUnlock);
            $this->assertEquals('Gold Pipeline Builder', $booker->activeProfileTitle());

            // Month 2 (November 2026): Book only 1 qualifying meeting (meets Silver=1/mo, misses Gold=3/mo)
            Carbon::setTestNow(Carbon::create(2026, 11, 12, 11, 0, 0, 'America/New_York'));
            $createQualifiedMeeting(Carbon::create(2026, 11, 12, 11, 0, 0, 'America/New_York'), 6);
            $gamService->evaluateUserProgress($booker);
            // During November itself, Gold remains active until November closes
            $this->assertEquals('Gold Pipeline Builder', $booker->activeProfileTitle());

            // Month 3 begins (December 02, 2026): Run closed-month evaluation -> Gold steps down to Silver!
            Carbon::setTestNow(Carbon::create(2026, 12, 2, 9, 0, 0, 'America/New_York'));
            $gamService->evaluateUserProgress($booker);
            // Re-running must be strictly idempotent (zero duplicate logs or notifications)
            $gamService->evaluateUserProgress($booker);

            $this->assertDatabaseHas('user_level_unlocks', [
                'user_id' => $booker->id,
                'level_id' => $goldLvl->id,
                'is_currently_active' => false,
            ]);
            $this->assertDatabaseHas('user_level_unlocks', [
                'user_id' => $booker->id,
                'level_id' => $silverLvl->id,
                'is_currently_active' => true,
            ]);
            $this->assertDatabaseHas('user_level_retention_logs', [
                'user_id' => $booker->id,
                'period_key' => '2026-11',
                'previous_level_name' => 'Gold',
                'resulting_level_name' => 'Silver',
                'status' => UserLevelRetentionLog::STATUS_DEMOTED,
            ]);
            $this->assertDatabaseHas('gamification_events', [
                'user_id' => $booker->id,
                'event_key' => 'level_demoted',
                'points' => 0,
            ]);
            $this->assertEquals(1, CrmNotification::where('user_id', $booker->id)->where('type', 'gamification_retention')->count());
            $this->assertEquals(1, CrmNotification::where('user_id', $admin->id)->where('type', 'gamification_retention')->count());

            // Historical score preserved while current active level/title stepped down cleanly
            $scoreAtDemotion = $gamService->computeTotalScore($booker);
            $this->assertGreaterThanOrEqual($scoreAfterOctUnlock, $scoreAtDemotion);
            $this->assertEquals('Silver Prospector', $booker->activeProfileTitle());

            // Dashboard & History reflect Silver + Reclaim Gold status
            $this->actingAs($booker)->get(route('dashboard'))
                ->assertOk()
                ->assertSee('Stepped Down')
                ->assertSee('Silver Prospector');
            $this->actingAs($booker)->get(route('gamification.history'))
                ->assertOk()
                ->assertSee('Stepped Down from Gold')
                ->assertSee('Level Stepped Down (Retention Missed)');

            // Late December (Dec 27) before meeting Silver's Dec requirement -> proactive Consistency Reminder fires once
            Carbon::setTestNow(Carbon::create(2026, 12, 27, 10, 0, 0, 'America/New_York'));
            $gamService->evaluateUserProgress($booker);
            $gamService->evaluateUserProgress($booker);
            $this->assertEquals(
                1,
                CrmNotification::where('user_id', $booker->id)
                    ->where('dedupe_key', "retention_warning:{$booker->id}:2026-12:{$silverLvl->id}")
                    ->count()
            );

            // Book 3 qualifying meetings in December -> meets Gold's 3/mo requirement and restores Gold without duplicating level unlock bonus points!
            $scoreBeforeRegain = $gamService->computeTotalScore($booker);
            for ($j = 10; $j <= 12; $j++) {
                $createQualifiedMeeting(Carbon::create(2026, 12, 27, 12 + ($j - 10), 0, 0, 'America/New_York'), $j);
            }
            $gamService->evaluateUserProgress($booker);

            $this->assertDatabaseHas('user_level_unlocks', [
                'user_id' => $booker->id,
                'level_id' => $goldLvl->id,
                'is_currently_active' => true,
            ]);
            $this->assertDatabaseHas('user_level_retention_logs', [
                'user_id' => $booker->id,
                'period_key' => '2026-12',
                'resulting_level_name' => 'Gold',
                'status' => UserLevelRetentionLog::STATUS_REGAINED,
            ]);
            $this->assertEquals(1, GamificationEvent::where('user_id', $booker->id)->where('event_key', 'level_unlocked')->where('metadata->level_id', $goldLvl->id)->count());
            $this->assertEquals('Gold Pipeline Builder', $booker->activeProfileTitle());
        } finally {
            Carbon::setTestNow();
        }
    }
}
