<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ApiToken;
use App\Models\CallingBoardColumn;
use App\Models\CrmNotification;
use App\Models\GamificationLevel;
use App\Models\GamificationMission;
use App\Models\GamificationPointRule;
use App\Models\Lead;
use App\Models\Role;
use App\Models\Target;
use App\Models\User;
use App\Models\UserWorkingSchedule;
use App\Services\AuditService;
use App\Services\GamificationService;
use App\Support\TimezoneHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuthController extends ApiController
{
    /**
     * Authenticate a CRM user via email/password and issue a stateless Bearer API token.
     */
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
            return $this->fail(
                "Too many login attempts for this account. Please try again in {$seconds} seconds.",
                429,
                ['email' => ["Too many login attempts. Retry in {$seconds} seconds."]]
            );
        }

        $user = User::with('role')->where('email', $normalizedEmail)->first();

        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            RateLimiter::hit($throttleKey, 60);
            AuditService::log('api_login_failed', null, null, ['email' => $normalizedEmail], null);

            return $this->fail(
                'The provided credentials do not match our records.',
                401,
                ['email' => ['The provided credentials do not match our records.']]
            );
        }

        if ($user->status !== 'active') {
            AuditService::log('api_login_blocked_inactive', $user, null, ['email' => $user->email], $user);
            return $this->fail(
                'Your account is deactivated. Please contact your administrator.',
                403,
                ['email' => ['Your account is deactivated. Please contact your administrator.']]
            );
        }

        RateLimiter::clear($throttleKey);
        $user->update(['last_login_at' => now()]);

        $expiresAt = !empty($credentials['expires_in_days'])
            ? now()->addDays((int) $credentials['expires_in_days'])
            : null;

        $deviceName = $credentials['device_name'] ?? ($request->userAgent() ? Str::limit($request->userAgent(), 120, '') : 'Sales CRM App');
        $issued = ApiToken::issueFor($user, $deviceName, $expiresAt);

        AuditService::log('api_login', $user, null, [
            'email' => $user->email,
            'device_name' => $issued['token_model']->name,
        ], $user);

        return $this->ok([
            'token' => $issued['plain_text_token'],
            'token_type' => 'Bearer',
            'expires_at' => $issued['token_model']->expires_at?->toIso8601String(),
            'user' => $this->serializeUser($user),
            'permissions' => $this->buildPermissions($user),
        ], 'Authenticated successfully.');
    }

    /**
     * Revoke the current Bearer token.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        /** @var ApiToken|null $token */
        $token = $request->attributes->get('current_api_token');

        if ($token) {
            $token->delete();
        }

        AuditService::log('api_logout', $user, null, ['device_name' => $token?->name], $user);

        return $this->ok(null, 'Logged out successfully.');
    }

    /**
     * Revoke all Bearer tokens belonging to the authenticated user.
     */
    public function logoutAll(): JsonResponse
    {
        $user = $this->currentUser();
        $count = $user->apiTokens()->delete();

        AuditService::log('api_logout_all', $user, null, ['revoked_count' => $count], $user);

        return $this->ok(['revoked_count' => $count], 'All active API sessions have been revoked.');
    }

    /**
     * Return authenticated user summary, role permissions, unread notification count, and live score.
     */
    public function me(GamificationService $gamificationService): JsonResponse
    {
        $user = $this->currentUser();
        $score = ($user->isBooker() || $user->isCloser())
            ? $gamificationService->computeTotalScore($user)
            : (int) \App\Models\GamificationEvent::sum('points');

        return $this->ok([
            'user' => $this->serializeUser($user),
            'permissions' => $this->buildPermissions($user),
            'unread_notifications_count' => $user->unreadNotificationsCount(),
            'gamification_score' => $score,
        ]);
    }

    /**
     * List active API tokens/sessions for the authenticated user.
     */
    public function tokens(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        /** @var ApiToken|null $current */
        $current = $request->attributes->get('current_api_token');

        $tokens = $user->apiTokens()->get()->map(fn(ApiToken $t) => [
            'id' => $t->id,
            'name' => $t->name,
            'is_current' => $current && (int) $current->id === (int) $t->id,
            'last_used_at' => $t->last_used_at?->toIso8601String(),
            'expires_at' => $t->expires_at?->toIso8601String(),
            'created_at' => $t->created_at?->toIso8601String(),
        ])->values()->all();

        return $this->ok($tokens);
    }

    /**
     * Revoke a specific token belonging to the authenticated user.
     */
    public function revokeToken(ApiToken $token): JsonResponse
    {
        $user = $this->currentUser();
        if ((int) $token->user_id !== (int) $user->id) {
            return $this->fail('Unauthorized to revoke this API token.', 403);
        }

        $token->delete();
        return $this->ok(null, 'API token revoked successfully.');
    }

    /**
     * Fetch user profile & gamification summary.
     */
    public function profile(GamificationService $gamificationService): JsonResponse
    {
        $user = $this->currentUser();
        $schedules = $user->hasWorkingSchedule() ? UserWorkingSchedule::resolvedWeekForUser($user) : collect();
        $overrides = $user->hasWorkingSchedule() ? $user->scheduleOverrides()->orderByDesc('date')->get() : collect();

        return $this->ok([
            'user' => $this->serializeUser($user),
            'gamification_summary' => $gamificationService->getUserGamificationSummary($user),
            'schedules' => $schedules,
            'overrides' => $overrides,
            'featured_timezones' => TimezoneHelper::featured(),
            'timezones' => \DateTimeZone::listIdentifiers(),
        ]);
    }

    /**
     * Update authenticated user's profile, avatar, timezone, theme, or password.
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $user = $this->currentUser();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'country' => ['required', 'string', 'max:100'],
            'timezone' => ['required', 'string', 'in:' . implode(',', \DateTimeZone::listIdentifiers())],
            'theme_preference' => ['required', 'in:light,dark,gamification'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);

        $oldValues = [
            'name' => $user->name,
            'phone' => $user->phone,
            'timezone' => $user->timezone,
            'theme_preference' => $user->theme_preference,
        ];

        $user->name = $validated['name'];
        $user->phone = $validated['phone'] ?? null;
        $user->country = $validated['country'];
        $user->timezone = $validated['timezone'];
        $user->theme_preference = $validated['theme_preference'];

        if ($request->hasFile('avatar')) {
            if ($user->avatar_path && Storage::exists($user->avatar_path)) {
                Storage::delete($user->avatar_path);
            }
            $user->avatar_path = $request->file('avatar')->store('avatars');
        }

        if (!empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
            // Revoke other tokens when password changes, preserving the current active API token
            /** @var ApiToken|null $currentToken */
            $currentToken = $request->attributes->get('current_api_token');
            $user->apiTokens()
                ->when($currentToken, fn($q) => $q->where('id', '!=', $currentToken->id))
                ->delete();
        }

        $user->save();

        AuditService::log('profile_updated', $user, $oldValues, [
            'name' => $user->name,
            'timezone' => $user->timezone,
        ], $user);

        return $this->ok([
            'user' => $this->serializeUser($user->fresh()),
        ], 'Profile updated successfully.');
    }

    /**
     * Stream a user's avatar file securely.
     */
    public function showAvatar(User $user): StreamedResponse|JsonResponse
    {
        if (!$user->avatar_path || !Storage::exists($user->avatar_path)) {
            return $this->fail('User avatar not found.', 404);
        }

        return Storage::response($user->avatar_path);
    }

    /**
     * Persist theme preference (light, dark, gamification) for the authenticated user.
     */
    public function toggleTheme(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $requested = $request->input('theme');
        $allowed = ['light', 'dark', 'gamification'];

        if (is_string($requested) && in_array($requested, $allowed, true)) {
            $newTheme = $requested;
        } else {
            $current = $user->effectiveTheme();
            $newTheme = $current === 'dark' ? 'light' : 'dark';
        }

        $user->update(['theme_preference' => $newTheme]);

        return $this->ok([
            'theme' => $newTheme,
        ], 'Theme preference updated.');
    }

    /**
     * Return shared CRM reference enums, dropdown options, and timezones for mobile/frontend clients.
     */
    public function meta(): JsonResponse
    {
        return $this->ok([
            'roles' => Role::orderBy('id')->get(['id', 'name', 'display_name', 'description']),
            'source_of_lead_options' => Lead::SOURCE_OF_LEAD_OPTIONS,
            'source_of_person_options' => Lead::SOURCE_OF_PERSON_OPTIONS,
            'calling_board_colors' => CallingBoardColumn::COLOR_OPTIONS,
            'target_metrics' => Target::METRICS,
            'notification_categories' => CrmNotification::CATEGORIES,
            'notification_severities' => CrmNotification::SEVERITIES,
            'gamification_level_metrics' => GamificationLevel::METRICS,
            'gamification_point_events' => GamificationPointRule::EVENT_CATALOG,
            'gamification_mission_events' => GamificationMission::QUALIFYING_EVENTS,
            'featured_timezones' => TimezoneHelper::featured(),
            'timezones' => \DateTimeZone::listIdentifiers(),
        ]);
    }

    protected function buildPermissions(User $user): array
    {
        return [
            'is_admin' => $user->isAdmin(),
            'is_booker' => $user->isBooker(),
            'is_closer' => $user->isCloser(),
            'can_access_calling_board' => $user->isAdmin() || $user->isBooker(),
            'can_create_leads' => $user->isAdmin() || $user->isBooker(),
            'can_import_leads' => $user->isAdmin() || $user->isBooker(),
            'can_book_first_meeting' => $user->isAdmin() || $user->isBooker(),
            'can_request_reschedule' => $user->isAdmin() || $user->isBooker(),
            'can_access_pipeline' => $user->isAdmin() || $user->isCloser(),
            'can_book_followup_meeting' => $user->isAdmin() || $user->isCloser(),
            'can_record_meeting_outcome' => $user->isAdmin() || $user->isCloser(),
            'can_qualify_meetings' => $user->isAdmin() || $user->isCloser(),
            'can_review_disqualifications' => $user->isAdmin(),
            'can_submit_deals' => $user->isAdmin() || $user->isCloser(),
            'can_review_deals' => $user->isAdmin(),
            'can_remove_dnc' => $user->isAdmin(),
            'can_connect_google_calendar' => !$user->isBooker(),
            'can_manage_users' => $user->isAdmin(),
            'can_manage_settings' => $user->isAdmin(),
            'can_manage_gamification' => $user->isAdmin(),
            'can_manage_integrations' => $user->isAdmin(),
            'can_view_audit_logs' => $user->isAdmin(),
        ];
    }
}
