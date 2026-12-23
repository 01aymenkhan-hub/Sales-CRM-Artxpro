@props([
    'calendar' => [],
    'streak' => ['current_days' => 0, 'longest_days' => 0, 'active_today' => false, 'working_days_label' => 'Mon–Fri'],
    'userId' => null,
])
@php
    $calId = 'act_cal_' . substr(md5(uniqid('', true)), 0, 6);
    $calendarUrl = route('gamification.calendar') . ($userId ? ('?user_id=' . $userId) : '');
@endphp

<div class="crm-card p-4 sm:p-5 space-y-4" id="{{ $calId }}" data-calendar-url="{{ $calendarUrl }}">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h2 class="font-display font-bold text-base flex items-center gap-2">
                <i data-lucide="calendar-check-2" class="w-4 h-4 text-teal-500"></i>
                Activity Calendar &amp; Work Streak
            </h2>
            <p class="text-xs mt-0.5" style="color: var(--text-muted);">
                Working days: {{ $streak['working_days_label'] ?? 'Mon–Fri' }} · Click any day to inspect events &amp; points earned
            </p>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
            <span class="crm-badge {{ ($streak['current_days'] ?? 0) > 0 ? 'badge-amber' : 'badge-slate' }}">
                <i data-lucide="flame" class="w-3.5 h-3.5"></i>
                {{ $streak['current_days'] ?? 0 }}-Day Streak (Best: {{ $streak['longest_days'] ?? 0 }}d)
            </span>
            <div class="inline-flex items-center gap-1 rounded-xl border crm-border p-0.5 crm-subtle">
                <button type="button" data-cal-prev="{{ $calendar['prev_month'] ?? '' }}"
                        onclick="loadActivityCalendarMonth('{{ $calId }}', this.dataset.calPrev)"
                        aria-label="Previous month" class="p-1 rounded-lg hover:bg-slate-200/60 dark:hover:bg-slate-700/60 cursor-pointer">
                    <i data-lucide="chevron-left" class="w-3.5 h-3.5"></i>
                </button>
                <span data-cal-month-label class="px-2 text-xs font-bold">{{ $calendar['month_label'] ?? now()->format('F Y') }}</span>
                <button type="button" data-cal-next="{{ $calendar['next_month'] ?? '' }}"
                        onclick="loadActivityCalendarMonth('{{ $calId }}', this.dataset.calNext)"
                        aria-label="Next month" class="p-1 rounded-lg hover:bg-slate-200/60 dark:hover:bg-slate-700/60 cursor-pointer">
                    <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
                </button>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
        <!-- Calendar Grid -->
        <div class="lg:col-span-7 space-y-2">
            <div class="grid grid-cols-7 gap-1 sm:gap-1.5 text-center text-[10px] font-bold uppercase tracking-wider" style="color: var(--text-muted);">
                <span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span><span>Sun</span>
            </div>
            <div data-cal-grid class="grid grid-cols-7 gap-1 sm:gap-1.5">
                @for($b = 0; $b < ($calendar['leading_blanks'] ?? 0); $b++)
                    <div class="h-10 sm:h-11 rounded-xl opacity-20"></div>
                @endfor
                @foreach(($calendar['days'] ?? []) as $day)
                    <button type="button"
                            onclick='selectCalendarDay("{{ $calId }}", @json($day))'
                            class="h-10 sm:h-11 rounded-xl border crm-border p-1 flex flex-col items-center justify-center transition hover:scale-[1.03] cursor-pointer cal-day-{{ $day['intensity'] }} {{ $day['is_today'] ? 'ring-2 ring-[var(--primary)]' : '' }} {{ !$day['is_working_day'] && $day['event_count'] === 0 ? 'opacity-55' : '' }}"
                            title="{{ $day['date'] }}: {{ $day['event_count'] }} event(s), +{{ $day['points_earned'] }} pts">
                        <span class="text-[11px] font-bold leading-none">{{ $day['day'] }}</span>
                        @if($day['points_earned'] > 0)
                            <span class="text-[9px] font-extrabold text-amber-600 dark:text-amber-300 mt-0.5">+{{ $day['points_earned'] }}</span>
                        @elseif($day['event_count'] > 0)
                            <span class="text-[9px] font-semibold mt-0.5" style="color: var(--text-muted);">{{ $day['event_count'] }} act</span>
                        @endif
                    </button>
                @endforeach
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2 text-[10px] pt-1" style="color: var(--text-muted);">
                <span data-cal-summary>{{ $calendar['active_days_count'] ?? 0 }} active day(s) · +{{ $calendar['total_month_points'] ?? 0 }} pts this month</span>
                <div class="inline-flex items-center gap-1">
                    <span>Less</span>
                    <span class="w-3 h-3 rounded cal-day-0 border crm-border"></span>
                    <span class="w-3 h-3 rounded cal-day-1 border crm-border"></span>
                    <span class="w-3 h-3 rounded cal-day-2 border crm-border"></span>
                    <span class="w-3 h-3 rounded cal-day-3 border crm-border"></span>
                    <span class="w-3 h-3 rounded cal-day-4 border crm-border"></span>
                    <span>More</span>
                </div>
            </div>
        </div>

        <!-- Selected Day Event Inspector -->
        <div class="lg:col-span-5 p-4 rounded-2xl crm-subtle border crm-border min-h-[160px] flex flex-col justify-between" data-cal-day-detail>
            @php
                $todayDay = collect($calendar['days'] ?? [])->firstWhere('is_today', true) ?? collect($calendar['days'] ?? [])->last();
            @endphp
            @if($todayDay)
                <div class="space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-wider" style="color: var(--text-muted);">Selected Day</div>
                            <div class="font-display font-bold text-sm">{{ $todayDay['date'] }} ({{ $todayDay['weekday'] }})</div>
                        </div>
                        <span class="crm-badge {{ $todayDay['points_earned'] > 0 ? 'badge-amber' : 'badge-slate' }}">
                            +{{ $todayDay['points_earned'] }} pts
                        </span>
                    </div>
                    <div class="space-y-1.5 max-h-44 overflow-y-auto">
                        @forelse($todayDay['events'] as $ev)
                            <div class="p-2 rounded-xl border crm-border text-xs flex items-center justify-between gap-2" style="background-color: var(--bg-card);">
                                <div class="min-w-0">
                                    <div class="font-semibold truncate">{{ $ev['summary'] }}</div>
                                    <div class="text-[10px]" style="color: var(--text-muted);">{{ $ev['event_label'] }} · {{ $ev['time'] }}</div>
                                </div>
                                @if($ev['points'] > 0)
                                    <span class="text-[11px] font-bold text-amber-600 dark:text-amber-400 flex-shrink-0">+{{ $ev['points'] }}</span>
                                @endif
                            </div>
                        @empty
                            <div class="py-8 text-center text-xs" style="color: var(--text-muted);">No recorded events on this date.</div>
                        @endforelse
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>

