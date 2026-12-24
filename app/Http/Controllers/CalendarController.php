<?php

namespace App\Http\Controllers;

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
        $userTz = $user->timezone ?: 'Asia/Karachi';

        $monthParam = $request->input('month', now($userTz)->format('Y-m'));
        try {
            $currentMonth = Carbon::createFromFormat('Y-m', $monthParam, $userTz)->startOfMonth();
        } catch (\Throwable $e) {
            $currentMonth = now($userTz)->startOfMonth();
        }

        $gridStart = $currentMonth->copy()->startOfWeek(Carbon::SUNDAY);
        $gridEnd = $currentMonth->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY);

        $query = Meeting::with(['lead', 'salesPerson', 'closer', 'bookedBy', 'salesHead', 'attendance'])
            ->whereBetween('scheduled_start_utc', [
                $gridStart->copy()->setTimezone('UTC'),
                $gridEnd->copy()->setTimezone('UTC'),
            ]);

        if ($user->isSalesPerson()) {
            $query->where(function ($q) use ($user) {
                $q->where('sales_person_id', $user->id)
                  ->orWhere('booked_by_id', $user->id)
                  ->orWhere('closer_id', $user->id);
            });
        }

        if ($user->isAdmin() && $request->filled('sales_person_id')) {
            $spId = (int) $request->input('sales_person_id');
            $query->where(fn($q) => $q->where('sales_person_id', $spId)->orWhere('closer_id', $spId));
        }

        if ($request->filled('meeting_mode') && in_array($request->input('meeting_mode'), ['online', 'physical'], true)) {
            $query->where('meeting_mode', $request->input('meeting_mode'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $meetings = $query->orderBy('scheduled_start_utc', 'asc')->get();

        $meetingsByDay = $meetings->groupBy(function (Meeting $m) use ($userTz) {
            return $m->scheduled_start_utc->copy()->setTimezone($userTz)->format('Y-m-d');
        });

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
        $salesPersons = $user->isAdmin()
            ? User::whereHas('role', fn($q) => $q->where('name', 'sales_person'))->orderBy('name')->get()
            : collect();
        $googleConnection = $user->calendarConnection;
        $googleConnected = (bool) $googleConnection?->isUsableForOnlineMeetings();

        return view('calendar.index', compact(
            'currentMonth',
            'days',
            'meetings',
            'upcomingList',
            'userTz',
            'salesPersons',
            'googleConnected',
            'googleConnection'
        ));
    }
}
