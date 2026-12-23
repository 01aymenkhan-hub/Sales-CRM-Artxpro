<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Role;
use App\Models\User;
use App\Models\UserScheduleOverride;
use App\Models\UserWorkingSchedule;
use App\Services\AuditService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserManagementController extends ApiController
{
    public function __construct(
        protected NotificationService $notificationService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = User::with('role');

        if ($request->filled('role')) {
            $query->whereHas('role', fn($q) => $q->where('name', $request->input('role')));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('name', 'LIKE', "%{$search}%")
                    ->orWhere('email', 'LIKE', "%{$search}%")
                    ->orWhere('phone', 'LIKE', "%{$search}%");
            });
        }

        $perPage = min(100, max(5, (int) $request->integer('per_page', 15)));
        $users = $query->orderBy('name')->paginate($perPage);

        return $this->paginated(
            $users,
            fn(User $u) => $this->serializeUser($u),
            'Users retrieved.',
            ['roles' => Role::all(['id', 'name', 'display_name'])]
        );
    }

    public function store(Request $request): JsonResponse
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

        $actor = $this->currentUser();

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

            $user->load('role');

            if ($user->hasWorkingSchedule()) {
                UserWorkingSchedule::initializeDefaultsForUser($user);
            }

            AuditService::log('user_created', $user, null, [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role?->name,
            ], $actor);

            return $user;
        });

        $this->notificationService->notifyNewTeamMember($newUser, $actor);

        return $this->created($this->serializeUser($newUser->fresh('role')), 'User account created successfully.');
    }

    public function show(User $user): JsonResponse
    {
        $user->load('role');
        $schedules = $user->hasWorkingSchedule() ? UserWorkingSchedule::resolvedWeekForUser($user) : collect();
        $overrides = $user->hasWorkingSchedule() ? $user->scheduleOverrides()->orderByDesc('date')->get() : collect();

        return $this->ok([
            'user' => $this->serializeUser($user),
            'schedules' => $schedules,
            'overrides' => $overrides,
        ]);
    }

    public function update(Request $request, User $user): JsonResponse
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

        $actor = $this->currentUser();
        if ((int) $user->id === (int) $actor->id && $validated['status'] !== 'active') {
            return $this->fail('You cannot deactivate your own Admin account.', 422);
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

        if ($shouldRevokeSessions) {
            $user->apiTokens()->delete();
            $user->mobilePushTokens()->delete();
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $user->id)
                    ->delete();
            }
        }

        AuditService::log('user_updated', $user, $oldValues, $user->only(array_keys($oldValues)), $actor);

        return $this->ok($this->serializeUser($user->fresh('role')), 'User profile updated successfully.');
    }

    public function updateSchedules(Request $request, User $user): JsonResponse
    {
        if (!$user->hasWorkingSchedule()) {
            return $this->fail('Schedules can only be configured for Closers and Meeting Bookers.', 422);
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

        $actor = $this->currentUser();
        $updated = UserWorkingSchedule::syncWeekForUser($user, $validated['schedules']);

        AuditService::log(
            $user->isBooker() ? 'booker_schedule_updated' : 'closer_schedule_updated',
            $user,
            null,
            ['name' => $user->name, 'role' => $user->role?->name],
            $actor
        );

        $roleLabel = $user->isBooker() ? 'Meeting Booker' : 'Closer';
        return $this->ok([
            'schedules' => $updated,
        ], "{$roleLabel} working schedule updated successfully.");
    }

    public function storeOverride(Request $request, User $user): JsonResponse
    {
        if (!$user->hasWorkingSchedule()) {
            return $this->fail('Schedule overrides can only be configured for Closers and Meeting Bookers.', 422);
        }

        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'is_available' => ['required', 'boolean'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $override = UserScheduleOverride::updateOrCreate(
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
            $this->currentUser()
        );

        return $this->created($override, 'Schedule override/holiday recorded.');
    }

    public function deleteOverride(User $user, UserScheduleOverride $override): JsonResponse
    {
        if ((int) $override->user_id !== (int) $user->id) {
            return $this->fail('Override not found for this user.', 404);
        }

        AuditService::log(
            $user->isBooker() ? 'booker_override_deleted' : 'closer_override_deleted',
            $user,
            [
                'override_id' => $override->id,
                'date' => $override->date?->toDateString(),
            ],
            null,
            $this->currentUser()
        );

        $override->delete();

        return $this->ok(null, 'Override removed.');
    }
}
