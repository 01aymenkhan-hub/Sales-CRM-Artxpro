<?php

namespace App\Services;

use App\Models\Meeting;
use App\Models\User;
use App\Models\UserScheduleOverride;
use App\Models\UserWorkingSchedule;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Evaluates scheduling availability for Sales Persons and the mandatory Sales Head
 * across both Online and Physical meetings.
 */
class CloserAvailabilityService
{
    public function getActiveSalesHead(): ?User
    {
        return User::whereHas('role', fn($q) => $q->where('name', 'admin'))
            ->where('status', 'active')
            ->orderBy('id', 'asc')
            ->first();
    }

    public function getAllActiveSalesHeads(): Collection
    {
        return User::whereHas('role', fn($q) => $q->where('name', 'admin'))
            ->where('status', 'active')
            ->orderBy('name')
            ->get();
    }

    /**
     * Evaluate a meeting slot requiring BOTH the Sales Head (mandatory) and optional Sales Person.
     *
     * @return array{available: bool, sales_head: array, sales_person: array|null, blocking_reason: string|null}
     */
    public function evaluateMeetingSlot(
        ?User $salesPerson,
        User $salesHead,
        Carbon $startUtc,
        Carbon $endUtc,
        ?int $excludeMeetingId = null
    ): array {
        $headEval = $this->evaluateUser($salesHead, $startUtc, $endUtc, $excludeMeetingId, 'Sales Head');
        $spEval = null;

        if ($salesPerson && $salesPerson->id !== $salesHead->id) {
            $spEval = $this->evaluateUser($salesPerson, $startUtc, $endUtc, $excludeMeetingId, 'Sales Person');
        }

        $blockingReason = null;
        if (!$headEval['available']) {
            $blockingReason = "Sales Head ({$salesHead->name}): {$headEval['reason_label']}";
        } elseif ($spEval && !$spEval['available']) {
            $blockingReason = "Sales Person ({$salesPerson->name}): {$spEval['reason_label']}";
        }

        return [
            'available' => $blockingReason === null,
            'sales_head' => $headEval,
            'sales_person' => $spEval,
            'blocking_reason' => $blockingReason,
        ];
    }

    public function evaluateSalesHead(User $salesHead, Carbon $startUtc, Carbon $endUtc, ?int $excludeMeetingId = null): array
    {
        return $this->evaluateUser($salesHead, $startUtc, $endUtc, $excludeMeetingId, 'Sales Head');
    }

