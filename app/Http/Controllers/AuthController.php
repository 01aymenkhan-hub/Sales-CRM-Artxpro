<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserWorkingSchedule;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuthController extends Controller
{
    public function home(): RedirectResponse
    {
        return Auth::check()
            ? redirect()->route('dashboard')
            : redirect()->route('login');
    }

    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $normalizedEmail = Str::lower(trim($credentials['email']));
        $throttleKey = 'crm-login:' . hash('sha256', $normalizedEmail);

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return back()->withInput($request->only('email', 'remember'))->withErrors([
                'email' => "Too many login attempts for this account. Please try again in {$seconds} seconds.",
            ]);
        }

        $remember = $request->boolean('remember');

        if (Auth::attempt(['email' => $normalizedEmail, 'password' => $credentials['password']], $remember)) {
            $user = Auth::user();

            if ($user->status !== 'active') {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                AuditService::log('user_login_blocked_inactive', $user, null, ['email' => $user->email], $user);
                return back()->withErrors([
                    'email' => 'Your account is deactivated. Please contact your Sales Head.',
                ]);
            }

            RateLimiter::clear($throttleKey);
            $user->update(['last_login_at' => now()]);
            $safeTheme = in_array($user->theme_preference, ['light', 'dark'], true) ? $user->theme_preference : 'light';
            session([
                'theme' => $safeTheme,
                'color_palette' => $user->effectiveColorPalette(),
            ]);
            $request->session()->regenerate();

            AuditService::log('user_login', $user, null, ['email' => $user->email], $user);

            return redirect()->intended(route('dashboard'));
        }

        RateLimiter::hit($throttleKey, 60);
        AuditService::log('user_login_failed', null, null, ['email' => $normalizedEmail], null);

        return back()->withInput($request->only('email', 'remember'))->withErrors([
            'email' => 'The provided credentials do not match our records.',
        ]);
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if ($user) {
            AuditService::log('user_logout', $user, null, null, $user);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function toggleTheme(Request $request): JsonResponse
    {
        $user = Auth::user();
        $requested = $request->input('theme');
        $allowed = ['light', 'dark'];

        if (is_string($requested) && in_array($requested, $allowed, true)) {
            $newTheme = $requested;
        } else {
            $current = $user ? $user->theme_preference : session('theme', 'light');
            $newTheme = $current === 'dark' ? 'light' : 'dark';
        }

        if ($user) {
            $user->update(['theme_preference' => $newTheme]);
        }

        session(['theme' => $newTheme]);

        return response()->json([
            'success' => true,
            'theme' => $newTheme,
        ]);
    }

    public function updateColorPalette(Request $request): JsonResponse
    {
        $user = Auth::user();
        $allowed = array_keys(User::COLOR_PALETTES);
        $requested = (string) $request->input('color_palette', 'cobalt');

        if (!in_array($requested, $allowed, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid color palette selected.',
            ], 422);
        }

        if ($user) {
            $user->update(['color_palette' => $requested]);
        }

        session(['color_palette' => $requested]);

        return response()->json([
            'success' => true,
            'color_palette' => $requested,
        ]);
    }

    public function profile(): View
    {
        $user = Auth::user();
        $timezones = \DateTimeZone::listIdentifiers();
        $schedules = UserWorkingSchedule::resolvedWeekForUser($user);
        $overrides = $user->scheduleOverrides()->orderByDesc('date')->get();

        return view('profile.index', compact('user', 'timezones', 'schedules', 'overrides'));
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = Auth::user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'country' => ['required', 'string', 'max:100'],
            'timezone' => ['required', 'string', 'in:' . implode(',', \DateTimeZone::listIdentifiers())],
            'theme_preference' => ['required', 'in:light,dark'],
            'color_palette' => ['nullable', 'in:' . implode(',', array_keys(User::COLOR_PALETTES))],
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
        $user->phone = $validated['phone'];
        $user->country = $validated['country'];
        $user->timezone = $validated['timezone'];
        $user->theme_preference = $validated['theme_preference'];
        if (!empty($validated['color_palette'])) {
            $user->color_palette = $validated['color_palette'];
        }

        if ($request->hasFile('avatar')) {
            if ($user->avatar_path && Storage::exists($user->avatar_path)) {
                Storage::delete($user->avatar_path);
            }
            $user->avatar_path = $request->file('avatar')->store('avatars');
        }

        if (!empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }

        $user->save();
        session([
            'theme' => $user->theme_preference,
            'color_palette' => $user->effectiveColorPalette(),
        ]);

        AuditService::log('profile_updated', $user, $oldValues, [
            'name' => $user->name,
            'timezone' => $user->timezone,
        ], $user);

        return back()->with('success', 'Profile updated successfully.');
    }

    public function showAvatar(User $user): StreamedResponse
    {
        if (!$user->avatar_path || !Storage::exists($user->avatar_path)) {
            abort(404);
        }

        return Storage::response($user->avatar_path);
    }
}
