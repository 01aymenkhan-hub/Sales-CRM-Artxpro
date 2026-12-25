<?php

use App\Http\Controllers\AchievementController;
use App\Http\Controllers\AlreadyClientController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CallingBoardController;
use App\Http\Controllers\ClientProjectController;
use App\Http\Controllers\DailyReportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DealClosureController;
use App\Http\Controllers\DncController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\FollowUpMeetingController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\IntegrationController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LeadDistributionController;
use App\Http\Controllers\LeadImportController;
use App\Http\Controllers\LeaderboardController;
use App\Http\Controllers\MeetingController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PerformanceController;
use App\Http\Controllers\PipelineController;
use App\Http\Controllers\ProjectTemplateController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReschedulingController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TargetController;
use App\Http\Controllers\TeamHubController;
use App\Http\Controllers\UserManagementController;
use App\Http\Controllers\WhatsAppController;
use Illuminate\Support\Facades\Route;

// Guest Routes
Route::get('/', [AuthController::class, 'home'])->name('home');
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post')->middleware('throttle:15,1');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Theme & Appearance Switcher (Light / Dark + Per-User Color Palettes)
Route::post('/theme/toggle', [AuthController::class, 'toggleTheme'])->name('theme.toggle');
Route::post('/theme/palette', [AuthController::class, 'updateColorPalette'])->name('theme.palette')->middleware('auth');

// Public Webhooks (CSRF-exempt in bootstrap/app.php)
Route::get('/webhooks/whatsapp', [WhatsAppController::class, 'webhookVerify'])->name('webhooks.whatsapp.verify');
Route::post('/webhooks/whatsapp', [WhatsAppController::class, 'webhookReceive'])->name('webhooks.whatsapp.receive')->middleware('throttle:180,1');
Route::get('/webhooks/leads/meta', [LeadDistributionController::class, 'metaWebhookVerify'])->name('webhooks.leads.meta.verify');
Route::post('/webhooks/leads/meta', [LeadDistributionController::class, 'metaWebhookReceive'])->name('webhooks.leads.meta.receive')->middleware('throttle:120,1');
Route::post('/webhooks/leads/google', [LeadDistributionController::class, 'googleWebhookReceive'])->name('webhooks.leads.google.receive')->middleware('throttle:120,1');
Route::post('/webhooks/leads/generic', [LeadDistributionController::class, 'genericWebhookReceive'])->name('webhooks.leads.generic.receive')->middleware('throttle:120,1');

