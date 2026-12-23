@extends('layouts.app')

@section('title', 'Edit User: ' . $user->clean_name)
@section('header_title', 'Manage User & Schedule')
@section('header_subtitle', $user->clean_name . ' · ' . $user->short_role_label)

@section('content')
<div class="max-w-5xl mx-auto space-y-6 animate-fade-up">
    <!-- User Account Profile Form -->
    <div class="crm-card p-6">
        <div class="flex items-center justify-between pb-4 border-b crm-border mb-5">
            <div class="flex items-center gap-3">
                <x-avatar :user="$user" size="lg" />
                <div>
                    <h2 class="font-display font-bold text-lg"><x-user-name :user="$user" size="sm" /></h2>
                    <span class="crm-badge badge-blue">{{ $user->role?->display_name }}</span>
                </div>
            </div>
            <a href="{{ route('users.index') }}" class="btn-secondary text-xs">Back to Users</a>
        </div>

        <form action="{{ route('users.update', $user->id) }}" method="POST" class="space-y-4">
            @csrf
            @method('PUT')
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="name" class="crm-label">Full Name <span class="text-rose-500">*</span></label>
                    <input type="text" id="name" name="name" value="{{ old('name', $user->name) }}" required class="crm-input">
                </div>
                <div>
                    <label for="email" class="crm-label">Email Address <span class="text-rose-500">*</span></label>
                    <input type="email" id="email" name="email" value="{{ old('email', $user->email) }}" required class="crm-input">
                </div>
                <div>
                    <label for="phone" class="crm-label">Phone Number</label>
                    <input type="text" id="phone" name="phone" value="{{ old('phone', $user->phone) }}" class="crm-input">
                </div>
                <div>
                    <label for="status" class="crm-label">Account Status <span class="text-rose-500">*</span></label>
                    <select id="status" name="status" class="crm-select">
                        <option value="active" {{ old('status', $user->status) === 'active' ? 'selected' : '' }}>Active</option>
                        <option value="inactive" {{ old('status', $user->status) === 'inactive' ? 'selected' : '' }}>Inactive (Deactivated)</option>
                    </select>
                </div>
                <div>
                    <label for="country" class="crm-label">Country <span class="text-rose-500">*</span></label>
                    <input type="text" id="country" name="country" value="{{ old('country', $user->country) }}" required class="crm-input">
                </div>
                <div>
                    <label for="timezone" class="crm-label">IANA Timezone <span class="text-rose-500">*</span></label>
                    <select id="timezone" name="timezone" class="crm-select">
                        @include('partials.timezone-options', ['selected' => old('timezone', $user->timezone)])
                    </select>
                </div>
                <div>
                    <label for="password" class="crm-label">Reset Password (Optional)</label>
                    <div class="relative">
                        <input type="password" id="password" name="password" autocomplete="new-password" placeholder="Leave blank to keep unchanged" class="crm-input !pr-10">
                        <button type="button" data-password-toggle="password" aria-label="Show password" aria-pressed="false" title="Show password"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 transition-colors">
                            <i data-lucide="eye" data-eye-show class="w-4 h-4"></i>
                            <i data-lucide="eye-off" data-eye-hide class="w-4 h-4 hidden"></i>
                        </button>
                    </div>
                </div>
                <div>
                    <label for="password_confirmation" class="crm-label">Confirm New Password</label>
                    <div class="relative">
                        <input type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" placeholder="••••••••" class="crm-input !pr-10">
                        <button type="button" data-password-toggle="password_confirmation" aria-label="Show password" aria-pressed="false" title="Show password"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 transition-colors">
                            <i data-lucide="eye" data-eye-show class="w-4 h-4"></i>
                            <i data-lucide="eye-off" data-eye-hide class="w-4 h-4 hidden"></i>
                        </button>
                    </div>
                </div>
            </div>

            <div class="flex justify-end pt-3 border-t crm-border">
                <button type="submit" class="btn-primary text-xs">Save User Details</button>
            </div>
        </form>
    </div>

    @if($user->hasWorkingSchedule())
        <!-- Weekly Working Schedule (Closer & Meeting Booker) -->
        <div class="crm-card p-6 space-y-5">
            <div>
                <h3 class="font-display font-bold text-base">
                    {{ $user->isBooker() ? 'Meeting Booker' : 'Closer' }} Weekly Working Schedule ({{ $user->timezone }})
                </h3>
                <p class="text-xs mt-0.5" style="color: var(--text-muted);">
                    @if($user->isBooker())
                        Defines shift days, working hours, break windows &amp; holidays tracked in Working Streaks and Booker Activity Schedules.
                    @else
                        Used live by the Booking Availability Engine to compute available Closer slots across timezones &amp; DST.
                    @endif
                </p>
            </div>

            <form action="{{ route('users.schedules', $user->id) }}" method="POST" class="space-y-4">
                @csrf
                @php $dayNames = [0 => 'Sunday', 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday']; @endphp
                <div class="overflow-x-auto rounded-xl border crm-border">
                    <table class="crm-table">
                        <thead>
                            <tr>
                                <th>Working?</th>
                                <th>Day</th>
                                <th>Start Time</th>
                                <th>End Time</th>
                                <th>Break Start</th>
                                <th>Break End</th>
                            </tr>
                        </thead>
                        <tbody>
                            @for($d = 0; $d <= 6; $d++)
                                @php
                                    $sched = $schedules->firstWhere('day_of_week', $d);
                                    $isWorking = $sched ? $sched->is_working_day : ($d >= 1 && $d <= 5);
                                    $start = $sched ? substr($sched->start_time, 0, 5) : '09:00';
                                    $end = $sched ? substr($sched->end_time, 0, 5) : '17:00';
                                    $bStart = $sched ? ($sched->break_start_time ? substr($sched->break_start_time, 0, 5) : '') : '13:00';
                                    $bEnd = $sched ? ($sched->break_end_time ? substr($sched->break_end_time, 0, 5) : '') : '14:00';
                                @endphp
                                <tr>
                                    <td>
                                        <input type="hidden" name="schedules[{{ $d }}][day_of_week]" value="{{ $d }}">
                                        <input type="checkbox" name="schedules[{{ $d }}][is_working_day]" value="1" {{ $isWorking ? 'checked' : '' }} class="rounded text-[#365CF5]">
                                    </td>
                                    <td class="font-semibold">{{ $dayNames[$d] }}</td>
                                    <td><input type="time" name="schedules[{{ $d }}][start_time]" value="{{ $start }}" class="crm-input !w-auto text-xs py-1"></td>
                                    <td><input type="time" name="schedules[{{ $d }}][end_time]" value="{{ $end }}" class="crm-input !w-auto text-xs py-1"></td>
                                    <td><input type="time" name="schedules[{{ $d }}][break_start_time]" value="{{ $bStart }}" class="crm-input !w-auto text-xs py-1"></td>
                                    <td><input type="time" name="schedules[{{ $d }}][break_end_time]" value="{{ $bEnd }}" class="crm-input !w-auto text-xs py-1"></td>
                                </tr>
                            @endfor
                        </tbody>
                    </table>
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="btn-purple text-xs">Save Weekly Schedule</button>
                </div>
            </form>

            <!-- Holidays & Overrides -->
            <div class="pt-5 border-t crm-border space-y-4">
                <div>
                    <h4 class="font-display font-bold text-sm">Holidays & Temporary Overrides</h4>
                    <p class="text-xs" style="color: var(--text-muted);">Mark public holidays, time-off dates, or custom availability windows.</p>
                </div>

                <form action="{{ route('users.overrides.store', $user->id) }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 p-4 rounded-xl crm-subtle border crm-border items-end">
                    @csrf
                    <div>
                        <label class="crm-label">Date</label>
                        <input type="date" name="date" required class="crm-input text-xs py-1.5">
                    </div>
                    <div>
                        <label class="crm-label">Availability</label>
                        <select name="is_available" class="crm-select text-xs py-1.5">
                            <option value="0">Unavailable / Holiday</option>
                            <option value="1">Custom Working Hours</option>
                        </select>
                    </div>
                    <div>
                        <label class="crm-label">Custom Start (Opt.)</label>
                        <input type="time" name="start_time" class="crm-input text-xs py-1.5">
                    </div>
                    <div>
                        <label class="crm-label">Reason</label>
                        <input type="text" name="reason" placeholder="Public holiday / PTO" class="crm-input text-xs py-1.5">
                    </div>
                    <div>
                        <button type="submit" class="btn-primary w-full text-xs py-2">Add Override</button>
                    </div>
                </form>

                @if($overrides->isNotEmpty())
                    <div class="space-y-2">
                        @foreach($overrides as $ov)
                            <div class="flex items-center justify-between p-3 rounded-xl crm-subtle border crm-border text-xs">
                                <div class="flex items-center gap-3">
                                    <span class="font-bold font-mono">{{ \Carbon\Carbon::parse($ov->date)->format('M d, Y') }}</span>
                                    <span class="crm-badge {{ $ov->is_available ? 'badge-emerald' : 'badge-rose' }}">{{ $ov->is_available ? 'Available Override' : 'Holiday / Off' }}</span>
                                    <span style="color: var(--text-muted);">{{ $ov->reason ?: 'No notes' }}</span>
                                </div>
                                <form method="POST" action="{{ route('users.overrides.destroy', [$user->id, $ov->id]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-rose-500 hover:underline font-semibold">Remove</button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
@endsection