@once
@push('scripts')
<script>
window.selectCalendarDay = function(calId, day) {
    const root = document.getElementById(calId);
    const box = root?.querySelector('[data-cal-day-detail]');
    if (!box || !day) return;
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const evs = (day.events && day.events.length > 0)
        ? day.events.map((ev) => `
            <div class="p-2 rounded-xl border crm-border text-xs flex items-center justify-between gap-2" style="background-color: var(--bg-card);">
                <div class="min-w-0">
                    <div class="font-semibold truncate">${esc(ev.summary)}</div>
                    <div class="text-[10px]" style="color: var(--text-muted);">${esc(ev.event_label)} · ${esc(ev.time || '')}</div>
                </div>
                ${ev.points > 0 ? `<span class="text-[11px] font-bold text-amber-600 dark:text-amber-400 flex-shrink-0">+${Number(ev.points)}</span>` : ''}
            </div>
        `).join('')
        : `<div class="py-8 text-center text-xs" style="color: var(--text-muted);">No recorded events on ${esc(day.date)}.</div>`;

    box.innerHTML = `
        <div class="space-y-2.5">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <div class="text-[10px] font-bold uppercase tracking-wider" style="color: var(--text-muted);">Selected Day${day.is_working_day ? ' · Working Day' : ' · Non-Working Day'}</div>
                    <div class="font-display font-bold text-sm">${esc(day.date)} (${esc(day.weekday)})</div>
                </div>
                <span class="crm-badge ${day.points_earned > 0 ? 'badge-amber' : 'badge-slate'}">+${Number(day.points_earned)} pts</span>
            </div>
            <div class="space-y-1.5 max-h-44 overflow-y-auto">${evs}</div>
        </div>
    `;
};

window.loadActivityCalendarMonth = function(calId, monthKey) {
    const root = document.getElementById(calId);
    if (!root || !monthKey) return;
    const baseUrl = root.getAttribute('data-calendar-url');
    const sep = baseUrl.includes('?') ? '&' : '?';

    fetch(`${baseUrl}${sep}month=${encodeURIComponent(monthKey)}`, { headers: { Accept: 'application/json' } })
        .then((r) => r.json())
        .then((data) => {
            if (!data.success || !data.calendar) return;
            const c = data.calendar;
            const labelEl = root.querySelector('[data-cal-month-label]');
            const prevBtn = root.querySelector('[data-cal-prev]');
            const nextBtn = root.querySelector('[data-cal-next]');
            const summaryEl = root.querySelector('[data-cal-summary]');
            const grid = root.querySelector('[data-cal-grid]');

            if (labelEl) labelEl.textContent = c.month_label;
            if (prevBtn) prevBtn.dataset.calPrev = c.prev_month;
            if (nextBtn) nextBtn.dataset.calNext = c.next_month;
            if (summaryEl) summaryEl.textContent = `${c.active_days_count} active day(s) · +${c.total_month_points} pts this month`;

            if (grid) {
                let html = '';
                for (let i = 0; i < (c.leading_blanks || 0); i++) {
                    html += `<div class="h-11 rounded-xl opacity-20"></div>`;
                }
                c.days.forEach((d, idx) => {
                    html += `
                        <button type="button" data-cal-day-idx="${idx}"
                            class="h-11 rounded-xl border crm-border p-1 flex flex-col items-center justify-center transition hover:scale-[1.03] cursor-pointer cal-day-${d.intensity} ${d.is_today ? 'ring-2 ring-[var(--primary)]' : ''} ${!d.is_working_day && d.event_count === 0 ? 'opacity-55' : ''}">
                            <span class="text-[11px] font-bold leading-none">${d.day}</span>
                            ${d.points_earned > 0
                                ? `<span class="text-[9px] font-extrabold text-amber-600 dark:text-amber-300 mt-0.5">+${d.points_earned}</span>`
                                : (d.event_count > 0 ? `<span class="text-[9px] font-semibold mt-0.5" style="color: var(--text-muted);">${d.event_count} act</span>` : '')}
                        </button>
                    `;
                });
                grid.innerHTML = html;
                grid.querySelectorAll('[data-cal-day-idx]').forEach((btn) => {
                    btn.addEventListener('click', () => {
                        const dayObj = c.days[Number(btn.dataset.calDayIdx)];
                        window.selectCalendarDay(calId, dayObj);
                    });
                });
                if (c.days.length > 0) {
                    const pick = c.days.find((d) => d.event_count > 0) || c.days[0];
                    window.selectCalendarDay(calId, pick);
                }
            }
        });
};
</script>
@endpush
@endonce