// Authenticated Routes (2 Roles: Sales Head [admin] & Sales Person [sales_person])
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/search/global', [GlobalSearchController::class, 'search'])->name('search.global');

    // Profile & Avatars
    Route::get('/profile', [AuthController::class, 'profile'])->name('profile');
    Route::put('/profile', [AuthController::class, 'updateProfile'])->name('profile.update');
    Route::get('/users/{user}/avatar', [AuthController::class, 'showAvatar'])->name('users.avatar');

    // Performance, Targets, Point-Free Achievements, Leaderboard & Team Hub
    Route::get('/my-performance', [PerformanceController::class, 'index'])->name('performance.index');
    Route::get('/leaderboard', [LeaderboardController::class, 'index'])->name('leaderboard.index');
    Route::post('/leaderboard/snapshot', [LeaderboardController::class, 'captureSnapshot'])->name('leaderboard.snapshot')->middleware('role:admin');

    Route::get('/targets', [TargetController::class, 'index'])->name('targets.index');
    Route::post('/targets', [TargetController::class, 'store'])->name('targets.store')->middleware('role:admin');
    Route::put('/targets/{target}', [TargetController::class, 'update'])->name('targets.update')->middleware('role:admin');
    Route::post('/targets/{target}/archive', [TargetController::class, 'archive'])->name('targets.archive')->middleware('role:admin');

    Route::get('/achievements', [AchievementController::class, 'index'])->name('achievements.index');
    Route::put('/achievements/{achievement}/rule', [AchievementController::class, 'updateRule'])->name('achievements.rule.update')->middleware('role:admin');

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

    // Integrations (Unified Google Calendar & Google Meet for BOTH roles; Slack, Google Maps & Paid Ads for Sales Head)
    Route::get('/integrations', [IntegrationController::class, 'index'])->name('integrations.index');
    Route::get('/integrations/google/connect', [IntegrationController::class, 'connectGoogle'])->name('integrations.google.connect');
    Route::get('/integrations/google/reconnect', [IntegrationController::class, 'reconnectGoogle'])->name('integrations.google.reconnect');
    Route::get('/integrations/google/callback', [IntegrationController::class, 'googleCallback'])->name('integrations.google.callback');
    Route::post('/integrations/google/test', [IntegrationController::class, 'testGoogle'])->name('integrations.google.test');
    Route::post('/integrations/google/disconnect', [IntegrationController::class, 'disconnectGoogle'])->name('integrations.google.disconnect');

    Route::middleware(['role:admin'])->group(function () {
        Route::post('/integrations/slack', [IntegrationController::class, 'updateSlack'])->name('integrations.slack.update');
        Route::post('/integrations/slack/test', [IntegrationController::class, 'testSlack'])->name('integrations.slack.test');
        Route::post('/integrations/google-maps', [IntegrationController::class, 'updateGoogleMaps'])->name('integrations.maps.update');
        Route::post('/integrations/ad-sources/{adLeadSource}', [IntegrationController::class, 'updateAdSource'])->name('integrations.ad_sources.update');
    });

    // Dynamic Services Catalog (Manageable by BOTH Sales Head & Sales Person)
    Route::get('/services', [ServiceController::class, 'index'])->name('services.index');
    Route::post('/services', [ServiceController::class, 'store'])->name('services.store');
    Route::put('/services/{service}', [ServiceController::class, 'update'])->name('services.update');

    // Calling Board (Sales Head & Sales Person)
    Route::prefix('calling-board')->name('calling_board.')->group(function () {
        Route::get('/', [CallingBoardController::class, 'index'])->name('index');
        Route::get('/leads/{lead}', [CallingBoardController::class, 'showLead'])->name('lead.show');
        Route::post('/leads/{lead}/move', [CallingBoardController::class, 'moveLead'])->name('lead.move');
        Route::post('/leads/{lead}/interested', [CallingBoardController::class, 'saveInterested'])->name('lead.interested');
        Route::post('/leads/{lead}/log-call', [CallingBoardController::class, 'logCall'])->name('lead.log_call');
        Route::post('/leads/{lead}/phone-copy', [CallingBoardController::class, 'logPhoneCopy'])->name('lead.phone_copy');

        Route::middleware(['role:admin'])->group(function () {
            Route::post('/columns', [CallingBoardController::class, 'storeColumn'])->name('columns.store');
            Route::put('/columns/{column}', [CallingBoardController::class, 'updateColumn'])->name('columns.update');
            Route::post('/columns/reorder', [CallingBoardController::class, 'reorderColumns'])->name('columns.reorder');
        });
    });

    // Leads Management
    Route::get('/leads', [LeadController::class, 'index'])->name('leads.index');
    Route::get('/leads/create', [LeadController::class, 'create'])->name('leads.create');
    Route::post('/leads', [LeadController::class, 'store'])->name('leads.store');
    Route::get('/leads/{lead}', [LeadController::class, 'show'])->name('leads.show');
    Route::get('/leads/{lead}/edit', [LeadController::class, 'edit'])->name('leads.edit');
    Route::put('/leads/{lead}', [LeadController::class, 'update'])->name('leads.update');
    Route::post('/leads/{lead}/activity', [LeadController::class, 'logActivity'])->name('leads.activity');
    Route::post('/leads/{lead}/status', [LeadController::class, 'updateStatus'])->name('leads.status');
    Route::post('/leads/{lead}/documents', [DocumentController::class, 'store'])->name('leads.documents.store');
    Route::post('/follow-ups/{followUp}/complete', [LeadController::class, 'completeFollowUp'])->name('followups.complete');

    // Paid Ads & Lead Distribution Pool (Sales Head Only)
    Route::middleware(['role:admin'])->prefix('lead-distribution')->name('leads.')->group(function () {
        Route::get('/', [LeadDistributionController::class, 'index'])->name('distribution');
        Route::post('/equal', [LeadDistributionController::class, 'distributeEqual'])->name('distribution.equal');
        Route::post('/specific', [LeadDistributionController::class, 'assignSpecific'])->name('distribution.specific');
        Route::post('/simulate', [LeadDistributionController::class, 'simulateAdLead'])->name('distribution.simulate');
    });

    // Spreadsheet Lead Import (Day-Shift CSV, XLS, XLSX)
    Route::get('/lead-import', [LeadImportController::class, 'index'])->name('leads.import');
    Route::post('/lead-import/direct', [LeadImportController::class, 'directImport'])->name('leads.import.direct');
    Route::get('/lead-import/sample-excel', [LeadImportController::class, 'downloadSampleExcel'])->name('leads.import.sample');
    Route::post('/lead-import/preview', [LeadImportController::class, 'preview'])->name('leads.import.preview');
    Route::post('/lead-import/sheet', [LeadImportController::class, 'selectSheet'])->name('leads.import.sheet');
    Route::post('/lead-import/process', [LeadImportController::class, 'process'])->name('leads.import.process');
    Route::get('/lead-import/batch/{batch}', [LeadImportController::class, 'showBatch'])->name('leads.import.batch');
    Route::get('/lead-import/batch/{batch}/errors', [LeadImportController::class, 'downloadErrorReport'])->name('leads.import.errors');

    // Global DNC Registry
    Route::get('/dnc', [DncController::class, 'index'])->name('dnc.index');
    Route::post('/dnc', [DncController::class, 'store'])->name('dnc.store');
    Route::post('/dnc/{record}/remove', [DncController::class, 'remove'])->name('dnc.remove')->middleware('role:admin');

    // Already Clients & Owner-Only Cross-Sell
    Route::get('/already-clients', [AlreadyClientController::class, 'index'])->name('already_clients.index');
    Route::get('/already-clients/{alreadyClient}', [AlreadyClientController::class, 'show'])->name('already_clients.show');
    Route::post('/already-clients/{alreadyClient}/approach-service', [AlreadyClientController::class, 'approachService'])->name('already_clients.approach');

    // Client Projects & Post-Close Delivery Workspace
    Route::prefix('projects')->name('projects.')->group(function () {
        Route::get('/', [ClientProjectController::class, 'index'])->name('index');
        Route::get('/create', [ClientProjectController::class, 'create'])->name('create');
        Route::post('/', [ClientProjectController::class, 'store'])->name('store');
        Route::get('/{project}', [ClientProjectController::class, 'show'])->name('show');
        Route::put('/{project}', [ClientProjectController::class, 'update'])->name('update');
        Route::post('/{project}/weighted-progress', [ClientProjectController::class, 'toggleWeightedProgress'])->name('weighted_progress');
        Route::post('/{project}/apply-template', [ClientProjectController::class, 'applyTemplate'])->name('apply_template');
        Route::post('/{project}/cycles/next', [ClientProjectController::class, 'startNextCycle'])->name('cycles.next');
        Route::post('/{project}/milestones', [ClientProjectController::class, 'storeMilestone'])->name('milestones.store');
        Route::post('/{project}/milestones/reorder', [ClientProjectController::class, 'reorderMilestones'])->name('milestones.reorder');
        Route::put('/{project}/milestones/{milestone}', [ClientProjectController::class, 'updateMilestone'])->name('milestones.update');
        Route::delete('/{project}/milestones/{milestone}', [ClientProjectController::class, 'destroyMilestone'])->name('milestones.destroy');
        Route::post('/{project}/updates', [ClientProjectController::class, 'storeUpdate'])->name('updates.store');
        Route::post('/{project}/files', [ClientProjectController::class, 'storeFile'])->name('files.store');
    });

    // Service-Based Project Templates (Manageable by BOTH Sales Head & Sales Person)
    Route::prefix('project-templates')->name('project_templates.')->group(function () {
        Route::get('/', [ProjectTemplateController::class, 'index'])->name('index');
        Route::post('/', [ProjectTemplateController::class, 'store'])->name('store');
        Route::put('/{template}', [ProjectTemplateController::class, 'update'])->name('update');
        Route::post('/{template}/duplicate', [ProjectTemplateController::class, 'duplicate'])->name('duplicate');
        Route::delete('/{template}', [ProjectTemplateController::class, 'destroy'])->name('destroy');
    });

    // Meetings Management (Online + Physical + Mandatory Sales Head + External Invitees)
    Route::get('/meetings', [MeetingController::class, 'index'])->name('meetings.index');
    Route::get('/meetings/create', [MeetingController::class, 'create'])->name('meetings.create');
    Route::post('/meetings', [MeetingController::class, 'store'])->name('meetings.store');
    Route::post('/meetings/check-availability', [MeetingController::class, 'checkAvailability'])->name('meetings.check_availability');
    Route::get('/meetings/{meeting}', [MeetingController::class, 'show'])->name('meetings.show');
    Route::get('/meetings/{meeting}/join', [MeetingController::class, 'join'])->name('meetings.join');
    Route::post('/meetings/{meeting}/sync-meet', [MeetingController::class, 'syncGoogleMeet'])->name('meetings.sync_meet');
    Route::post('/meetings/{meeting}/recording-consent', [MeetingController::class, 'updateRecordingConsent'])->name('meetings.recording_consent');
    Route::post('/meetings/{meeting}/invitees', [MeetingController::class, 'addInvitee'])->name('meetings.invitees.store');
    Route::delete('/meetings/{meeting}/invitees/{invitee}', [MeetingController::class, 'removeInvitee'])->name('meetings.invitees.destroy');
    Route::post('/meetings/{meeting}/cancel', [MeetingController::class, 'cancel'])->name('meetings.cancel');
    Route::post('/meetings/{meeting}/outcome', [MeetingController::class, 'recordOutcome'])->name('meetings.outcome');

    // Follow-up Meetings
    Route::get('/leads/{lead}/followup-meeting', [FollowUpMeetingController::class, 'create'])->name('meetings.followup.create');
    Route::post('/leads/{lead}/followup-meeting', [FollowUpMeetingController::class, 'store'])->name('meetings.followup.store');

    // Rescheduling Workflow
    Route::get('/rescheduling', [ReschedulingController::class, 'index'])->name('rescheduling.index');
    Route::get('/meetings/{meeting}/reschedule', [ReschedulingController::class, 'create'])->name('rescheduling.create');
    Route::post('/meetings/{meeting}/reschedule', [ReschedulingController::class, 'store'])->name('rescheduling.store');
    Route::get('/rescheduling/{reschedulingRequest}', [ReschedulingController::class, 'show'])->name('rescheduling.show');
    Route::post('/rescheduling/{reschedulingRequest}/review', [ReschedulingController::class, 'review'])->name('rescheduling.review')->middleware('role:admin');
    Route::post('/rescheduling/{reschedulingRequest}/respond', [ReschedulingController::class, 'respondAlternative'])->name('rescheduling.respond');

    // Sales Pipeline (Kanban & Table)
    Route::get('/pipeline', [PipelineController::class, 'index'])->name('pipeline.index');
    Route::post('/leads/{lead}/stage', [PipelineController::class, 'updateStage'])->name('pipeline.update_stage');

    // Deal Submissions & Payment-Receipt-Gated Closures
    Route::get('/deals', [DealClosureController::class, 'index'])->name('deals.index');
    Route::get('/deals/create', [DealClosureController::class, 'create'])->name('deals.create');
    Route::post('/deals', [DealClosureController::class, 'store'])->name('deals.store');
    Route::get('/deals/{deal}', [DealClosureController::class, 'show'])->name('deals.show');
    Route::post('/deals/{deal}/payment-receipt', [DealClosureController::class, 'attachPaymentReceipt'])->name('deals.payment_receipt');
    Route::post('/deals/{deal}/review', [DealClosureController::class, 'review'])->name('deals.review')->middleware('role:admin');
    Route::post('/deals/{deal}/resubmit', [DealClosureController::class, 'resubmit'])->name('deals.resubmit');

    // Automated Day-Shift 6:30 PM PKT Daily Sales Reports
    Route::prefix('daily-reports')->name('daily_reports.')->group(function () {
        Route::get('/', [DailyReportController::class, 'index'])->name('index');
        Route::post('/generate', [DailyReportController::class, 'generateNow'])->name('generate');
        Route::get('/{dailyReport}', [DailyReportController::class, 'show'])->name('show');
        Route::put('/{dailyReport}', [DailyReportController::class, 'update'])->name('update');
        Route::post('/{dailyReport}/shared', [DailyReportController::class, 'markShared'])->name('shared');
    });

    // Official WhatsApp Cloud API + Sandbox Control Center
    Route::prefix('whatsapp')->name('whatsapp.')->group(function () {
        Route::get('/', [WhatsAppController::class, 'index'])->name('index');
        Route::get('/lead/{lead}', [WhatsAppController::class, 'openLeadChat'])->name('open_lead');
        Route::post('/start', [WhatsAppController::class, 'startChat'])->name('start');
        Route::post('/conversations/{conversation}/send', [WhatsAppController::class, 'sendMessage'])->name('send');
        Route::post('/conversations/{conversation}/simulate', [WhatsAppController::class, 'simulateWebhookMessage'])->name('simulate');
        Route::post('/conversations/{conversation}/labels', [WhatsAppController::class, 'toggleLabel'])->name('toggle_label');
        Route::post('/conversations/{conversation}/pin', [WhatsAppController::class, 'togglePin'])->name('toggle_pin');
        Route::post('/labels', [WhatsAppController::class, 'storeLabel'])->name('labels.store');
        Route::post('/quick-replies', [WhatsAppController::class, 'storeQuickReply'])->name('quick_replies.store');
        Route::post('/settings', [WhatsAppController::class, 'updateAccountSettings'])->name('settings.update');
        Route::get('/media/{message}', [WhatsAppController::class, 'streamMedia'])->name('media');
    });

    // Document Downloads & Previews
    Route::get('/documents/{document}/download', [DocumentController::class, 'download'])->name('documents.download');
    Route::get('/documents/{document}/preview', [DocumentController::class, 'preview'])->name('documents.preview');
    Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');

    // Reports and Performance Analytics
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/periodic', [ReportController::class, 'periodicIndex'])->name('reports.periodic');
    Route::get('/reports/periodic/{report}', [ReportController::class, 'periodicShow'])->name('reports.periodic.show');
    Route::post('/reports/periodic/generate', [ReportController::class, 'generatePeriodic'])->name('reports.periodic.generate')->middleware('role:admin');
    Route::get('/reports/export', [ReportController::class, 'exportCsv'])->name('reports.export');
    Route::get('/reports/print', [ReportController::class, 'printReport'])->name('reports.print');

    // Sales Head Only Management & Settings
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
