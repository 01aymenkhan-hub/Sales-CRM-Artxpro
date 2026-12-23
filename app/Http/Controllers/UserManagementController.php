<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Models\UserScheduleOverride;
use App\Models\UserWorkingSchedule;
use App\Services\AuditService;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class UserManagementController extends Controller
{
    public function __construct(
        protected NotificationService $notificationService
    ) {}
    public function index(Request $request): View
    {
        $query = User::with('role');

        if ($request->filled('role')) {
            $query->whereHas('role', fn($q) => $q->where('name', $request->input('role')));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('name', 'LIKE', "%{$search}%")
                  ->orWhere('email', 'LIKE', "%{$search}%")
                  ->orWhere('phone', 'LIKE', "%{$search}%");
            });
        }

        $users = $query->orderBy('name')->paginate(15)->withQueryString();
        $roles = Role::all();

        return view('users.index', compact('users', 'roles'));
    }

    public function create(): View
    {
        $roles = Role::whereIn('name', ['booker', 'closer'])->get();
        $timezones = \DateTimeZone::listIdentifiers();
        return view('users.create', compact('roles', 'timezones'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role_id' => ['required', 'exists:roles,id'],
            'phone' => ['nullable', 'string', 'max:50'],
            'country' => ['required', 'string', 'max:100'],
            'timezone' => ['required', 'string', 'in:' . implode(',', \DateTimeZone::listIdentifiers())],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $actor = Auth::user();

        $newUser = DB::transaction(function () use ($validated, $actor) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => strtolower(trim($validated['email'])),
                'role_id' => $validated['role_id'],
                'phone' => $validated['phone'] ?? null,
                'country' => $validated['country'],
                'timezone' => $validated['timezone'],
                'status' => 'active',
                'password' => Hash::make($validated['password']),
            ]);

            // Initialize default standard working schedule (Mon-Fri 09:00 - 17:00, lunch 13:00 - 14:00) for Closers & Meeting Bookers
            if ($user->hasWorkingSchedule()) {
                UserWorkingSchedule::initializeDefaultsForUser($user);
            }

            AuditService::log('user_created', $user, null, [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->name,
            ], $actor);

            return $user;
        });

        $this->notificationService->notifyNewTeamMember($newUser, $actor);

        return redirect()->route('users.index')->with('success', 'User account created successfully.');
    }

    public function edit(User $user): View
    {
        $roles = Role::whereIn('name', ['booker', 'closer'])->get();
        $timezones = \DateTimeZone::listIdentifiers();
        $schedules = $user->hasWorkingSchedule() ? UserWorkingSchedule::resolvedWeekForUser($user) : collect();
        $overrides = $user->hasWorkingSchedule() ? $user->scheduleOverrides()->orderBy('date', 'desc')->get() : collect();

        return view('users.edit', compact('user', 'roles', 'timezones', 'schedules', 'overrides'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,' . $user->id],
            'phone' => ['nullable', 'string', 'max:50'],
            'country' => ['required', 'string', 'max:100'],
            'timezone' => ['required', 'string', 'in:' . implode(',', \DateTimeZone::listIdentifiers())],
            'status' => ['required', 'in:active,inactive'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);

        if ($user->id === Auth::id() && $validated['status'] !== 'active') {
            return back()->withInput()->withErrors([
                'status' => 'You cannot deactivate your own Admin account.',
            ]);
        }

        $oldValues = $user->only(['name', 'email', 'phone', 'status', 'timezone']);
        $shouldRevokeSessions = $validated['status'] !== 'active' || !empty($validated['password']);

        $user->name = $validated['name'];
        $user->email = strtolower(trim($validated['email']));
        $user->phone = $validated['phone'] ?? null;
        $user->country = $validated['country'];
        $user->timezone = $validated['timezone'];
        $user->status = $validated['status'];

        if (!empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }

        if ($shouldRevokeSessions) {
            $user->setRememberToken(Str::random(60));
        }

        $user->save();

        // Immediately terminate active sessions and mobile push tokens when an account is deactivated or password is reset
        if ($shouldRevokeSessions) {
            $user->mobilePushTokens()->delete();

            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $user->id)
                    ->delete();
            }
        }

        AuditService::log('user_updated', $user, $oldValues, $user->only(array_keys($oldValues)), Auth::user());

        return redirect()->route('users.index')->with('success', 'User profile updated successfully.');
    }

    /**
     * Update Closer or Meeting Booker working days, hours, and break times
     */
    public function updateSchedules(Request $request, User $user): RedirectResponse
    {
        if (!$user->hasWorkingSchedule()) {
            abort(400, 'Schedules can only be configured for Closers and Meeting Bookers.');
        }

        $validated = $request->validate([
            'schedules' => ['required', 'array'],
            'schedules.*.day_of_week' => ['required', 'integer', 'between:0,6'],
            'schedules.*.is_working_day' => ['nullable', 'boolean'],
            'schedules.*.start_time' => ['nullable', 'date_format:H:i'],
            'schedules.*.end_time' => ['nullable', 'date_format:H:i'],
            'schedules.*.break_start_time' => ['nullable', 'date_format:H:i'],
            'schedules.*.break_end_time' => ['nullable', 'date_format:H:i'],
        ]);

        UserWorkingSchedule::syncWeekForUser($user, $validated['schedules']);

        AuditService::log(
            $user->isBooker() ? 'booker_schedule_updated' : 'closer_schedule_updated',
            $user,
            null,
            ['name' => $user->name, 'role' => $user->role?->name],
            Auth::user()
        );

        $roleLabel = $user->isBooker() ? 'Meeting Booker' : 'Closer';
        return back()->with('success', "{$roleLabel} working schedule updated successfully.");
    }

    /**
     * Add a schedule override or holiday for a Closer or Meeting Booker
     */
    public function storeOverride(Request $request, User $user): RedirectResponse
    {
        if (!$user->hasWorkingSchedule()) {
            abort(400, 'Schedule overrides can only be configured for Closers and Meeting Bookers.');
        }

        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'is_available' => ['required', 'boolean'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        UserScheduleOverride::updateOrCreate(
            ['user_id' => $user->id, 'date' => $validated['date']],
            [
                'is_available' => $validated['is_available'],
                'start_time' => !empty($validated['start_time']) ? $validated['start_time'] . ':00' : null,
                'end_time' => !empty($validated['end_time']) ? $validated['end_time'] . ':00' : null,
                'reason' => $validated['reason'] ?? null,
            ]
        );

        AuditService::log(
            $user->isBooker() ? 'booker_override_created' : 'closer_override_created',
            $user,
            null,
            [
                'name' => $user->name,
                'role' => $user->role?->name,
                'date' => $validated['date'],
                'available' => $validated['is_available'],
            ],
            Auth::user()
        );

        return back()->with('success', 'Schedule override/holiday recorded.');
    }

    public function deleteOverride(User $user, UserScheduleOverride $override): RedirectResponse
    {
        if ((int) $override->user_id !== (int) $user->id) {
            abort(404);
        }

        AuditService::log(
            $user->isBooker() ? 'booker_override_deleted' : 'closer_override_deleted',
            $user,
            [
                'override_id' => $override->id,
                'date' => $override->date?->toDateString(),
            ],
            null,
            Auth::user()
        );

        $override->delete();
        return back()->with('success', 'Override removed.');
    }
}
