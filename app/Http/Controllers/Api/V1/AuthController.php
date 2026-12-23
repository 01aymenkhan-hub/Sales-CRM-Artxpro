<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ApiToken;
use App\Models\User;
use App\Models\UserWorkingSchedule;
use App\Services\AuditService;
use App\Support\TimezoneHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends ApiController
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        $normalizedEmail = Str::lower(trim($credentials['email']));
        $throttleKey = 'crm-login:' . hash('sha256', $normalizedEmail);

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return $this->fail("Too many login attempts. Retry in {$seconds} seconds.", 429);
        }

        $user = User::with('role')->where('email', $normalizedEmail)->first();

        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            RateLimiter::hit($throttleKey, 60);
            AuditService::log('api_login_failed', null, null, ['email' => $normalizedEmail], null);
            return $this->fail('The provided credentials do not match our records.', 401);
        }

        if ($user->status !== 'active') {
            return $this->fail('Your account is deactivated. Please contact your Sales Head.', 403);
        }

        RateLimiter::clear($throttleKey);
        $user->update(['last_login_at' => now()]);

        $expiresAt = !empty($credentials['expires_in_days'])
            ? now()->addDays((int) $credentials['expires_in_days'])
            : null;

        $deviceName = $credentials['device_name'] ?? 'SalesCRM ArtxPro App';
        $issued = ApiToken::issueFor($user, $deviceName, $expiresAt);

        AuditService::log('api_login', $user, null, ['email' => $user->email], $user);

        return $this->ok([
            'token' => $issued['plain_text_token'],
            'token_type' => 'Bearer',
            'expires_at' => $issued['token_model']->expires_at?->toIso8601String(),
            'user' => $this->serializeUser($user),
            'permissions' => $this->buildPermissions($user),
        ], 'Authenticated successfully.');
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $token = $request->attributes->get('current_api_token');
        if ($token) {
            $token->delete();
        }
        AuditService::log('api_logout', $user, null, null, $user);

        return $this->ok(null, 'Logged out successfully.');
    }

    public function logoutAll(): JsonResponse
    {
        $user = $this->currentUser();
        $count = $user->apiTokens()->delete();
        return $this->ok(['revoked_count' => $count], 'All active API sessions revoked.');
    }

    public function me(): JsonResponse
    {
        $user = $this->currentUser();

        return $this->ok([
            'user' => $this->serializeUser($user),
            'permissions' => $this->buildPermissions($user),
            'unread_notifications_count' => $user->unreadNotificationsCount(),
        ]);
    }

    public function profile(): JsonResponse
    {
        $user = $this->currentUser();

        return $this->ok([
            'user' => $this->serializeUser($user),
            'schedules' => UserWorkingSchedule::resolvedWeekForUser($user),
            'overrides' => $user->scheduleOverrides()->orderByDesc('date')->get(),
            'featured_timezones' => TimezoneHelper::featured(),
            'timezones' => \DateTimeZone::listIdentifiers(),
        ]);
    }

    public function toggleTheme(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $requested = $request->input('theme');
        $newTheme = in_array($requested, ['light', 'dark'], true)
            ? $requested
            : ($user->effectiveTheme() === 'dark' ? 'light' : 'dark');

        $user->update(['theme_preference' => $newTheme]);

        return $this->ok(['theme' => $newTheme], 'Theme preference updated.');
    }

    protected function buildPermissions(User $user): array
    {
        return [
            'is_admin' => $user->isAdmin(),
            'is_sales_head' => $user->isAdmin(),
            'is_sales_person' => $user->isSalesPerson(),
            'can_manage_leads' => true,
            'can_manage_services' => true,
            'can_book_meetings' => true,
            'can_submit_deals' => true,
            'can_connect_google_calendar' => true,
            'can_distribute_leads' => $user->isAdmin(),
            'can_manage_users' => $user->isAdmin(),
            'can_manage_settings' => $user->isAdmin(),
            'can_view_audit_logs' => $user->isAdmin(),
        ];
    }
}