    /**
     * Unified availability check for any internal user (Sales Person or Sales Head).
     */
    public function evaluateUser(
        User $user,
        Carbon $startUtc,
        Carbon $endUtc,
        ?int $excludeMeetingId = null,
        ?string $roleLabel = null
    ): array {
        $roleLabel = $roleLabel ?: ($user->isAdmin() ? 'Sales Head' : 'Sales Person');

        if ($user->status !== 'active') {
            return [
                'available' => false,
                'reason_code' => 'inactive',
                'reason_label' => "{$roleLabel} account is inactive",
            ];
        }

        $tz = $user->timezone ?: 'Asia/Karachi';
        $localStart = $startUtc->copy()->setTimezone($tz);
        $localEnd = $endUtc->copy()->setTimezone($tz);

        // 1. Check Schedule Overrides / Holidays
        $override = UserScheduleOverride::where('user_id', $user->id)
            ->where('date', $localStart->toDateString())
            ->first();

        if ($override) {
            if (!$override->is_available) {
                return [
                    'available' => false,
                    'reason_code' => 'holiday_override',
                    'reason_label' => $override->reason ? 'Unavailable (' . $override->reason . ')' : 'Holiday / Time off',
                ];
            }

            if ($override->start_time && $override->end_time) {
                $overrideStart = Carbon::parse($localStart->toDateString() . ' ' . $override->start_time, $tz);
                $overrideEnd = Carbon::parse($localStart->toDateString() . ' ' . $override->end_time, $tz);

                if ($localStart->lt($overrideStart) || $localEnd->gt($overrideEnd)) {
                    return [
                        'available' => false,
                        'reason_code' => 'outside_override_hours',
                        'reason_label' => "Outside {$roleLabel} custom hours",
                    ];
                }
            }
        } elseif (UserWorkingSchedule::where('user_id', $user->id)->exists()) {
            // 2. Check Standard Weekly Working Schedule
            $schedule = UserWorkingSchedule::where('user_id', $user->id)
                ->where('day_of_week', $localStart->dayOfWeek)
                ->first();

            if (!$schedule || !$schedule->is_working_day) {
                return [
                    'available' => false,
                    'reason_code' => 'non_working_day',
                    'reason_label' => "{$roleLabel} day off (" . $localStart->format('l') . ')',
                ];
            }

            $isFullDay = $this->isFullDaySchedule($schedule);
            $workStart = Carbon::parse($localStart->toDateString() . ' ' . $schedule->start_time, $tz);
            $workEnd = $isFullDay
                ? Carbon::parse($localStart->toDateString() . ' 23:59:59', $tz)->addSecond()
                : Carbon::parse($localStart->toDateString() . ' ' . $schedule->end_time, $tz);

            if (!$isFullDay && ($localStart->lt($workStart) || $localEnd->gt($workEnd))) {
                return [
                    'available' => false,
                    'reason_code' => 'outside_working_hours',
                    'reason_label' => "Outside {$roleLabel} working hours (" . $workStart->format('g:i A') . '–' . $workEnd->format('g:i A') . ')',
                ];
            }

            if ($schedule->break_start_time && $schedule->break_end_time) {
                $breakStart = Carbon::parse($localStart->toDateString() . ' ' . $schedule->break_start_time, $tz);
                $breakEnd = Carbon::parse($localStart->toDateString() . ' ' . $schedule->break_end_time, $tz);
                if ($localStart->lt($breakEnd) && $localEnd->gt($breakStart)) {
                    return [
                        'available' => false,
                        'reason_code' => 'break_time',
                        'reason_label' => "{$roleLabel} on break (" . $breakStart->format('g:i A') . '–' . $breakEnd->format('g:i A') . ')',
                    ];
                }
            }
        }

        // 3. Check overlapping confirmed CRM meetings (as Sales Head, Sales Person, or legacy Closer)
        $conflictQuery = Meeting::where(function ($q) use ($user) {
                $q->where('sales_person_id', $user->id)
                  ->orWhere('closer_id', $user->id)
                  ->orWhere('sales_head_id', $user->id);
            })
            ->whereIn('status', ['confirmed'])
            ->where(function ($q) use ($startUtc, $endUtc) {
                $q->where('scheduled_start_utc', '<', $endUtc)
                  ->where('scheduled_end_utc', '>', $startUtc);
            });

        if ($excludeMeetingId !== null) {
            $conflictQuery->where('id', '!=', $excludeMeetingId);
        }

        $conflict = $conflictQuery->orderBy('scheduled_end_utc', 'desc')->first();
        if ($conflict) {
            return [
                'available' => false,
                'reason_code' => 'meeting_conflict',
                'reason_label' => "{$roleLabel} already has a confirmed meeting during this slot",
                'conflict_end_utc' => $conflict->scheduled_end_utc,
            ];
        }

        return [
            'available' => true,
            'reason_code' => 'available',
            'reason_label' => "{$roleLabel} available for this slot",
        ];
    }

    /**
     * Hard conflict check (overlapping confirmed meeting, holiday override, or inactive user).
     */
    public function hasHardSchedulingConflict(User $user, Carbon $startUtc, Carbon $endUtc, ?int $excludeMeetingId = null): ?string
    {
        $roleLabel = $user->isAdmin() ? 'Sales Head' : 'Sales Person';

        if ($user->status !== 'active') {
            return "{$roleLabel} ({$user->name}) account is inactive.";
        }

        $tz = $user->timezone ?: 'Asia/Karachi';
        $localStart = $startUtc->copy()->setTimezone($tz);

        $override = UserScheduleOverride::where('user_id', $user->id)
            ->where('date', $localStart->toDateString())
            ->where('is_available', false)
            ->first();
        if ($override) {
            return "{$roleLabel} ({$user->name}) is marked unavailable / on holiday on " . $localStart->toDateString() . '.';
        }

        $conflictQuery = Meeting::where(function ($q) use ($user) {
                $q->where('sales_person_id', $user->id)
                  ->orWhere('closer_id', $user->id)
                  ->orWhere('sales_head_id', $user->id);
            })
            ->whereIn('status', ['confirmed'])
            ->where(function ($q) use ($startUtc, $endUtc) {
                $q->where('scheduled_start_utc', '<', $endUtc)
                  ->where('scheduled_end_utc', '>', $startUtc);
            });

        if ($excludeMeetingId !== null) {
            $conflictQuery->where('id', '!=', $excludeMeetingId);
        }

        if ($conflictQuery->exists()) {
            return "{$roleLabel} ({$user->name}) already has another confirmed meeting during this time slot.";
        }

        return null;
    }

