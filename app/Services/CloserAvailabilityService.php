<?php

namespace App\Services;

use App\Models\Meeting;
use App\Models\User;
use App\Models\UserScheduleOverride;
use App\Models\UserWorkingSchedule;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class CloserAvailabilityService
{
    /**
     * Resolve the configured active Sales Head (Admin) for fallback assignment.
     */
    public function getActiveSalesHead(): ?User
    {
        return User::whereHas('role', fn($q) => $q->where('name', 'admin'))
            ->where('status', 'active')
            ->orderBy('id', 'asc')
            ->first();
    }

    /**
     * Evaluate Sales Head availability using existing schedule, timezone, override, and conflict rules.
     * Note: If the Sales Head has explicit UserWorkingSchedule rows configured, working hours and breaks
     * are enforced; otherwise schedule overrides and overlapping confirmed meetings are enforced.
     */
    public function evaluateSalesHead(User $salesHead, Carbon $startUtc, Carbon $endUtc, ?int $excludeMeetingId = null): array
    {
        if ($salesHead->status !== 'active') {
            return [
                'available' => false,
                'reason_code' => 'inactive',
                'reason_label' => 'Sales Head account is inactive',
            ];
        }

        $tz = $salesHead->timezone ?: 'UTC';
        $localStart = $startUtc->copy()->setTimezone($tz);
        $localEnd = $endUtc->copy()->setTimezone($tz);

        // 1. Check Schedule Overrides / Holidays
        $override = UserScheduleOverride::where('user_id', $salesHead->id)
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
                        'reason_label' => 'Outside Sales Head custom hours',
                    ];
                }
            }
        } elseif (UserWorkingSchedule::where('user_id', $salesHead->id)->exists()) {
            // 2. Enforce configured working schedule if the Sales Head has one defined
            $schedule = UserWorkingSchedule::where('user_id', $salesHead->id)
                ->where('day_of_week', $localStart->dayOfWeek)
                ->first();

            if (!$schedule || !$schedule->is_working_day) {
                return [
                    'available' => false,
                    'reason_code' => 'non_working_day',
                    'reason_label' => 'Sales Head day off (' . $localStart->format('l') . ')',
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
                    'reason_label' => 'Outside Sales Head working hours',
                ];
            }

            if ($schedule->break_start_time && $schedule->break_end_time) {
                $breakStart = Carbon::parse($localStart->toDateString() . ' ' . $schedule->break_start_time, $tz);
                $breakEnd = Carbon::parse($localStart->toDateString() . ' ' . $schedule->break_end_time, $tz);
                if ($localStart->lt($breakEnd) && $localEnd->gt($breakStart)) {
                    return [
                        'available' => false,
                        'reason_code' => 'break_time',
                        'reason_label' => 'Sales Head on break (' . $breakStart->format('g:i A') . '–' . $breakEnd->format('g:i A') . ')',
                    ];
                }
            }
        }

        // 3. Check for any overlapping confirmed meeting involving the Sales Head
        $conflictQuery = Meeting::where(function ($q) use ($salesHead) {
            $q->where('sales_head_id', $salesHead->id)
              ->orWhere('closer_id', $salesHead->id);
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
                'reason_label' => 'Sales Head already has a confirmed meeting during this slot',
                'conflict_end_utc' => $conflict->scheduled_end_utc,
            ];
        }

        return [
            'available' => true,
            'reason_code' => 'available',
            'reason_label' => 'Sales Head available for fallback assignment',
        ];
    }

    /**
     * Check strictly whether the Closer (or Sales Head) already has an overlapping confirmed meeting (or unavailable holiday override / inactive status)
     */
    public function hasHardSchedulingConflict(User $closer, Carbon $startUtc, Carbon $endUtc, ?int $excludeMeetingId = null): ?string
    {
        $roleLabel = $closer->isAdmin() ? 'Sales Head' : 'Assigned Closer';

        if ($closer->status !== 'active') {
            return "{$roleLabel} account is inactive.";
        }

        $closerTz = $closer->timezone ?: 'UTC';
        $closerStart = $startUtc->copy()->setTimezone($closerTz);

        $override = UserScheduleOverride::where('user_id', $closer->id)
            ->where('date', $closerStart->toDateString())
            ->where('is_available', false)
            ->first();
        if ($override) {
            return "{$roleLabel} is marked unavailable / on holiday on " . $closerStart->toDateString() . '.';
        }

        $conflictQuery = Meeting::where(function ($q) use ($closer) {
            $q->where('closer_id', $closer->id);
            if ($closer->isAdmin()) {
                $q->orWhere('sales_head_id', $closer->id);
            }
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
            return "{$roleLabel} already has another confirmed meeting during this time slot.";
        }

        return null;
    }

    /**
     * Check if a specific Closer is available for a given UTC start and end time
     */
    public function isCloserAvailable(User $closer, Carbon $startUtc, Carbon $endUtc, ?int $excludeMeetingId = null): bool
    {
        return $this->evaluateCloser($closer, $startUtc, $endUtc, $excludeMeetingId)['available'];
    }

    /**
     * Evaluate availability for a Closer with detailed reason & conflict context
     */
    public function evaluateCloser(User $closer, Carbon $startUtc, Carbon $endUtc, ?int $excludeMeetingId = null): array
    {
        if ($closer->status !== 'active') {
            return [
                'available' => false,
                'reason_code' => 'inactive',
                'reason_label' => 'Inactive account',
            ];
        }

        $closerTz = $closer->timezone ?: 'UTC';

        // Convert UTC meeting window to Closer's local timezone
        $closerStart = $startUtc->copy()->setTimezone($closerTz);
        $closerEnd = $endUtc->copy()->setTimezone($closerTz);

        // 1. Check Schedule Overrides / Holidays for start date
        $override = UserScheduleOverride::where('user_id', $closer->id)
            ->where('date', $closerStart->toDateString())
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
                $overrideStart = Carbon::parse($closerStart->toDateString() . ' ' . $override->start_time, $closerTz);
                $overrideEnd = Carbon::parse($closerStart->toDateString() . ' ' . $override->end_time, $closerTz);

                if ($closerStart->lt($overrideStart) || $closerEnd->gt($overrideEnd)) {
                    return [
                        'available' => false,
                        'reason_code' => 'outside_override_hours',
                        'reason_label' => 'Outside custom hours',
                    ];
                }
            }
        } else {
            // 2. Check Standard Weekly Working Schedule
            $dayOfWeek = $closerStart->dayOfWeek; // 0=Sunday, 1=Monday, ..., 6=Saturday
            $schedule = UserWorkingSchedule::where('user_id', $closer->id)
                ->where('day_of_week', $dayOfWeek)
                ->first();

            // If no schedule configured or not a working day
            if (!$schedule || !$schedule->is_working_day) {
                return [
                    'available' => false,
                    'reason_code' => 'non_working_day',
                    'reason_label' => 'Day off (' . $closerStart->format('l') . ')',
                ];
            }

            $isFullDay = $this->isFullDaySchedule($schedule);
            $workStart = Carbon::parse($closerStart->toDateString() . ' ' . $schedule->start_time, $closerTz);
            $workEnd = $isFullDay
                ? Carbon::parse($closerStart->toDateString() . ' 23:59:59', $closerTz)->addSecond()
                : Carbon::parse($closerStart->toDateString() . ' ' . $schedule->end_time, $closerTz);

            // Handle midnight-crossing slots cleanly when Closer is 24/7 available on both start & end days
            $spansMidnight = $closerEnd->toDateString() !== $closerStart->toDateString();
            if ($spansMidnight && $isFullDay) {
                $nextDaySchedule = UserWorkingSchedule::where('user_id', $closer->id)
                    ->where('day_of_week', $closerEnd->dayOfWeek)
                    ->first();
                $nextDayOverride = UserScheduleOverride::where('user_id', $closer->id)
                    ->where('date', $closerEnd->toDateString())
                    ->first();

                $nextDayBlocked = ($nextDayOverride && !$nextDayOverride->is_available)
                    || (!$nextDayOverride && (!$nextDaySchedule || !$nextDaySchedule->is_working_day));

                if ($nextDayBlocked) {
                    return [
                        'available' => false,
                        'reason_code' => 'outside_working_hours',
                        'reason_label' => 'Outside working hours',
                    ];
                }
            } elseif ($closerStart->lt($workStart) || $closerEnd->gt($workEnd)) {
                return [
                    'available' => false,
                    'reason_code' => 'outside_working_hours',
                    'reason_label' => 'Outside working hours',
                ];
            }

            // 3. Check Break Times
            if ($schedule->break_start_time && $schedule->break_end_time) {
                $breakStart = Carbon::parse($closerStart->toDateString() . ' ' . $schedule->break_start_time, $closerTz);
                $breakEnd = Carbon::parse($closerStart->toDateString() . ' ' . $schedule->break_end_time, $closerTz);

                // If meeting overlaps with break time: (StartA < EndB) and (EndA > StartB)
                if ($closerStart->lt($breakEnd) && $closerEnd->gt($breakStart)) {
                    return [
                        'available' => false,
                        'reason_code' => 'break_time',
                        'reason_label' => 'On break (' . $breakStart->format('g:i A') . '–' . $breakEnd->format('g:i A') . ')',
                    ];
                }
            }
        }

        // 4. Check for conflicting CRM Meetings
        $conflictQuery = Meeting::where('closer_id', $closer->id)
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
                'reason_label' => 'Booked with another meeting',
                'conflict_end_utc' => $conflict->scheduled_end_utc,
            ];
        }

        return [
            'available' => true,
            'reason_code' => 'available',
            'reason_label' => 'Available for this slot',
        ];
    }

    /**
     * Find the next UTC start timestamp when this Closer is genuinely free for $durationMinutes
     */
    public function findNextAvailableSlot(User $closer, Carbon $fromUtc, int $durationMinutes = 60, int $searchDays = 14): ?Carbon
    {
        if ($closer->status !== 'active') {
            return null;
        }

        $closerTz = $closer->timezone ?: 'UTC';
        $schedules = UserWorkingSchedule::where('user_id', $closer->id)->get()->keyBy('day_of_week');
        if ($schedules->isEmpty()) {
            return null;
        }

        $cursorUtc = $fromUtc->copy();
        if ($cursorUtc->isPast()) {
            $cursorUtc = now('UTC')->addMinutes(15);
            // Round up to nearest 15-minute mark
            $rem = $cursorUtc->minute % 15;
            if ($rem > 0) {
                $cursorUtc->addMinutes(15 - $rem);
            }
            $cursorUtc->second(0);
        }

        $limitUtc = $cursorUtc->copy()->addDays($searchDays);

        $overrides = UserScheduleOverride::where('user_id', $closer->id)
            ->whereBetween('date', [
                $cursorUtc->copy()->setTimezone($closerTz)->subDay()->toDateString(),
                $limitUtc->copy()->setTimezone($closerTz)->addDay()->toDateString(),
            ])
            ->get()
            ->keyBy(fn($o) => Carbon::parse($o->date)->toDateString());

        $meetings = Meeting::where('closer_id', $closer->id)
            ->whereIn('status', ['confirmed'])
            ->where('scheduled_end_utc', '>', $cursorUtc)
            ->where('scheduled_start_utc', '<', $limitUtc)
            ->orderBy('scheduled_start_utc')
            ->get();

        $guard = 0;
        while ($cursorUtc->lt($limitUtc) && $guard < 200) {
            $guard++;
            $localStart = $cursorUtc->copy()->setTimezone($closerTz);
            $localEnd = $cursorUtc->copy()->addMinutes($durationMinutes)->setTimezone($closerTz);
            $dateStr = $localStart->toDateString();

            $override = $overrides->get($dateStr);
            if ($override) {
                if (!$override->is_available) {
                    $cursorUtc = Carbon::parse($dateStr . ' 00:00:00', $closerTz)->addDay()->setTimezone('UTC');
                    continue;
                }
                if ($override->start_time && $override->end_time) {
                    $ovStart = Carbon::parse($dateStr . ' ' . $override->start_time, $closerTz);
                    $ovEnd = Carbon::parse($dateStr . ' ' . $override->end_time, $closerTz);
                    if ($localStart->lt($ovStart)) {
                        $cursorUtc = $ovStart->copy()->setTimezone('UTC');
                        continue;
                    }
                    if ($localEnd->gt($ovEnd)) {
                        $cursorUtc = Carbon::parse($dateStr . ' 00:00:00', $closerTz)->addDay()->setTimezone('UTC');
                        continue;
                    }
                }
            } else {
                $sched = $schedules->get($localStart->dayOfWeek);
                if (!$sched || !$sched->is_working_day) {
                    $cursorUtc = Carbon::parse($dateStr . ' 00:00:00', $closerTz)->addDay()->setTimezone('UTC');
                    continue;
                }

                $isFullDay = $this->isFullDaySchedule($sched);
                $workStart = Carbon::parse($dateStr . ' ' . $sched->start_time, $closerTz);
                $workEnd = $isFullDay
                    ? Carbon::parse($dateStr . ' 23:59:59', $closerTz)->addSecond()
                    : Carbon::parse($dateStr . ' ' . $sched->end_time, $closerTz);

                if ($localStart->lt($workStart)) {
                    $cursorUtc = $workStart->copy()->setTimezone('UTC');
                    continue;
                }

                if (!$isFullDay && $localEnd->gt($workEnd)) {
                    $cursorUtc = Carbon::parse($dateStr . ' 00:00:00', $closerTz)->addDay()->setTimezone('UTC');
                    continue;
                }

                if ($sched->break_start_time && $sched->break_end_time) {
                    $breakStart = Carbon::parse($dateStr . ' ' . $sched->break_start_time, $closerTz);
                    $breakEnd = Carbon::parse($dateStr . ' ' . $sched->break_end_time, $closerTz);
                    if ($localStart->lt($breakEnd) && $localEnd->gt($breakStart)) {
                        $cursorUtc = $breakEnd->copy()->setTimezone('UTC');
                        continue;
                    }
                }
            }

            // Check conflicting confirmed meeting
            $endUtc = $cursorUtc->copy()->addMinutes($durationMinutes);
            $conflict = $meetings->first(function (Meeting $m) use ($cursorUtc, $endUtc) {
                return $m->scheduled_start_utc->lt($endUtc) && $m->scheduled_end_utc->gt($cursorUtc);
            });

            if ($conflict) {
                $cursorUtc = $conflict->scheduled_end_utc->copy();
                continue;
            }

            // Final authoritative verification
            if ($this->isCloserAvailable($closer, $cursorUtc, $endUtc)) {
                return $cursorUtc;
            }

            $cursorUtc->addMinutes(15);
        }

        return null;
    }

    /**
     * Human-readable working hours label for a Closer on the date of $referenceUtc
     */
    public function getWorkingWindowLabel(User $closer, Carbon $referenceUtc): string
    {
        $closerTz = $closer->timezone ?: 'UTC';
        $local = $referenceUtc->copy()->setTimezone($closerTz);
        $dateStr = $local->toDateString();

        $override = UserScheduleOverride::where('user_id', $closer->id)
            ->where('date', $dateStr)
            ->first();

        if ($override) {
            if (!$override->is_available) {
                return 'Off (' . ($override->reason ?: 'Holiday / Override') . ')';
            }
            if ($override->start_time && $override->end_time) {
                return Carbon::parse($dateStr . ' ' . $override->start_time, $closerTz)->format('g:i A')
                    . ' – '
                    . Carbon::parse($dateStr . ' ' . $override->end_time, $closerTz)->format('g:i A');
            }
            return 'Available (Custom Override)';
        }

        $sched = UserWorkingSchedule::where('user_id', $closer->id)
            ->where('day_of_week', $local->dayOfWeek)
            ->first();

        if (!$sched || !$sched->is_working_day) {
            return 'Off Duty (' . $local->format('D') . ')';
        }

        if ($this->isFullDaySchedule($sched) && !$sched->break_start_time) {
            return '24/7 Available';
        }

        $startStr = Carbon::parse($dateStr . ' ' . $sched->start_time, $closerTz)->format('g:i A');
        $endStr = Carbon::parse($dateStr . ' ' . $sched->end_time, $closerTz)->format('g:i A');
        $label = "{$startStr} – {$endStr}";

        if ($sched->break_start_time && $sched->break_end_time) {
            $bStart = Carbon::parse($dateStr . ' ' . $sched->break_start_time, $closerTz)->format('g:i A');
            $bEnd = Carbon::parse($dateStr . ' ' . $sched->break_end_time, $closerTz)->format('g:i A');
            $label .= " (Break {$bStart}–{$bEnd})";
        }

        return $label;
    }

    /**
     * Get list of ALL active Closers with Available / Not Available tags, reason & next available time
     */
    public function getAllClosersWithAvailability(
        Carbon $startUtc,
        int $durationMinutes = 60,
        string $clientTz = 'UTC',
        ?string $viewerTz = null
    ): Collection {
        $endUtc = $startUtc->copy()->addMinutes($durationMinutes);
        $viewerTz = $viewerTz ?: 'UTC';

        $closers = User::whereHas('role', function ($q) {
            $q->where('name', 'closer');
        })->where('status', 'active')->orderBy('name')->get();

        $results = collect();

        foreach ($closers as $closer) {
            $eval = $this->evaluateCloser($closer, $startUtc, $endUtc);
            $closerTz = $closer->timezone ?: 'UTC';
            $localStart = $startUtc->copy()->setTimezone($closerTz);
            $localEnd = $endUtc->copy()->setTimezone($closerTz);
            $viewerStart = $startUtc->copy()->setTimezone($viewerTz);
            $viewerEnd = $endUtc->copy()->setTimezone($viewerTz);
            $workingHoursLabel = $this->getWorkingWindowLabel($closer, $startUtc);

            $nextSlotUtc = $eval['available']
                ? $startUtc->copy()
                : $this->findNextAvailableSlot($closer, $startUtc, $durationMinutes);

            $results->push([
                'closer' => $closer,
                'closer_id' => $closer->id,
                'name' => $closer->name,
                'country' => $closer->country ?: 'Global',
                'timezone' => $closerTz,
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
                'next_available_closer' => $nextSlotUtc
                    ? $nextSlotUtc->copy()->setTimezone($closerTz)->format('D, M d · g:i A T')
                    : null,
                'next_available_client' => $nextSlotUtc
                    ? $nextSlotUtc->copy()->setTimezone($clientTz)->format('D, M d · g:i A T')
                    : null,
                'next_available_viewer' => $nextSlotUtc
                    ? $nextSlotUtc->copy()->setTimezone($viewerTz)->format('D, M d · g:i A T')
                    : null,
                'next_available_client_date' => $nextSlotUtc
                    ? $nextSlotUtc->copy()->setTimezone($clientTz)->format('Y-m-d')
                    : null,
                'next_available_client_time' => $nextSlotUtc
                    ? $nextSlotUtc->copy()->setTimezone($clientTz)->format('H:i')
                    : null,
            ]);
        }

        // Available closers first, then unavailable closers alphabetically
        return $results->sortBy([
            fn($a, $b) => ($b['available'] <=> $a['available']),
            fn($a, $b) => strcasecmp($a['name'], $b['name']),
        ])->values();
    }

    /**
     * Get list of all Closers genuinely available for the proposed meeting window (backward compatible)
     */
    public function getAvailableClosers(Carbon $startUtc, int $durationMinutes = 60, ?string $clientTz = 'UTC'): Collection
    {
        return $this->getAllClosersWithAvailability($startUtc, $durationMinutes, $clientTz ?: 'UTC')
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
