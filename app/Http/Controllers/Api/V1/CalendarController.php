<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\CrmNotification;
use App\Models\Meeting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CalendarController extends ApiController
{
    /**
     * Get monthly interactive CRM calendar grid, meetings, and Booker schedule notifications.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        $userTz = $user->timezone ?: 'UTC';

        $monthParam = (string) $request->input('month', now($userTz)->format('Y-m'));
        try {
            $currentMonth = Carbon::createFromFormat('Y-m', $monthParam, $userTz)->startOfMonth();
        } catch (\Throwable $e) {
            $currentMonth = now($userTz)->startOfMonth();
        }

        $gridStart = $currentMonth->copy()->startOfWeek(Carbon::SUNDAY);
        $gridEnd = $currentMonth->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY);

        $query = Meeting::with(['lead', 'closer', 'bookedBy', 'salesHead', 'attendance'])
            ->whereBetween('scheduled_start_utc', [
                $gridStart->copy()->setTimezone('UTC'),
                $gridEnd->copy()->setTimezone('UTC'),
            ]);

        if ($user->isBooker()) {
            $query->where('booked_by_id', $user->id);
        } elseif ($user->isCloser()) {
            $query->where('closer_id', $user->id);
        }

        if ($user->isAdmin() && $request->filled('closer_id')) {
            $query->where('closer_id', $request->input('closer_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $meetings = $query->orderBy('scheduled_start_utc', 'asc')->get();
        $serialized = $meetings->map(fn(Meeting $m) => $this->serializeMeeting($m, $user));
        $meetingsByDay = $serialized->groupBy(function (array $m) use ($userTz) {
            return Carbon::parse($m['scheduled_start_utc'])->setTimezone($userTz)->format('Y-m-d');
        });

        $days = [];
        $cursor = $gridStart->copy();
        while ($cursor->lte($gridEnd)) {
            $dateKey = $cursor->format('Y-m-d');
            $days[] = [
                'date_key' => $dateKey,
                'day' => (int) $cursor->day,
                'weekday' => $cursor->format('D'),
                'is_current_month' => $cursor->month === $currentMonth->month,
                'is_today' => $cursor->isSameDay(now($userTz)),
                'meetings' => $meetingsByDay->get($dateKey, collect())->values()->all(),
            ];
            $cursor->addDay();
        }

        $upcomingList = $serialized
            ->filter(fn(array $m) => Carbon::parse($m['scheduled_start_utc'])->gte(now()) && $m['status'] === 'confirmed')
            ->take(8)
            ->values()
            ->all();

        $closers = $user->isAdmin()
            ? User::whereHas('role', fn($q) => $q->where('name', 'closer'))->get(['id', 'name', 'timezone'])
            : [];

        $bookerNotifications = $user->isBooker()
            ? CrmNotification::where('user_id', $user->id)
                ->whereIn('category', ['meetings', 'rescheduling', 'reminders'])
                ->orderByDesc('created_at')
                ->limit(10)
                ->get()
                ->map(fn(CrmNotification $n) => $n->toFrontendPayload($userTz))
                ->values()
                ->all()
            : [];

        return $this->ok([
            'month_key' => $currentMonth->format('Y-m'),
            'month_label' => $currentMonth->format('F Y'),
            'prev_month' => $currentMonth->copy()->subMonthNoOverflow()->format('Y-m'),
            'next_month' => $currentMonth->copy()->addMonthNoOverflow()->format('Y-m'),
            'timezone' => $userTz,
            'google_connected' => $user->isBooker() ? false : (bool) $user->calendarConnection,
            'days' => $days,
            'upcoming_meetings' => $upcomingList,
            'closers' => $closers,
            'booker_notifications' => $bookerNotifications,
        ]);
    }
}