    public function isCloserAvailable(User $user, Carbon $startUtc, Carbon $endUtc, ?int $excludeMeetingId = null): bool
    {
        return $this->evaluateUser($user, $startUtc, $endUtc, $excludeMeetingId)['available'];
    }

    public function evaluateCloser(User $user, Carbon $startUtc, Carbon $endUtc, ?int $excludeMeetingId = null): array
    {
        return $this->evaluateUser($user, $startUtc, $endUtc, $excludeMeetingId);
    }

    /**
     * Find the next UTC start timestamp when a user is genuinely free for $durationMinutes.
     */
    public function findNextAvailableSlot(User $user, Carbon $fromUtc, int $durationMinutes = 60, int $searchDays = 14): ?Carbon
    {
        if ($user->status !== 'active') {
            return null;
        }

        $tz = $user->timezone ?: 'Asia/Karachi';
        $schedules = UserWorkingSchedule::where('user_id', $user->id)->get()->keyBy('day_of_week');

        $cursorUtc = $fromUtc->copy();
        if ($cursorUtc->isPast()) {
            $cursorUtc = now('UTC')->addMinutes(15);
            $rem = $cursorUtc->minute % 15;
            if ($rem > 0) {
                $cursorUtc->addMinutes(15 - $rem);
            }
            $cursorUtc->second(0);
        }

        $limitUtc = $cursorUtc->copy()->addDays($searchDays);

        $overrides = UserScheduleOverride::where('user_id', $user->id)
            ->whereBetween('date', [
                $cursorUtc->copy()->setTimezone($tz)->subDay()->toDateString(),
                $limitUtc->copy()->setTimezone($tz)->addDay()->toDateString(),
            ])
            ->get()
            ->keyBy(fn($o) => Carbon::parse($o->date)->toDateString());

        $meetings = Meeting::where(function ($q) use ($user) {
                $q->where('sales_person_id', $user->id)
                  ->orWhere('closer_id', $user->id)
                  ->orWhere('sales_head_id', $user->id);
            })
            ->whereIn('status', ['confirmed'])
            ->where('scheduled_end_utc', '>', $cursorUtc)
            ->where('scheduled_start_utc', '<', $limitUtc)
            ->orderBy('scheduled_start_utc')
            ->get();

        $guard = 0;
        while ($cursorUtc->lt($limitUtc) && $guard < 200) {
            $guard++;
            $localStart = $cursorUtc->copy()->setTimezone($tz);
            $localEnd = $cursorUtc->copy()->addMinutes($durationMinutes)->setTimezone($tz);
            $dateStr = $localStart->toDateString();

            $override = $overrides->get($dateStr);
            if ($override) {
                if (!$override->is_available) {
                    $cursorUtc = Carbon::parse($dateStr . ' 00:00:00', $tz)->addDay()->setTimezone('UTC');
                    continue;
                }
                if ($override->start_time && $override->end_time) {
                    $ovStart = Carbon::parse($dateStr . ' ' . $override->start_time, $tz);
                    $ovEnd = Carbon::parse($dateStr . ' ' . $override->end_time, $tz);
                    if ($localStart->lt($ovStart)) {
                        $cursorUtc = $ovStart->copy()->setTimezone('UTC');
                        continue;
                    }
                    if ($localEnd->gt($ovEnd)) {
                        $cursorUtc = Carbon::parse($dateStr . ' 00:00:00', $tz)->addDay()->setTimezone('UTC');
                        continue;
                    }
                }
            } elseif ($schedules->isNotEmpty()) {
                $sched = $schedules->get($localStart->dayOfWeek);
                if (!$sched || !$sched->is_working_day) {
                    $cursorUtc = Carbon::parse($dateStr . ' 00:00:00', $tz)->addDay()->setTimezone('UTC');
                    continue;
                }

                $isFullDay = $this->isFullDaySchedule($sched);
                $workStart = Carbon::parse($dateStr . ' ' . $sched->start_time, $tz);
                $workEnd = $isFullDay
                    ? Carbon::parse($dateStr . ' 23:59:59', $tz)->addSecond()
                    : Carbon::parse($dateStr . ' ' . $sched->end_time, $tz);

                if ($localStart->lt($workStart)) {
                    $cursorUtc = $workStart->copy()->setTimezone('UTC');
                    continue;
                }
                if (!$isFullDay && $localEnd->gt($workEnd)) {
                    $cursorUtc = Carbon::parse($dateStr . ' 00:00:00', $tz)->addDay()->setTimezone('UTC');
                    continue;
                }
                if ($sched->break_start_time && $sched->break_end_time) {
                    $breakStart = Carbon::parse($dateStr . ' ' . $sched->break_start_time, $tz);
                    $breakEnd = Carbon::parse($dateStr . ' ' . $sched->break_end_time, $tz);
                    if ($localStart->lt($breakEnd) && $localEnd->gt($breakStart)) {
                        $cursorUtc = $breakEnd->copy()->setTimezone('UTC');
                        continue;
                    }
                }
            }

            $endUtc = $cursorUtc->copy()->addMinutes($durationMinutes);
            $conflict = $meetings->first(function (Meeting $m) use ($cursorUtc, $endUtc) {
                return $m->scheduled_start_utc->lt($endUtc) && $m->scheduled_end_utc->gt($cursorUtc);
            });

            if ($conflict) {
                $cursorUtc = $conflict->scheduled_end_utc->copy();
                continue;
            }

            if ($this->evaluateUser($user, $cursorUtc, $endUtc)['available']) {
                return $cursorUtc;
            }

            $cursorUtc->addMinutes(15);
        }

        return null;
    }

