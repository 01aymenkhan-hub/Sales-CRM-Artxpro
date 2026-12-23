<?php

namespace App\Http\Controllers;

use App\Models\CrmNotification;
use App\Models\Meeting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class CalendarController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::user();
        $userTz = $user->timezone ?: 'UTC';

        $monthParam = $request->input('month', now($userTz)->format('Y-m'));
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

        // Defense-in-depth: keep join URLs out of Booker-facing calendar views & objects
        $meetings->each(function (Meeting $m) use ($user) {
            $m->setAttribute('has_zoom_link', !empty($m->zoom_join_url));
            if (!$user->canJoinMeeting($m)) {
                $m->setAttribute('zoom_join_url', null);
                $m->setAttribute('zoom_start_url', null);
            }
        });

        // Group meetings by date in the viewing user's local timezone
        $meetingsByDay = $meetings->groupBy(function (Meeting $m) use ($userTz) {
            return $m->scheduled_start_utc->copy()->setTimezone($userTz)->format('Y-m-d');
        });

        // Build calendar weeks array
        $days = [];
        $cursor = $gridStart->copy();
        while ($cursor->lte($gridEnd)) {
            $dateKey = $cursor->format('Y-m-d');
            $days[] = [
                'date' => $cursor->copy(),
                'date_key' => $dateKey,
                'is_current_month' => $cursor->month === $currentMonth->month,
                'is_today' => $cursor->isSameDay(now($userTz)),
                'meetings' => $meetingsByDay->get($dateKey, collect()),
            ];
            $cursor->addDay();
        }

        $upcomingList = $meetings->filter(fn($m) => $m->scheduled_start_utc->gte(now()) && $m->status === 'confirmed')->take(8);
        $closers = $user->isAdmin() ? User::whereHas('role', fn($q) => $q->where('name', 'closer'))->get() : collect();
        $googleConnected = $user->isBooker() ? false : (bool) $user->calendarConnection;

        // For Bookers, show their related meeting / schedule notifications directly inside the CRM Calendar
        $bookerNotifications = $user->isBooker()
            ? CrmNotification::where('user_id', $user->id)
                ->whereIn('category', ['meetings', 'rescheduling', 'reminders'])
                ->orderByDesc('created_at')
                ->limit(10)
                ->get()
            : collect();

        return view('calendar.index', compact(
            'currentMonth',
            'days',
            'meetings',
            'upcomingList',
            'userTz',
            'closers',
            'googleConnected',
            'bookerNotifications'
        ));
    }
}
