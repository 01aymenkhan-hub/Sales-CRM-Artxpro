@extends('layouts.app')

@section('title', 'Sales Targets')
@section('header_title', 'Target Management')
@section('header_subtitle', 'Weekly, monthly, and custom sales quotas with immutable period history')

@section('content')
<div class="space-y-6 animate-fade-up">
    <!-- Top Action & Filter Bar -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        @if(auth()->user()->isAdmin())
            <form method="GET" action="{{ route('targets.index') }}" class="flex flex-wrap items-center gap-2">
                <select name="scope" onchange="this.form.submit()" class="crm-select !w-auto text-xs py-2">
                    <option value="">All Scopes</option>
                    <option value="individual" {{ request('scope') === 'individual' ? 'selected' : '' }}>Individual</option>
                    <option value="role" {{ request('scope') === 'role' ? 'selected' : '' }}>Role-Wide</option>
                    <option value="team" {{ request('scope') === 'team' ? 'selected' : '' }}>Entire Team</option>
                </select>
                <select name="period" onchange="this.form.submit()" class="crm-select !w-auto text-xs py-2">
                    <option value="">All Periods</option>
                    <option value="weekly" {{ request('period') === 'weekly' ? 'selected' : '' }}>Weekly</option>
                    <option value="monthly" {{ request('period') === 'monthly' ? 'selected' : '' }}>Monthly</option>
                    <option value="custom" {{ request('period') === 'custom' ? 'selected' : '' }}>Custom</option>
                </select>
            </form>
            <button type="button" onclick="window.crmModal.open('create-target-modal')" class="btn-primary text-xs">
                <i data-lucide="plus" class="w-4 h-4"></i> Create New Target
            </button>
        @else
            <div>
                <h2 class="font-display font-bold text-base">Your Active Sales Targets</h2>
                <p class="text-xs" style="color: var(--text-muted);">Live progress evaluated automatically from verified CRM activity.</p>
            </div>
        @endif
    </div>

    <!-- Active Targets Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
        @forelse($targets as $target)
            @php
                $p = $target->progress;
                $fmt = fn($v) => $target->unit === 'currency' ? '$' . number_format($v, 0) : ($target->unit === 'percent' ? number_format($v, 1) . '%' : number_format($v, 0));
            @endphp
            <div class="crm-card crm-card-hover p-5 flex flex-col justify-between {{ $p['is_achieved'] ? 'gam-progress-surface border-emerald-400/50' : '' }}">
                <div>
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="crm-badge {{ $target->scope_type === 'team' ? 'badge-purple' : ($target->scope_type === 'role' ? 'badge-teal' : 'badge-blue') }}">
                                    {{ $target->scope_type === 'individual' ? ($target->user?->clean_name ?? 'Individual') : ($target->scope_type === 'role' ? 'All ' . ucfirst($target->role_name) . 's' : 'Entire Team') }}
                                </span>
                                <span class="crm-badge badge-slate">{{ ucfirst($target->period_type) }}</span>
                            </div>
                            <h3 class="font-display font-bold text-base mt-2 truncate" style="color: var(--text-primary);">{{ $target->title }}</h3>
                            <p class="text-xs mt-0.5" style="color: var(--text-muted);">{{ $target->metricLabel() }}</p>
                        </div>
                        <span class="font-display font-extrabold text-xl {{ $p['is_achieved'] ? 'text-emerald-500' : ($p['is_missed'] ? 'text-rose-500' : 'gam-accent-text') }}">
                            {{ $p['percentage'] }}%
                        </span>
                    </div>

                    <!-- Animated Progress Bar with Luminous Endpoint in Gamification -->
                    <div class="mt-4">
                        <div class="gam-bar-track !h-2.5">
                            <div class="gam-bar-fill {{ $p['is_missed'] ? '!bg-rose-500' : '' }}"
                                 data-progress-width="{{ $p['capped_percentage'] }}%"></div>
                        </div>
                        <div class="grid grid-cols-1 min-[420px]:grid-cols-3 gap-2 mt-3 text-center p-2.5 rounded-xl crm-subtle border crm-border">
                            <div>
                                <div class="text-[10px] uppercase font-bold" style="color: var(--text-muted);">Current</div>
                                <div class="font-display font-bold text-sm mt-0.5">{{ $fmt($p['current']) }}</div>
                            </div>
                            <div class="border-y min-[420px]:border-y-0 min-[420px]:border-x crm-border py-2 min-[420px]:py-0">
                                <div class="text-[10px] uppercase font-bold" style="color: var(--text-muted);">Target</div>
                                <div class="font-display font-bold text-sm mt-0.5">{{ $fmt($p['target']) }}</div>
                            </div>
                            <div>
                                <div class="text-[10px] uppercase font-bold" style="color: var(--text-muted);">Remaining</div>
                                <div class="font-display font-bold text-sm mt-0.5 {{ $p['remaining'] == 0 ? 'text-emerald-500' : '' }}">{{ $fmt($p['remaining']) }}</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-4 pt-3.5 border-t crm-border flex items-center justify-between text-xs">
                    <span style="color: var(--text-muted);">
                        <i data-lucide="calendar" class="w-3.5 h-3.5 inline mr-1"></i>
                        {{ $target->period_start->format('M d') }} – {{ $target->period_end->format('M d, Y') }}
                    </span>

                    @if(auth()->user()->isAdmin())
                        <div class="flex items-center gap-1.5">
                            <button type="button"
                                    onclick="openEditTargetModal({{ $target->id }}, @js($target->title), {{ $target->target_value }}, '{{ $target->period_end->toDateString() }}', '{{ $target->status }}')"
                                    class="p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 text-[#365CF5]" title="Edit Target (Snapshots History)">
                                <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                            </button>
                            <form method="POST" action="{{ route('targets.archive', $target->id) }}" onsubmit="return confirm('Close this target and record final achievement snapshot?')">
                                @csrf
                                <button type="submit" class="p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 text-amber-500" title="Close & Archive Period">
                                    <i data-lucide="archive" class="w-3.5 h-3.5"></i>
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
            </div>
        @empty
            <div class="crm-card p-12 text-center md:col-span-2 xl:col-span-3">
                <i data-lucide="target" class="w-12 h-12 mx-auto text-slate-300 dark:text-slate-600 mb-3"></i>
                <h3 class="font-display font-bold text-base">No Active Targets Yet</h3>
                <p class="text-sm mt-1" style="color: var(--text-muted);">Targets measure verified leads, bookings, demos, proposals, deals won, and approved revenue.</p>
                @if(auth()->user()->isAdmin())
                    <button type="button" onclick="window.crmModal.open('create-target-modal')" class="btn-primary text-xs mt-4">Create First Target</button>
                @endif
            </div>
        @endforelse
    </div>

    <!-- Completed & Archived Target History -->
    @if($archivedTargets->isNotEmpty())
        <div class="crm-card overflow-hidden">
            <div class="p-4 border-b crm-border flex items-center justify-between">
                <h2 class="font-display font-bold text-sm">Target History & Closed Periods</h2>
                <span class="text-xs" style="color: var(--text-muted);">Historical snapshots are preserved immutably</span>
            </div>
            <div class="overflow-x-auto">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Target</th>
                            <th>Scope</th>
                            <th>Metric</th>
                            <th>Period</th>
                            <th>Snapshot Achievement</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($archivedTargets as $arch)
                            @php
                                $latestSnap = $arch->histories->first();
                                $pct = $latestSnap ? $latestSnap->completion_percentage : $arch->progress['percentage'];
                                $achVal = $latestSnap ? $latestSnap->achieved_value_snapshot : $arch->progress['current'];
                                $tgtVal = $latestSnap ? $latestSnap->target_value_snapshot : $arch->progress['target'];
                            @endphp
                            <tr>
                                <td class="font-semibold">{{ $arch->title }}</td>
                                <td>@if($arch->scope_type === 'individual')<x-user-name :user="$arch->user" size="xs" fallback="Individual" />@else {{ ucfirst($arch->scope_type) }} @endif</td>
                                <td>{{ $arch->metricLabel() }}</td>
                                <td class="text-xs" style="color: var(--text-muted);">{{ $arch->period_start->format('M d, Y') }} – {{ $arch->period_end->format('M d, Y') }}</td>
                                <td class="font-semibold">{{ $achVal }} / {{ $tgtVal }} ({{ $pct }}%)</td>
                                <td><span class="crm-badge {{ $arch->status === 'completed' ? 'badge-emerald' : 'badge-slate' }}">{{ ucfirst($arch->status) }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>

@if(auth()->user()->isAdmin())
<!-- Create Target Modal -->
<div id="create-target-modal" data-crm-modal class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
    <div class="crm-card w-full max-w-xl p-6 max-h-[90vh] overflow-y-auto animate-fade-up">
        <div class="flex items-center justify-between pb-4 border-b crm-border">
            <h3 class="font-display font-bold text-lg">Create Sales Target</h3>
            <button type="button" onclick="window.crmModal.close('create-target-modal')" class="p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>

        <form method="POST" action="{{ route('targets.store') }}" class="space-y-4 mt-4">
            @csrf
            <div>
                <label class="crm-label">Target Title</label>
                <input type="text" name="title" required placeholder="e.g., November Monthly Revenue Quota" class="crm-input">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="crm-label">Target Scope</label>
                    <select name="scope_type" id="target-scope-select" onchange="toggleTargetScopeFields()" class="crm-select" required>
                        <option value="individual">Individual User</option>
                        <option value="role">Role (All Bookers / All Closers)</option>
                        <option value="team">Entire Sales Team</option>
                    </select>
                </div>

                <div id="scope-user-field">
                    <label class="crm-label">Select Team Member</label>
                    <select name="user_id" class="crm-select">
                        <option value="">Choose User...</option>
                        @foreach($users as $u)
                            <option value="{{ $u->id }}">{{ $u->clean_name }} · {{ $u->short_role_label }}</option>
                        @endforeach
                    </select>
                </div>

                <div id="scope-role-field" class="hidden">
                    <label class="crm-label">Select Role</label>
                    <select name="role_name" class="crm-select">
                        <option value="booker">Meeting Bookers</option>
                        <option value="closer">Closers</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="crm-label">Performance Metric</label>
                    <select name="metric" class="crm-select" required>
                        <optgroup label="Booker Metrics">
                            @foreach($metrics as $mKey => $mInfo)
                                @if($mInfo['role'] === 'booker')
                                    <option value="{{ $mKey }}">{{ $mInfo['label'] }}</option>
                                @endif
                            @endforeach
                        </optgroup>
                        <optgroup label="Closer Metrics">
                            @foreach($metrics as $mKey => $mInfo)
                                @if($mInfo['role'] === 'closer')
                                    <option value="{{ $mKey }}">{{ $mInfo['label'] }}</option>
                                @endif
                            @endforeach
                        </optgroup>
                    </select>
                </div>
                <div>
                    <label class="crm-label">Target Value</label>
                    <input type="number" step="0.01" min="0.01" name="target_value" required placeholder="e.g., 25 or 50000" class="crm-input">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="crm-label">Period Type</label>
                    <select name="period_type" id="period-type-select" onchange="prefillPeriodDates()" class="crm-select" required>
                        <option value="daily">Daily</option>
                        <option value="weekly">Weekly</option>
                        <option value="monthly" selected>Monthly</option>
                        <option value="custom">Custom</option>
                    </select>
                </div>
                <div>
                    <label class="crm-label">Start Date</label>
                    <input type="date" name="period_start" id="target-start-date" value="{{ now()->startOfMonth()->toDateString() }}" required class="crm-input">
                </div>
                <div>
                    <label class="crm-label">End Date</label>
                    <input type="date" name="period_end" id="target-end-date" value="{{ now()->endOfMonth()->toDateString() }}" required class="crm-input">
                </div>
            </div>

            <div>
                <label class="crm-label">Notes (Optional)</label>
                <textarea name="notes" rows="2" class="crm-input" placeholder="Bonus details or coaching focus..."></textarea>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t crm-border">
                <button type="button" onclick="window.crmModal.close('create-target-modal')" class="btn-secondary">Cancel</button>
                <button type="submit" class="btn-primary">Create Target</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Target Modal -->
<div id="edit-target-modal" data-crm-modal class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
    <div class="crm-card w-full max-w-md p-6 animate-fade-up">
        <div class="flex items-center justify-between pb-4 border-b crm-border">
            <h3 class="font-display font-bold text-base">Edit Target (Preserves History)</h3>
            <button type="button" onclick="window.crmModal.close('edit-target-modal')" class="p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
        <form id="edit-target-form" method="POST" class="space-y-4 mt-4">
            @csrf
            @method('PUT')
            <div>
                <label class="crm-label">Title</label>
                <input type="text" name="title" id="edit-target-title" required class="crm-input">
            </div>
            <div>
                <label class="crm-label">Target Value</label>
                <input type="number" step="0.01" min="0.01" name="target_value" id="edit-target-value" required class="crm-input">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="crm-label">End Date</label>
                    <input type="date" name="period_end" id="edit-target-end" required class="crm-input">
                </div>
                <div>
                    <label class="crm-label">Status</label>
                    <select name="status" id="edit-target-status" class="crm-select">
                        <option value="active">Active</option>
                        <option value="completed">Completed</option>
                        <option value="archived">Archived</option>
                    </select>
                </div>
            </div>
            <p class="text-[11px] p-2.5 rounded-lg bg-amber-50 dark:bg-amber-950/30 text-amber-800 dark:text-amber-200">
                A snapshot of the current target value and progress will automatically be saved to Target History before saving changes.
            </p>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="window.crmModal.close('edit-target-modal')" class="btn-secondary">Cancel</button>
                <button type="submit" class="btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
function toggleTargetScopeFields() {
    const val = document.getElementById('target-scope-select')?.value;
    document.getElementById('scope-user-field')?.classList.toggle('hidden', val !== 'individual');
    document.getElementById('scope-role-field')?.classList.toggle('hidden', val !== 'role');
}
function prefillPeriodDates() {
    const type = document.getElementById('period-type-select')?.value;
    const startEl = document.getElementById('target-start-date');
    const endEl = document.getElementById('target-end-date');
    if (type === 'weekly') {
        startEl.value = "{{ now()->startOfWeek()->toDateString() }}";
        endEl.value = "{{ now()->endOfWeek()->toDateString() }}";
    } else if (type === 'monthly') {
        startEl.value = "{{ now()->startOfMonth()->toDateString() }}";
        endEl.value = "{{ now()->endOfMonth()->toDateString() }}";
    }
}
function openEditTargetModal(id, title, value, endDate, status) {
    document.getElementById('edit-target-form').action = `/targets/${id}`;
    document.getElementById('edit-target-title').value = title;
    document.getElementById('edit-target-value').value = value;
    document.getElementById('edit-target-end').value = endDate;
    document.getElementById('edit-target-status').value = status;
    window.crmModal.open('edit-target-modal');
}
</script>
@endpush
