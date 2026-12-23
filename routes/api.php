<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\NotificationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| SalesCRM ArtxPro REST API Routes (/api/v1/...)
|--------------------------------------------------------------------------
| Clean foundation ready for the future SalesCRM ArtxPro Mobile APK.
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('/health', function () {
        return response()->json([
            'success' => true,
            'message' => 'SalesCRM ArtxPro API v1 is operational.',
            'data' => [
                'service' => config('app.name', 'SalesCRM ArtxPro'),
                'version' => 'v1',
                'timezone' => 'Asia/Karachi',
                'timestamp' => now()->toIso8601String(),
            ],
        ]);
    })->name('health');

    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:60,1,api_login')
        ->name('auth.login');

    Route::middleware(['api.auth', 'throttle:300,1,api_protected'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('/auth/logout-all', [AuthController::class, 'logoutAll'])->name('auth.logout_all');
        Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::get('/profile', [AuthController::class, 'profile'])->name('profile.show');
        Route::patch('/theme', [AuthController::class, 'toggleTheme'])->name('theme.toggle');

        Route::prefix('notifications')->name('notifications.')->group(function () {
            Route::get('/', [NotificationController::class, 'index'])->name('index');
            Route::get('/unread-count', [NotificationController::class, 'unreadCount'])->name('unread_count');
            Route::post('/{notification}/read', [NotificationController::class, 'markAsRead'])->name('read');
            Route::post('/read-all', [NotificationController::class, 'markAllAsRead'])->name('read_all');
            Route::post('/mobile-push/register', [NotificationController::class, 'registerMobilePush'])->name('mobile_push.register');
            Route::post('/mobile-push/unregister', [NotificationController::class, 'unregisterMobilePush'])->name('mobile_push.unregister');
        });
    });
});