    public function getWorkingWindowLabel(User $user, Carbon $referenceUtc): string
    {
        $tz = $user->timezone ?: 'Asia/Karachi';
        $local = $referenceUtc->copy()->setTimezone($tz);
        $dateStr = $local->toDateString();

        $override = UserScheduleOverride::where('user_id', $user->id)
            ->where('date', $dateStr)
            ->first();

        if ($override) {
            if (!$override->is_available) {
                return 'Off (' . ($override->reason ?: 'Holiday / Override') . ')';
            }
            if ($override->start_time && $override->end_time) {
                return Carbon::parse($dateStr . ' ' . $override->start_time, $tz)->format('g:i A')
                    . ' – '
                    . Carbon::parse($dateStr . ' ' . $override->end_time, $tz)->format('g:i A');
            }
            return 'Available (Custom Override)';
        }

        $sched = UserWorkingSchedule::where('user_id', $user->id)
            ->where('day_of_week', $local->dayOfWeek)
            ->first();

        if (!$sched || !$sched->is_working_day) {
            return 'Off Duty (' . $local->format('D') . ')';
        }

        if ($this->isFullDaySchedule($sched) && !$sched->break_start_time) {
            return '24/7 Available';
        }

        $startStr = Carbon::parse($dateStr . ' ' . $sched->start_time, $tz)->format('g:i A');
        $endStr = Carbon::parse($dateStr . ' ' . $sched->end_time, $tz)->format('g:i A');
        $label = "{$startStr} – {$endStr}";

        if ($sched->break_start_time && $sched->break_end_time) {
            $bStart = Carbon::parse($dateStr . ' ' . $sched->break_start_time, $tz)->format('g:i A');
            $bEnd = Carbon::parse($dateStr . ' ' . $sched->break_end_time, $tz)->format('g:i A');
            $label .= " (Break {$bStart}–{$bEnd})";
        }

        return $label;
    }

