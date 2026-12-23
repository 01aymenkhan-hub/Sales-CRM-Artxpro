<?php

use App\Http\Controllers\AchievementController;
use App\Http\Controllers\AlreadyClientController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CallingBoardController;
use App\Http\Controllers\ClickUpController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DealClosureController;
use App\Http\Controllers\DncController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\FollowUpMeetingController;
use App\Http\Controllers\GamificationController;
use App\Http\Controllers\IntegrationController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LeadImportController;
use App\Http\Controllers\LeaderboardController;
use App\Http\Controllers\MeetingController;
use App\Http\Controllers\MeetingQualificationController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PerformanceController;
use App\Http\Controllers\PipelineController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReschedulingController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TargetController;
use App\Http\Controllers\TeamHubController;
use App\Http\Controllers\UserManagementController;
use Illuminate\Support\Facades\Route;

// Guest Routes
Route::get('/', [AuthController::class, 'home'])->name('home');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post')->middleware('throttle:15,1');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Theme Switcher (Available to authenticated and guest users)
Route::post('/theme/toggle', [AuthController::class, 'toggleTheme'])->name('theme.toggle');

// Inbound ClickUp Webhook Endpoint (CSRF-exempt in bootstrap/app.php, verified via HMAC-SHA256 X-Signature)
Route::post('/webhooks/clickup', [ClickUpController::class, 'handleWebhook'])->name('webhooks.clickup')->middleware('throttle:120,1');

