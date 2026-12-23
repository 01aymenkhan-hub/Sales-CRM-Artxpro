<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class UserWorkingSchedule extends Model
{
    use HasFactory;

    public const DAY_NAMES = [
        0 => 'Sunday',
        1 => 'Monday',
        2 => 'Tuesday',
        3 => 'Wednesday',
        4 => 'Thursday',
        5 => 'Friday',
        6 => 'Saturday',
    ];

    protected $fillable = [
        'user_id',
        'day_of_week',
        'is_working_day',
        'start_time',
        'end_time',
        'break_start_time',
        'break_end_time',
    ];

    protected $casts = [
        'is_working_day' => 'boolean',
        'day_of_week' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function defaultDayAttributes(int $dayOfWeek): array
    {
        $isWeekday = ($dayOfWeek >= 1 && $dayOfWeek <= 5);

        return [
            'day_of_week' => $dayOfWeek,
            'is_working_day' => $isWeekday,
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'break_start_time' => $isWeekday ? '13:00:00' : null,
            'break_end_time' => $isWeekday ? '14:00:00' : null,
        ];
    }

    /**
     * Ensure every day (Sun-Sat) has a persisted default shift row for a Booker or Closer.
     */
    public static function initializeDefaultsForUser(User $user): void
    {
        for ($day = 0; $day <= 6; $day++) {
            $defaults = self::defaultDayAttributes($day);
            self::firstOrCreate(
                ['user_id' => $user->id, 'day_of_week' => $day],
                $defaults
            );
        }
    }

    /**
     * Return an ordered 7-day schedule collection, filling unsaved days with default shift templates.
     */
    public static function resolvedWeekForUser(User $user): EloquentCollection
    {
        $saved = $user->workingSchedules()->orderBy('day_of_week')->get()->keyBy('day_of_week');
        $week = new EloquentCollection();

        for ($day = 0; $day <= 6; $day++) {
            if ($saved->has($day)) {
                $week->push($saved->get($day));
            } else {
                $week->push(new self(array_merge(['user_id' => $user->id], self::defaultDayAttributes($day))));
            }
        }

        return $week;
    }

    /**
     * Persist validated 7-day schedule rows atomically.
     */
    public static function syncWeekForUser(User $user, array $schedules): EloquentCollection
    {
        DB::transaction(function () use ($user, $schedules) {
            self::initializeDefaultsForUser($user);

            foreach ($schedules as $sched) {
                $isWorking = !empty($sched['is_working_day']);
                self::updateOrCreate(
                    ['user_id' => $user->id, 'day_of_week' => (int) $sched['day_of_week']],
                    [
                        'is_working_day' => $isWorking,
                        'start_time' => !empty($sched['start_time']) ? self::normalizeTime($sched['start_time']) : '09:00:00',
                        'end_time' => !empty($sched['end_time']) ? self::normalizeTime($sched['end_time']) : '17:00:00',
                        'break_start_time' => !empty($sched['break_start_time']) ? self::normalizeTime($sched['break_start_time']) : null,
                        'break_end_time' => !empty($sched['break_end_time']) ? self::normalizeTime($sched['break_end_time']) : null,
                    ]
                );
            }
        });

        return $user->workingSchedules()->orderBy('day_of_week')->get();
    }

    protected static function normalizeTime(string $time): string
    {
        $trimmed = trim($time);
        return strlen($trimmed) === 5 ? $trimmed . ':00' : $trimmed;
    }
}