    /**
     * Get ALL active Sales Persons & Sales Heads with availability badges for meeting booking UI.
     */
    public function getAllClosersWithAvailability(
        Carbon $startUtc,
        int $durationMinutes = 60,
        string $clientTz = 'Asia/Karachi',
        ?string $viewerTz = null
    ): Collection {
        $endUtc = $startUtc->copy()->addMinutes($durationMinutes);
        $viewerTz = $viewerTz ?: 'Asia/Karachi';

        $members = User::with('role')
            ->whereHas('role', fn($q) => $q->whereIn('name', ['sales_person', 'admin']))
            ->where('status', 'active')
            ->orderBy('name')
            ->get();

        $results = collect();

        foreach ($members as $member) {
            $eval = $this->evaluateUser($member, $startUtc, $endUtc);
            $tz = $member->timezone ?: 'Asia/Karachi';
            $localStart = $startUtc->copy()->setTimezone($tz);
            $localEnd = $endUtc->copy()->setTimezone($tz);
            $viewerStart = $startUtc->copy()->setTimezone($viewerTz);
            $viewerEnd = $endUtc->copy()->setTimezone($viewerTz);
            $workingHoursLabel = $this->getWorkingWindowLabel($member, $startUtc);

            $nextSlotUtc = $eval['available']
                ? $startUtc->copy()
                : $this->findNextAvailableSlot($member, $startUtc, $durationMinutes);

            $results->push([
                'user' => $member,
                'closer' => $member,
                'user_id' => $member->id,
                'closer_id' => $member->id,
                'role' => $member->role?->name,
                'role_label' => $member->isAdmin() ? 'Sales Head' : 'Sales Person',
                'name' => $member->name,
                'country' => $member->country ?: 'Pakistan',
                'timezone' => $tz,
                'available' => $eval['available'],
                'status_label' => $eval['available'] ? 'Available' : 'Not Available',
                'reason_code' => $eval['reason_code'],
                'reason' => $eval['reason_label'],
                'working_hours_label' => $workingHoursLabel,
                'local_start_time' => $localStart->format('g:i A'),
                'local_end_time' => $localEnd->format('g:i A'),
                'local_tz_abbr' => $localStart->format('T'),
                'local_date' => $localStart->toFormattedDateString(),
                'viewer_timezone' => $viewerTz,
                'viewer_start_time' => $viewerStart->format('g:i A'),
                'viewer_end_time' => $viewerEnd->format('g:i A'),
                'viewer_tz_abbr' => $viewerStart->format('T'),
                'next_available_utc' => $nextSlotUtc?->toIso8601String(),
                'next_available_closer' => $nextSlotUtc ? $nextSlotUtc->copy()->setTimezone($tz)->format('D, M d · g:i A T') : null,
                'next_available_client' => $nextSlotUtc ? $nextSlotUtc->copy()->setTimezone($clientTz)->format('D, M d · g:i A T') : null,
                'next_available_viewer' => $nextSlotUtc ? $nextSlotUtc->copy()->setTimezone($viewerTz)->format('D, M d · g:i A T') : null,
                'next_available_client_date' => $nextSlotUtc ? $nextSlotUtc->copy()->setTimezone($clientTz)->format('Y-m-d') : null,
                'next_available_client_time' => $nextSlotUtc ? $nextSlotUtc->copy()->setTimezone($clientTz)->format('H:i') : null,
            ]);
        }

        return $results->sortBy([
            fn($a, $b) => ($b['available'] <=> $a['available']),
            fn($a, $b) => strcasecmp($a['name'], $b['name']),
        ])->values();
    }

    public function getAvailableClosers(Carbon $startUtc, int $durationMinutes = 60, ?string $clientTz = 'Asia/Karachi'): Collection
    {
        return $this->getAllClosersWithAvailability($startUtc, $durationMinutes, $clientTz ?: 'Asia/Karachi')
            ->filter(fn($c) => $c['available'])
            ->values();
    }

    protected function isFullDaySchedule(UserWorkingSchedule $schedule): bool
    {
        $start = substr((string) $schedule->start_time, 0, 5);
        $end = substr((string) $schedule->end_time, 0, 5);
        return $start === '00:00' && ($end === '23:59' || $end === '24:00');
    }
}