// Authenticated Routes (enforce active account status globally on every authenticated request)
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Profile & Avatars
    Route::get('/profile', [AuthController::class, 'profile'])->name('profile');
    Route::put('/profile', [AuthController::class, 'updateProfile'])->name('profile.update');
    Route::get('/users/{user}/avatar', [AuthController::class, 'showAvatar'])->name('users.avatar');

    // Performance, Targets, Achievements, Leaderboard & Team Hub
    Route::get('/my-performance', [PerformanceController::class, 'index'])->name('performance.index');
    Route::get('/leaderboard', [LeaderboardController::class, 'index'])->name('leaderboard.index');
    Route::post('/leaderboard/snapshot', [LeaderboardController::class, 'captureSnapshot'])->name('leaderboard.snapshot')->middleware('role:admin');

    Route::get('/targets', [TargetController::class, 'index'])->name('targets.index');
    Route::post('/targets', [TargetController::class, 'store'])->name('targets.store')->middleware('role:admin');
    Route::put('/targets/{target}', [TargetController::class, 'update'])->name('targets.update')->middleware('role:admin');
    Route::post('/targets/{target}/archive', [TargetController::class, 'archive'])->name('targets.archive')->middleware('role:admin');

    Route::get('/achievements', [AchievementController::class, 'index'])->name('achievements.index');
    Route::put('/achievements/{achievement}/rule', [AchievementController::class, 'updateRule'])->name('achievements.rule.update')->middleware('role:admin');

    // Gamification Hub, Missions, Activity Calendar, Points History & Admin Gamification Settings
    Route::get('/gamification/history', [GamificationController::class, 'history'])->name('gamification.history');
    Route::get('/gamification/missions/{mission}', [GamificationController::class, 'missionDetail'])->name('gamification.missions.show');
    Route::get('/gamification/calendar', [GamificationController::class, 'calendarData'])->name('gamification.calendar');
    Route::middleware(['role:admin'])->prefix('gamification/settings')->name('gamification.settings.')->group(function () {
        Route::get('/', [GamificationController::class, 'settings'])->name('index');
        Route::post('/seed-defaults', [GamificationController::class, 'seedDefaults'])->name('seed_defaults');
        Route::post('/levels', [GamificationController::class, 'storeLevel'])->name('levels.store');
        Route::put('/levels/{level}', [GamificationController::class, 'updateLevel'])->name('levels.update');
        Route::delete('/levels/{level}', [GamificationController::class, 'destroyLevel'])->name('levels.destroy');
        Route::post('/point-rules', [GamificationController::class, 'storePointRule'])->name('point_rules.store');
        Route::put('/point-rules/{rule}', [GamificationController::class, 'updatePointRule'])->name('point_rules.update');
        Route::post('/missions', [GamificationController::class, 'storeMission'])->name('missions.store');
        Route::put('/missions/{mission}', [GamificationController::class, 'updateMission'])->name('missions.update');
        Route::delete('/missions/{mission}', [GamificationController::class, 'destroyMission'])->name('missions.destroy');
        Route::post('/achievements', [GamificationController::class, 'storeAchievement'])->name('achievements.store');
    });
    Route::get('/gamification-settings', [GamificationController::class, 'settings'])->name('gamification.settings')->middleware('role:admin');

    Route::get('/team-hub', [TeamHubController::class, 'index'])->name('team_hub.index');
    Route::post('/team-hub/announcements', [TeamHubController::class, 'storeAnnouncement'])->name('team_hub.announcements.store')->middleware('role:admin');
    Route::delete('/team-hub/announcements/{announcement}', [TeamHubController::class, 'destroyAnnouncement'])->name('team_hub.announcements.destroy')->middleware('role:admin');

    // Interactive Calendar View
    Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar.index');

    // Notifications, Preferences & Browser Web Push Subscriptions
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/settings', [NotificationController::class, 'settings'])->name('notifications.settings');
    Route::get('/notifications/feed', [NotificationController::class, 'feed'])->name('notifications.feed');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read_all');
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread_count');
    Route::put('/notifications/preferences', [NotificationController::class, 'updatePreferences'])->name('notifications.preferences.update');
    Route::post('/notifications/push/subscribe', [NotificationController::class, 'subscribePush'])->name('notifications.push.subscribe');
    Route::post('/notifications/push/unsubscribe', [NotificationController::class, 'unsubscribePush'])->name('notifications.push.unsubscribe');
    Route::delete('/notifications/push/subscriptions/{subscription}', [NotificationController::class, 'destroyPushSubscription'])->name('notifications.push.destroy');
    Route::post('/notifications/test', [NotificationController::class, 'sendTest'])->name('notifications.test')->middleware('throttle:10,1');

    // Integrations & Google Calendar OAuth
    Route::get('/integrations', [IntegrationController::class, 'index'])->name('integrations.index');
    Route::get('/integrations/google/connect', [IntegrationController::class, 'connectGoogle'])->name('integrations.google.connect');
    Route::get('/integrations/google/callback', [IntegrationController::class, 'googleCallback'])->name('integrations.google.callback');
    Route::post('/integrations/google/disconnect', [IntegrationController::class, 'disconnectGoogle'])->name('integrations.google.disconnect');
    Route::post('/integrations/settings', [IntegrationController::class, 'updateSettings'])->name('integrations.settings.update')->middleware('role:admin');

    // Admin-Only Zoom Server-to-Server OAuth Controls
    Route::middleware(['role:admin'])->prefix('integrations/zoom')->name('integrations.zoom.')->group(function () {
        Route::post('/connect', [IntegrationController::class, 'connectZoom'])->name('connect');
        Route::post('/test', [IntegrationController::class, 'testZoom'])->name('test');
        Route::post('/disconnect', [IntegrationController::class, 'disconnectZoom'])->name('disconnect');
    });

    // Admin-Only ClickUp OAuth 2.0, Hierarchy, Task Automation & User Mapping Routes
    Route::middleware(['role:admin'])->prefix('integrations/clickup')->name('integrations.clickup.')->group(function () {
        Route::get('/connect', [ClickUpController::class, 'connect'])->name('connect');
        Route::get('/callback', [ClickUpController::class, 'callback'])->name('callback');
        Route::post('/disconnect', [ClickUpController::class, 'disconnect'])->name('disconnect');
        Route::post('/test', [ClickUpController::class, 'testConnection'])->name('test');
        Route::get('/hierarchy', [ClickUpController::class, 'fetchHierarchy'])->name('hierarchy');
        Route::post('/config', [ClickUpController::class, 'saveConfiguration'])->name('config');
        Route::post('/webhook/register', [ClickUpController::class, 'registerWebhook'])->name('webhook.register');
        Route::post('/user-mappings', [ClickUpController::class, 'saveUserMappings'])->name('user_mappings');
        Route::post('/syncs/{sync}/retry', [ClickUpController::class, 'retrySync'])->name('retry');
    });

    // Booker Kanban Calling Board (Asana-inspired drag-and-drop & right-side details panel)
    Route::middleware(['role:admin,booker'])->prefix('calling-board')->name('calling_board.')->group(function () {
        Route::get('/', [CallingBoardController::class, 'index'])->name('index');
        Route::get('/leads/{lead}', [CallingBoardController::class, 'showLead'])->name('lead.show');
        Route::post('/leads/{lead}/move', [CallingBoardController::class, 'moveLead'])->name('lead.move');
        Route::post('/leads/{lead}/interested', [CallingBoardController::class, 'saveInterested'])->name('lead.interested');
        Route::post('/leads/{lead}/log-call', [CallingBoardController::class, 'logCall'])->name('lead.log_call');
        Route::post('/leads/{lead}/phone-copy', [CallingBoardController::class, 'logPhoneCopy'])->name('lead.phone_copy');

        // Admin / Sales Head Column Management (Add, Rename, Reorder)
        Route::middleware(['role:admin'])->group(function () {
            Route::post('/columns', [CallingBoardController::class, 'storeColumn'])->name('columns.store');
            Route::put('/columns/{column}', [CallingBoardController::class, 'updateColumn'])->name('columns.update');
            Route::post('/columns/reorder', [CallingBoardController::class, 'reorderColumns'])->name('columns.reorder');
        });
    });

    // Leads Management
    Route::get('/leads', [LeadController::class, 'index'])->name('leads.index');
    Route::get('/leads/create', [LeadController::class, 'create'])->name('leads.create')->middleware('role:admin,booker');
    Route::post('/leads', [LeadController::class, 'store'])->name('leads.store')->middleware('role:admin,booker');
    Route::get('/leads/{lead}', [LeadController::class, 'show'])->name('leads.show');
    Route::get('/leads/{lead}/edit', [LeadController::class, 'edit'])->name('leads.edit');
    Route::put('/leads/{lead}', [LeadController::class, 'update'])->name('leads.update');
    Route::post('/leads/{lead}/activity', [LeadController::class, 'logActivity'])->name('leads.activity');
    Route::post('/leads/{lead}/status', [LeadController::class, 'updateStatus'])->name('leads.status');
    Route::post('/leads/{lead}/documents', [DocumentController::class, 'store'])->name('leads.documents.store');
    Route::post('/follow-ups/{followUp}/complete', [LeadController::class, 'completeFollowUp'])->name('followups.complete');

    // Spreadsheet Lead Import (CSV, XLS, XLSX)
    Route::get('/lead-import', [LeadImportController::class, 'index'])->name('leads.import')->middleware('role:admin,booker');
    Route::post('/lead-import/direct', [LeadImportController::class, 'directImport'])->name('leads.import.direct')->middleware('role:admin,booker');
    Route::get('/lead-import/sample-excel', [LeadImportController::class, 'downloadSampleExcel'])->name('leads.import.sample')->middleware('role:admin,booker');
    Route::post('/lead-import/preview', [LeadImportController::class, 'preview'])->name('leads.import.preview')->middleware('role:admin,booker');
    Route::post('/lead-import/sheet', [LeadImportController::class, 'selectSheet'])->name('leads.import.sheet')->middleware('role:admin,booker');
    Route::post('/lead-import/process', [LeadImportController::class, 'process'])->name('leads.import.process')->middleware('role:admin,booker');
    Route::get('/lead-import/batch/{batch}', [LeadImportController::class, 'showBatch'])->name('leads.import.batch')->middleware('role:admin,booker');
    Route::get('/lead-import/batch/{batch}/errors', [LeadImportController::class, 'downloadErrorReport'])->name('leads.import.errors')->middleware('role:admin,booker');

    // Global DNC Registry
    Route::get('/dnc', [DncController::class, 'index'])->name('dnc.index');
    Route::post('/dnc', [DncController::class, 'store'])->name('dnc.store');
    Route::post('/dnc/{record}/remove', [DncController::class, 'remove'])->name('dnc.remove')->middleware('role:admin');

    // Global Already Clients Registry
    Route::get('/already-clients', [AlreadyClientController::class, 'index'])->name('already_clients.index');
    Route::get('/already-clients/{alreadyClient}', [AlreadyClientController::class, 'show'])->name('already_clients.show');

    // Meetings Management
    Route::get('/meetings', [MeetingController::class, 'index'])->name('meetings.index');
    Route::get('/meetings/create', [MeetingController::class, 'create'])->name('meetings.create')->middleware('role:admin,booker');
    Route::post('/meetings', [MeetingController::class, 'store'])->name('meetings.store')->middleware('role:admin,booker');
    Route::post('/meetings/check-availability', [MeetingController::class, 'checkAvailability'])->name('meetings.check_availability');
    Route::get('/meetings/{meeting}', [MeetingController::class, 'show'])->name('meetings.show');
    Route::get('/meetings/{meeting}/join', [MeetingController::class, 'join'])->name('meetings.join');
    Route::post('/meetings/{meeting}/cancel', [MeetingController::class, 'cancel'])->name('meetings.cancel');
    Route::post('/meetings/{meeting}/outcome', [MeetingController::class, 'recordOutcome'])->name('meetings.outcome')->middleware('role:admin,closer');

    // Meeting Qualification Review & Urgent Disqualification Approval Workflow
    Route::get('/meeting-qualifications', [MeetingQualificationController::class, 'index'])->name('meetings.qualifications.index');
    Route::post('/meetings/{meeting}/qualify', [MeetingQualificationController::class, 'qualify'])->name('meetings.qualify')->middleware('role:admin,closer');
    Route::post('/meetings/{meeting}/disqualify-request', [MeetingQualificationController::class, 'requestDisqualification'])->name('meetings.disqualify_request')->middleware('role:admin,closer');
    Route::post('/meetings/{meeting}/disqualification-review', [MeetingQualificationController::class, 'reviewDisqualification'])->name('meetings.disqualification_review')->middleware('role:admin');

    // Follow-up Meetings (Closer direct booking)
    Route::get('/leads/{lead}/followup-meeting', [FollowUpMeetingController::class, 'create'])->name('meetings.followup.create')->middleware('role:admin,closer');
    Route::post('/leads/{lead}/followup-meeting', [FollowUpMeetingController::class, 'store'])->name('meetings.followup.store')->middleware('role:admin,closer');

    // Rescheduling Workflow
    Route::get('/rescheduling', [ReschedulingController::class, 'index'])->name('rescheduling.index');
    Route::get('/meetings/{meeting}/reschedule', [ReschedulingController::class, 'create'])->name('rescheduling.create')->middleware('role:admin,booker');
    Route::post('/meetings/{meeting}/reschedule', [ReschedulingController::class, 'store'])->name('rescheduling.store')->middleware('role:admin,booker');
    Route::get('/rescheduling/{reschedulingRequest}', [ReschedulingController::class, 'show'])->name('rescheduling.show');
    Route::post('/rescheduling/{reschedulingRequest}/review', [ReschedulingController::class, 'review'])->name('rescheduling.review')->middleware('role:admin');
    Route::post('/rescheduling/{reschedulingRequest}/respond', [ReschedulingController::class, 'respondAlternative'])->name('rescheduling.respond')->middleware('role:admin,booker');

    // Sales Pipeline (Kanban & Table)
    Route::get('/pipeline', [PipelineController::class, 'index'])->name('pipeline.index')->middleware('role:admin,closer');
    Route::post('/leads/{lead}/stage', [PipelineController::class, 'updateStage'])->name('pipeline.update_stage')->middleware('role:admin,closer');

    // Deal Closure Requests
    Route::get('/deals', [DealClosureController::class, 'index'])->name('deals.index')->middleware('role:admin,closer');
    Route::get('/deals/create', [DealClosureController::class, 'create'])->name('deals.create')->middleware('role:admin,closer');
    Route::post('/deals', [DealClosureController::class, 'store'])->name('deals.store')->middleware('role:admin,closer');
    Route::get('/deals/{deal}', [DealClosureController::class, 'show'])->name('deals.show')->middleware('role:admin,closer');
    Route::post('/deals/{deal}/review', [DealClosureController::class, 'review'])->name('deals.review')->middleware('role:admin');
    Route::post('/deals/{deal}/resubmit', [DealClosureController::class, 'resubmit'])->name('deals.resubmit')->middleware('role:admin,closer');

    // Document Downloads
    Route::get('/documents/{document}/download', [DocumentController::class, 'download'])->name('documents.download');
    Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');

    // Reports and Performance Analytics
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/periodic', [ReportController::class, 'periodicIndex'])->name('reports.periodic');
    Route::get('/reports/periodic/{report}', [ReportController::class, 'periodicShow'])->name('reports.periodic.show');
    Route::post('/reports/periodic/generate', [ReportController::class, 'generatePeriodic'])->name('reports.periodic.generate')->middleware('role:admin');
    Route::get('/reports/export', [ReportController::class, 'exportCsv'])->name('reports.export');
    Route::get('/reports/print', [ReportController::class, 'printReport'])->name('reports.print');

    // Admin Only Management & Settings
    Route::middleware(['role:admin'])->group(function () {
        Route::get('/users', [UserManagementController::class, 'index'])->name('users.index');
        Route::get('/users/create', [UserManagementController::class, 'create'])->name('users.create');
        Route::post('/users', [UserManagementController::class, 'store'])->name('users.store');
        Route::get('/users/{user}/edit', [UserManagementController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserManagementController::class, 'update'])->name('users.update');
        Route::post('/users/{user}/schedules', [UserManagementController::class, 'updateSchedules'])->name('users.schedules');
        Route::post('/users/{user}/overrides', [UserManagementController::class, 'storeOverride'])->name('users.overrides.store');
        Route::delete('/users/{user}/overrides/{override}', [UserManagementController::class, 'deleteOverride'])->name('users.overrides.destroy');

        Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
        Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');

        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit_logs.index');
        Route::get('/audit-logs/export', [AuditLogController::class, 'exportCsv'])->name('audit_logs.export');
    });
});
