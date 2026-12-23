@extends('layouts.app')

@section('title', 'User Management')
@section('header_title', 'Team & User Management')
@section('header_subtitle', 'Manage Meeting Bookers, Closers, timezones, active status & working schedules')

@section('content')
<div class="space-y-6 animate-fade-up">
    <!-- Filter & Add User Bar -->
    <div class="crm-card p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <form method="GET" action="{{ route('users.index') }}" class="flex flex-wrap items-center gap-2.5 flex-1">
            <div class="relative w-full sm:w-auto sm:flex-1 sm:min-w-[200px]">
                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"><i data-lucide="search" class="w-4 h-4"></i></span>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Search name, email, or phone..." class="crm-input !pl-9 text-xs py-2">
            </div>
            <select name="role" class="crm-select !w-auto text-xs py-2">
                <option value="">All Roles</option>
                @foreach($roles as $r)
                    <option value="{{ $r->name }}" {{ request('role') === $r->name ? 'selected' : '' }}>{{ $r->display_name }}</option>
                @endforeach
            </select>
            <select name="status" class="crm-select !w-auto text-xs py-2">
                <option value="">All Status</option>
                <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active</option>
                <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Inactive</option>
            </select>
            <button type="submit" class="btn-primary text-xs py-2">Filter</button>
            @if(request()->anyFilled(['search', 'role', 'status']))
                <a href="{{ route('users.index') }}" class="btn-secondary text-xs py-2">Reset</a>
            @endif
        </form>

        <a href="{{ route('users.create') }}" class="btn-primary text-xs py-2">
            <i data-lucide="user-plus" class="w-4 h-4"></i> Create Team Account
        </a>
    </div>

    <!-- Users Table -->
    <div class="crm-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Team Member</th>
                        <th>Role</th>
                        <th>Location & Timezone</th>
                        <th>Status</th>
                        <th>Last Login</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody data-mobile-load-more="4">
                    @forelse($users as $u)
                        @php
                            $rMeta = \App\Models\User::roleBadgeMeta($u->role?->name, $u->name);
                        @endphp
                        <tr>
                            <td>
                                <div class="flex items-center gap-3">
                                    <x-avatar :user="$u" size="sm" />
                                    <div>
                                        <div class="font-display font-bold text-sm"><x-user-name :user="$u" size="xs" :show-role="false" /></div>
                                        <div class="text-xs" style="color: var(--text-muted);">{{ $u->email }} {{ $u->phone ? '· ' . $u->phone : '' }}</div>
                                    </div>
                                </div>
                            </td>
                            <td><span class="crm-role-pill {{ $rMeta['pill_class'] }}">{{ $rMeta['label'] }}</span></td>
                            <td class="text-xs">
                                <div class="font-medium">{{ $u->country ?? 'Global' }}</div>
                                <div class="text-[11px]" style="color: var(--text-muted);">{{ $u->timezone ?? 'UTC' }}</div>
                            </td>
                            <td>
                                <span class="crm-badge {{ $u->status === 'active' ? 'badge-emerald' : 'badge-rose' }}">{{ ucfirst($u->status) }}</span>
                            </td>
                            <td class="text-xs" style="color: var(--text-muted);">{{ $u->last_login_at ? $u->last_login_at->diffForHumans() : 'Never' }}</td>
                            <td class="text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="{{ route('performance.index', ['user_id' => $u->id]) }}" class="btn-secondary text-xs py-1 px-2.5" title="View Performance">
                                        <i data-lucide="activity" class="w-3.5 h-3.5 text-[#365CF5]"></i>
                                    </a>
                                    <a href="{{ route('users.edit', $u->id) }}" class="btn-secondary text-xs py-1 px-3">
                                        {{ $u->hasWorkingSchedule() ? 'Edit & Schedule' : 'Edit' }}
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center py-10 text-sm" style="color: var(--text-muted);">No users found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($users->hasPages())
            <div class="p-4 border-t crm-border">{{ $users->links() }}</div>
        @endif
    </div>
</div>
@endsection
