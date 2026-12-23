<?php

use App\Http\Controllers\Api\V1\AchievementController;
use App\Http\Controllers\Api\V1\AlreadyClientController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CalendarController;
use App\Http\Controllers\Api\V1\CallingBoardController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DealClosureController;
use App\Http\Controllers\Api\V1\DncController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\GamificationController;
use App\Http\Controllers\Api\V1\IntegrationController;
use App\Http\Controllers\Api\V1\LeaderboardController;
use App\Http\Controllers\Api\V1\LeadController;
use App\Http\Controllers\Api\V1\LeadImportController;
use App\Http\Controllers\Api\V1\MeetingController;
use App\Http\Controllers\Api\V1\MeetingQualificationController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PerformanceController;
use App\Http\Controllers\Api\V1\PipelineController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ReschedulingController;
use App\Http\Controllers\Api\V1\SettingsController;
use App\Http\Controllers\Api\V1\TargetController;
use App\Http\Controllers\Api\V1\TeamHubController;
use App\Http\Controllers\Api\V1\UserManagementController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Sales CRM REST API Routes (/api/v1/...)
|--------------------------------------------------------------------------
| Stateless Bearer token API for mobile/SPA/external clients (`Sales CRM App`).
| Leaves existing Blade web routes in routes/web.php completely untouched.
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    // Public Health & Auth Login
    Route::get('/health', function () {
        return response()->json([
            'success' => true,
            'message' => 'Sales CRM API v1 is operational.',
            'data' => [
                'service' => config('app.name', 'Sales CRM'),
                'version' => 'v1',
                'timestamp' => now()->toIso8601String(),
            ],
        ]);
    })->name('health');

    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:60,1,api_login')
        ->name('auth.login');

    // Protected API Endpoints (Requires valid Bearer token + active account)
    Route::middleware(['api.auth', 'throttle:300,1,api_protected'])->group(function () {

        // 1. Auth, Tokens, Profile, Theme & Reference Meta
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('/auth/logout-all', [AuthController::class, 'logoutAll'])->name('auth.logout_all');
        Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::get('/auth/tokens', [AuthController::class, 'tokens'])->name('auth.tokens.index');
        Route::delete('/auth/tokens/{token}', [AuthController::class, 'revokeToken'])->name('auth.tokens.revoke');

        Route::get('/profile', [AuthController::class, 'profile'])->name('profile.show');
        Route::match(['post', 'put'], '/profile', [AuthController::class, 'updateProfile'])->name('profile.update');
        Route::patch('/theme', [AuthController::class, 'toggleTheme'])->name('theme.toggle');
        Route::get('/users/{user}/avatar', [AuthController::class, 'showAvatar'])->name('users.avatar');
        Route::get('/meta', [AuthController::class, 'meta'])->name('meta');

        // 2. Dashboard & Performance Analytics
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/performance', [PerformanceController::class, 'index'])->name('performance');

        // 3. Leaderboard
        Route::get('/leaderboard', [LeaderboardController::class, 'index'])->name('leaderboard.index');
        Route::post('/leaderboard/snapshot', [LeaderboardController::class, 'captureSnapshot'])
            ->middleware('api.role:admin')
            ->name('leaderboard.snapshot');

        // 4. Sales Targets & Goals
        Route::get('/targets', [TargetController::class, 'index'])->name('targets.index');
        Route::middleware('api.role:admin')->group(function () {
            Route::post('/targets', [TargetController::class, 'store'])->name('targets.store');
            Route::put('/targets/{target}', [TargetController::class, 'update'])->name('targets.update');
            Route::post('/targets/{target}/archive', [TargetController::class, 'archive'])->name('targets.archive');
        });

        // 5. Achievements
        Route::get('/achievements', [AchievementController::class, 'index'])->name('achievements.index');
        Route::put('/achievements/rules/{achievement}', [AchievementController::class, 'updateRule'])
            ->middleware('api.role:admin')
            ->name('achievements.rules.update');

        // 6. Gamification Hub & Admin Configuration
        Route::prefix('gamification')->name('gamification.')->group(function () {
            Route::get('/history', [GamificationController::class, 'history'])->name('history');
            Route::get('/missions/{mission}', [GamificationController::class, 'missionDetail'])->name('missions.show');
            Route::get('/calendar', [GamificationController::class, 'calendarData'])->name('calendar');
            Route::get('/calendar-data', [GamificationController::class, 'calendarData'])->name('calendar_data');

            Route::middleware('api.role:admin')->group(function () {
                Route::get('/settings', [GamificationController::class, 'settings'])->name('settings');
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
        });

        // 7. Team Hub & Announcements
        Route::get('/team-hub', [TeamHubController::class, 'index'])->name('team_hub.index');
        Route::middleware('api.role:admin')->group(function () {
            Route::post('/team-hub/announcements', [TeamHubController::class, 'storeAnnouncement'])->name('team_hub.announcements.store');
            Route::delete('/team-hub/announcements/{announcement}', [TeamHubController::class, 'destroyAnnouncement'])->name('team_hub.announcements.destroy');
        });

        // 8. CRM Calendar
        Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar');

        // 9. Notifications & Web Push
        Route::prefix('notifications')->name('notifications.')->group(function () {
            Route::get('/', [NotificationController::class, 'index'])->name('index');
            Route::get('/feed', [NotificationController::class, 'feed'])->name('feed');
            Route::get('/unread-count', [NotificationController::class, 'unreadCount'])->name('unread_count');
            Route::post('/{notification}/read', [NotificationController::class, 'markAsRead'])->name('read');
            Route::post('/read-all', [NotificationController::class, 'markAllAsRead'])->name('read_all');
            Route::get('/settings', [NotificationController::class, 'settings'])->name('settings');
            Route::post('/preferences', [NotificationController::class, 'updatePreferences'])->name('preferences.update');
            Route::post('/push/subscribe', [NotificationController::class, 'subscribePush'])->name('push.subscribe');
            Route::post('/push/unsubscribe', [NotificationController::class, 'unsubscribePush'])->name('push.unsubscribe');
            Route::delete('/push/{subscription}', [NotificationController::class, 'destroyPushSubscription'])->name('push.destroy');
            Route::post('/mobile-push/register', [NotificationController::class, 'registerMobilePush'])->name('mobile_push.register');
            Route::post('/mobile-push/unregister', [NotificationController::class, 'unregisterMobilePush'])->name('mobile_push.unregister');
            Route::delete('/mobile-push/{tokenRecord}', [NotificationController::class, 'destroyMobilePushToken'])->name('mobile_push.destroy');
            Route::post('/test', [NotificationController::class, 'sendTest'])->name('test');
        });

        // 10. Calling Board (Admin & Booker)
        Route::prefix('calling-board')->name('calling_board.')->middleware('api.role:admin,booker')->group(function () {
            Route::get('/', [CallingBoardController::class, 'index'])->name('index');
            Route::get('/columns', [CallingBoardController::class, 'columns'])->name('columns.index');
            Route::get('/leads/{lead}', [CallingBoardController::class, 'showLead'])->name('leads.show');
            Route::post('/leads/{lead}/move', [CallingBoardController::class, 'moveLead'])->name('leads.move');
            Route::post('/leads/{lead}/interested', [CallingBoardController::class, 'saveInterested'])->name('leads.interested');
            Route::post('/leads/{lead}/call', [CallingBoardController::class, 'logCall'])->name('leads.call');
            Route::post('/leads/{lead}/copy-phone', [CallingBoardController::class, 'logPhoneCopy'])->name('leads.copy_phone');

            Route::middleware('api.role:admin')->group(function () {
                Route::post('/columns', [CallingBoardController::class, 'storeColumn'])->name('columns.store');
                Route::put('/columns/{column}', [CallingBoardController::class, 'updateColumn'])->name('columns.update');
                Route::post('/columns/reorder', [CallingBoardController::class, 'reorderColumns'])->name('columns.reorder');
            });
        });

        // 11. Leads & Follow-Ups
        Route::get('/leads', [LeadController::class, 'index'])->name('leads.index');
        Route::post('/leads', [LeadController::class, 'store'])->middleware('api.role:admin,booker')->name('leads.store');
        Route::get('/leads/{lead}', [LeadController::class, 'show'])->name('leads.show');
        Route::put('/leads/{lead}', [LeadController::class, 'update'])->name('leads.update');
        Route::post('/leads/{lead}/activity', [LeadController::class, 'logActivity'])->name('leads.activity');
        Route::post('/leads/{lead}/status', [LeadController::class, 'updateStatus'])->name('leads.status');
        Route::post('/follow-ups/{followUp}/complete', [LeadController::class, 'completeFollowUp'])->name('follow_ups.complete');

        // 12. Lead Spreadsheet Import (CSV/XLS/XLSX, Booker & Admin)
        Route::prefix('lead-import')->name('lead_import.')->middleware('api.role:admin,booker')->group(function () {
            Route::get('/batches', [LeadImportController::class, 'index'])->name('batches.index');
            Route::post('/direct', [LeadImportController::class, 'directImport'])->name('direct');
            Route::post('/preview', [LeadImportController::class, 'preview'])->name('preview');
            Route::post('/sheet', [LeadImportController::class, 'selectSheet'])->name('sheet');
            Route::post('/process', [LeadImportController::class, 'process'])->name('process');
            Route::get('/batches/{batch}', [LeadImportController::class, 'showBatch'])->name('batches.show');
            Route::get('/batches/{batch}/errors', [LeadImportController::class, 'downloadErrorReport'])->name('batches.errors');
            Route::get('/sample-excel', [LeadImportController::class, 'downloadSampleExcel'])->name('sample_excel');
        });

        // 13. Documents Vault
        Route::post('/leads/{lead}/documents', [DocumentController::class, 'store'])->name('documents.store');
        Route::get('/documents/{document}/download', [DocumentController::class, 'download'])->name('documents.download');
        Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');

        // 14. Global DNC Registry
        Route::get('/dnc', [DncController::class, 'index'])->name('dnc.index');
        Route::post('/dnc', [DncController::class, 'store'])->name('dnc.store');
        Route::post('/dnc/{record}/remove', [DncController::class, 'remove'])
            ->middleware('api.role:admin')
            ->name('dnc.remove');

        // 15. Already Clients Registry
        Route::get('/already-clients', [AlreadyClientController::class, 'index'])->name('already_clients.index');
        Route::get('/already-clients/{alreadyClient}', [AlreadyClientController::class, 'show'])
            ->middleware('api.role:admin,closer')
            ->name('already_clients.show');

        // 16. Meetings, Closer Availability, Join Guard, Outcomes & Follow-Up Meetings
        Route::prefix('meetings')->name('meetings.')->group(function () {
            Route::get('/', [MeetingController::class, 'index'])->name('index');
            Route::post('/check-availability', [MeetingController::class, 'checkAvailability'])
                ->middleware('api.role:admin,booker')
                ->name('check_availability');
            Route::post('/', [MeetingController::class, 'store'])
                ->middleware('api.role:admin,booker')
                ->name('store');
            Route::get('/{meeting}', [MeetingController::class, 'show'])->name('show');
            Route::get('/{meeting}/join', [MeetingController::class, 'joinInfo'])->name('join_info');
            Route::post('/{meeting}/cancel', [MeetingController::class, 'cancel'])->name('cancel');
            Route::post('/{meeting}/outcome', [MeetingController::class, 'recordOutcome'])
                ->middleware('api.role:admin,closer')
                ->name('outcome');
            Route::post('/{meeting}/reschedule', [ReschedulingController::class, 'store'])
                ->middleware('api.role:admin,booker')
                ->name('reschedule');
            Route::post('/{meeting}/qualify', [MeetingQualificationController::class, 'qualify'])
                ->middleware('api.role:admin,closer')
                ->name('qualify');
            Route::post('/{meeting}/disqualify-request', [MeetingQualificationController::class, 'requestDisqualification'])
                ->middleware('api.role:admin,closer')
                ->name('disqualify_request');
            Route::post('/{meeting}/disqualify-review', [MeetingQualificationController::class, 'reviewDisqualification'])
                ->middleware('api.role:admin')
                ->name('disqualify_review');
        });
        Route::post('/leads/{lead}/follow-up-meeting', [MeetingController::class, 'storeFollowUp'])
            ->middleware('api.role:admin,closer')
            ->name('leads.follow_up_meeting');

        // 17. Meeting Qualification & Disqualification Hub
        Route::get('/meeting-qualifications', [MeetingQualificationController::class, 'index'])->name('meeting_qualifications.index');

        // 18. Meeting Rescheduling Requests
        Route::prefix('rescheduling')->name('rescheduling.')->group(function () {
            Route::get('/', [ReschedulingController::class, 'index'])->name('index');
            Route::get('/{reschedulingRequest}', [ReschedulingController::class, 'show'])->name('show');
            Route::post('/{reschedulingRequest}/review', [ReschedulingController::class, 'review'])
                ->middleware('api.role:admin')
                ->name('review');
            Route::post('/{reschedulingRequest}/respond', [ReschedulingController::class, 'respondAlternative'])
                ->middleware('api.role:admin,booker')
                ->name('respond');
        });

        // 19. Sales Pipeline (Closer & Admin)
        Route::prefix('pipeline')->name('pipeline.')->middleware('api.role:admin,closer')->group(function () {
            Route::get('/', [PipelineController::class, 'index'])->name('index');
            Route::post('/{lead}/stage', [PipelineController::class, 'updateStage'])->name('stage');
        });

        // 20. Deal Closures (Closer & Admin)
        Route::prefix('deals')->name('deals.')->middleware('api.role:admin,closer')->group(function () {
            Route::get('/', [DealClosureController::class, 'index'])->name('index');
            Route::post('/', [DealClosureController::class, 'store'])->name('store');
            Route::get('/{deal}', [DealClosureController::class, 'show'])->name('show');
            Route::post('/{deal}/review', [DealClosureController::class, 'review'])
                ->middleware('api.role:admin')
                ->name('review');
            Route::post('/{deal}/resubmit', [DealClosureController::class, 'resubmit'])->name('resubmit');
        });

        // 21. Reports, CSV Exports & Individual Periodic Reports
        Route::prefix('reports')->name('reports.')->group(function () {
            Route::get('/', [ReportController::class, 'index'])->name('index');
            Route::get('/export', [ReportController::class, 'exportCsv'])->name('export');
            Route::get('/periodic', [ReportController::class, 'periodicIndex'])->name('periodic.index');
            Route::get('/periodic/{report}', [ReportController::class, 'periodicShow'])->name('periodic.show');
            Route::post('/periodic/generate', [ReportController::class, 'generatePeriodic'])
                ->middleware('api.role:admin')
                ->name('periodic.generate');
        });

        // 22. Integrations (Google Calendar, Zoom, ClickUp)
        Route::prefix('integrations')->name('integrations.')->group(function () {
            Route::get('/', [IntegrationController::class, 'index'])->name('index');

            Route::middleware('api.role:admin,closer')->group(function () {
                Route::post('/google/connect', [IntegrationController::class, 'connectGoogle'])->name('google.connect');
                Route::post('/google/callback', [IntegrationController::class, 'googleCallback'])->name('google.callback');
                Route::post('/google/disconnect', [IntegrationController::class, 'disconnectGoogle'])->name('google.disconnect');
            });

            Route::middleware('api.role:admin')->group(function () {
                Route::post('/zoom/connect', [IntegrationController::class, 'connectZoom'])->name('zoom.connect');
                Route::post('/zoom/test', [IntegrationController::class, 'testZoom'])->name('zoom.test');
                Route::post('/zoom/disconnect', [IntegrationController::class, 'disconnectZoom'])->name('zoom.disconnect');
                Route::post('/zoom/settings', [IntegrationController::class, 'updateZoomSettings'])->name('zoom.settings');

                Route::post('/clickup/connect', [IntegrationController::class, 'connectClickUp'])->name('clickup.connect');
                Route::post('/clickup/callback', [IntegrationController::class, 'clickUpCallback'])->name('clickup.callback');
                Route::post('/clickup/disconnect', [IntegrationController::class, 'disconnectClickUp'])->name('clickup.disconnect');
                Route::post('/clickup/test', [IntegrationController::class, 'testClickUp'])->name('clickup.test');
                Route::get('/clickup/hierarchy', [IntegrationController::class, 'fetchClickUpHierarchy'])->name('clickup.hierarchy');
                Route::post('/clickup/configuration', [IntegrationController::class, 'saveClickUpConfiguration'])->name('clickup.configuration');
                Route::post('/clickup/register-webhook', [IntegrationController::class, 'registerClickUpWebhook'])->name('clickup.register_webhook');
                Route::post('/clickup/user-mappings', [IntegrationController::class, 'saveClickUpUserMappings'])->name('clickup.user_mappings');
                Route::post('/clickup/sync/{sync}/retry', [IntegrationController::class, 'retryClickUpSync'])->name('clickup.retry');
            });
        });

        // 23. User Management & Closer Schedules / Overrides (Admin only)
        Route::prefix('users')->name('users.')->middleware('api.role:admin')->group(function () {
            Route::get('/', [UserManagementController::class, 'index'])->name('index');
            Route::post('/', [UserManagementController::class, 'store'])->name('store');
            Route::get('/{user}', [UserManagementController::class, 'show'])->name('show');
            Route::put('/{user}', [UserManagementController::class, 'update'])->name('update');
            Route::post('/{user}/schedules', [UserManagementController::class, 'updateSchedules'])->name('schedules');
            Route::post('/{user}/overrides', [UserManagementController::class, 'storeOverride'])->name('overrides.store');
            Route::delete('/{user}/overrides/{override}', [UserManagementController::class, 'deleteOverride'])->name('overrides.destroy');
        });

        // 24. System Settings (Admin only)
        Route::middleware('api.role:admin')->group(function () {
            Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
            Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
        });

        // 25. Audit Logs (Admin only)
        Route::prefix('audit-logs')->name('audit_logs.')->middleware('api.role:admin')->group(function () {
            Route::get('/', [AuditLogController::class, 'index'])->name('index');
            Route::get('/export', [AuditLogController::class, 'exportCsv'])->name('export');
        });
    });
});
