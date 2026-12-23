@php
    $activeTheme = auth()->check() ? auth()->user()->effectiveTheme() : session('theme', 'light');
    if (!in_array($activeTheme, ['light', 'dark', 'gamification'], true)) {
        $activeTheme = 'light';
    }
    $isDarkSurface = in_array($activeTheme, ['dark', 'gamification'], true);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $activeTheme }}" class="{{ $isDarkSurface ? 'dark' : '' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    @php
        $brandName = \App\Models\SystemSetting::get('company_name', config('app.name', 'Sales CRM'));
    @endphp
    <title>{{ $brandName }} — @yield('title', 'Revenue & Performance Platform')</title>

    <!-- Fonts: Plus Jakarta Sans + Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">

    <!-- Zero-Flash 3-Theme Initialization (Light | Dark | Gamification) -->
    <script>
        (function() {
            const savedTheme = "{{ $activeTheme }}";
            const resolved = ['light', 'dark', 'gamification'].includes(savedTheme) ? savedTheme : 'light';
            document.documentElement.setAttribute('data-theme', resolved);
            if (resolved === 'dark' || resolved === 'gamification') {
                document.documentElement.classList.add('dark');
            } else {
                document.documentElement.classList.remove('dark');
            }
        })();
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen antialiased selection:bg-[#365CF5]/20 selection:text-[#365CF5]">
    <div class="flex h-screen h-dvh overflow-hidden">
        <!-- Mobile Sidebar Backdrop -->
        <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs z-40 hidden lg:hidden transition-opacity"></div>

        <!-- Deep Navy Enterprise SaaS Sidebar -->
        <aside id="crm-sidebar"
               class="fixed inset-y-0 right-0 z-50 w-[84vw] max-w-[276px] sm:w-[268px] flex-shrink-0 flex flex-col text-slate-200 transform translate-x-full lg:right-auto lg:left-0 lg:translate-x-0 lg:static transition-transform duration-200 ease-out border-l lg:border-l-0 lg:border-r border-white/10"
               style="background: linear-gradient(180deg, #0F1A38 0%, #13224A 60%, #0D1630 100%);">

            <!-- Brand Header -->
            <div class="h-16 flex items-center justify-between px-4 border-b border-white/10 flex-shrink-0">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-3 group min-w-0">
                    <div id="crm-sidebar-brand-mark" class="w-9 h-9 rounded-xl bg-gradient-to-br from-[#365CF5] via-[#5B6CFA] to-[#7C5CFC] flex items-center justify-center text-white shadow-lg shadow-blue-600/30 flex-shrink-0 group-hover:scale-105 transition-transform">
                        <i data-lucide="layers" class="w-5 h-5"></i>
                    </div>
                    <div class="min-w-0">
                        <span class="font-display font-extrabold text-[15px] tracking-tight text-white block truncate">{{ $brandName }}</span>
                        <span id="crm-sidebar-role-tag" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7CA0FF] truncate">
                            {{ auth()->user()->role?->display_name ?? 'Workspace' }}
                        </span>
                    </div>
                </a>
                <button type="button" id="mobile-sidebar-close" class="lg:hidden p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-white/10">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            @php
                $sidebarUser = auth()->user();
                $sidebarScore = ($sidebarUser->isBooker() || $sidebarUser->isCloser())
                    ? app(\App\Services\GamificationService::class)->computeTotalScore($sidebarUser)
                    : (int) \App\Models\GamificationEvent::sum('points');
                $sidebarProfileTitle = $sidebarUser->activeProfileTitle()
                    ?: ($sidebarUser->levelUnlocks()->where('is_currently_active', true)->orderByDesc('threshold_snapshot')->value('level_name_snapshot'))
                    ?: ($sidebarUser->isAdmin() ? 'Sales Head' : 'Starter');
            @endphp

            <!-- Independently Scrollable Navigation Links -->
            <nav class="flex-1 overflow-y-auto px-3 py-3 space-y-1.5" aria-label="Main Navigation">
                <!-- Overview -->
                <a href="{{ route('dashboard') }}" class="sidebar-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="layout-dashboard" class="w-4 h-4"></i></span>
                    <span class="truncate">Dashboard</span>
                </a>

                <a href="{{ route('performance.index') }}" class="sidebar-link {{ request()->routeIs('performance.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="activity" class="w-4 h-4"></i></span>
                    <span class="truncate">My Performance</span>
                </a>

                <!-- Performance & Culture -->
                <div class="sidebar-section-label pt-3 pb-1 px-2 text-[10px] font-bold uppercase tracking-widest text-slate-400/80">Performance &amp; Hub</div>

                <a href="{{ route('leaderboard.index') }}" class="sidebar-link {{ request()->routeIs('leaderboard.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="trophy" class="w-4 h-4 text-amber-400"></i></span>
                    <span class="truncate">Leaderboard</span>
                </a>

                <a href="{{ route('targets.index') }}" class="sidebar-link {{ request()->routeIs('targets.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="target" class="w-4 h-4 text-teal-400"></i></span>
                    <span class="truncate">Targets</span>
                </a>

                <a href="{{ route('achievements.index') }}" class="sidebar-link {{ request()->routeIs('achievements.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="award" class="w-4 h-4 text-amber-400"></i></span>
                    <span class="truncate">Achievements</span>
                </a>

                <a href="{{ route('gamification.history') }}" class="sidebar-link {{ request()->routeIs('gamification.history') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="flame" class="w-4 h-4 text-amber-400"></i></span>
                    <span class="truncate">Missions &amp; History</span>
                </a>

                <a href="{{ route('team_hub.index') }}" class="sidebar-link {{ request()->routeIs('team_hub.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="sparkles" class="w-4 h-4 text-sky-400"></i></span>
                    <span class="truncate">Team Hub</span>
                </a>

                <!-- Leads & Prospecting -->
                <div class="sidebar-section-label pt-3 pb-1 px-2 text-[10px] font-bold uppercase tracking-widest text-slate-400/80">Leads &amp; Outreach</div>

                <a href="{{ route('leads.index') }}" class="sidebar-link {{ request()->routeIs('leads.index', 'leads.show', 'leads.edit') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="users" class="w-4 h-4"></i></span>
                    <span class="truncate">Leads &amp; Prospects</span>
                </a>

                @if(!$sidebarUser->isCloser())
                <a href="{{ route('calling_board.index') }}" class="sidebar-link {{ request()->routeIs('calling_board.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="phone-call" class="w-4 h-4 text-emerald-400"></i></span>
                    <span class="truncate">Calling Board</span>
                </a>

                <a href="{{ route('leads.create') }}" class="sidebar-link {{ request()->routeIs('leads.create') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="user-plus" class="w-4 h-4"></i></span>
                    <span class="truncate">Add New Lead</span>
                </a>

                <a href="{{ route('leads.import') }}" class="sidebar-link {{ request()->routeIs('leads.import*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="file-spreadsheet" class="w-4 h-4 text-emerald-400"></i></span>
                    <span class="truncate">Import (CSV / Excel)</span>
                </a>
                @endif

                <!-- Meetings & Calendar -->
                <div class="sidebar-section-label pt-3 pb-1 px-2 text-[10px] font-bold uppercase tracking-widest text-slate-400/80">Meetings &amp; Schedule</div>

                <a href="{{ route('calendar.index') }}" class="sidebar-link {{ request()->routeIs('calendar.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="calendar-days" class="w-4 h-4"></i></span>
                    <span class="truncate">Calendar</span>
                </a>

                <a href="{{ route('meetings.index') }}" class="sidebar-link {{ request()->routeIs('meetings.index', 'meetings.show', 'meetings.followup.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="video" class="w-4 h-4"></i></span>
                    <span class="truncate">Meetings</span>
                </a>

                @php
                    $sidebarQualCount = 0;
                    $sidebarQualUrgent = false;
                    if ($sidebarUser->isAdmin()) {
                        $sidebarQualCount = \App\Models\Meeting::where('qualification_status', \App\Models\Meeting::QUALIFICATION_DISQUALIFICATION_PENDING)->count();
                        $sidebarQualUrgent = $sidebarQualCount > 0;
                    } elseif ($sidebarUser->isCloser()) {
                        $sidebarQualCount = \App\Models\Meeting::where('closer_id', $sidebarUser->id)
                            ->where('status', 'confirmed')
                            ->where('qualification_status', \App\Models\Meeting::QUALIFICATION_PENDING_REVIEW)
                            ->count();
                    } elseif ($sidebarUser->isBooker()) {
                        $sidebarQualCount = \App\Models\Meeting::where('booked_by_id', $sidebarUser->id)
                            ->where('qualification_status', \App\Models\Meeting::QUALIFICATION_DISQUALIFICATION_PENDING)
                            ->count();
                        $sidebarQualUrgent = $sidebarQualCount > 0;
                    }
                @endphp
                <a href="{{ route('meetings.qualifications.index') }}" class="sidebar-link justify-between {{ request()->routeIs('meetings.qualifications.*') ? 'active' : '' }}">
                    <span class="inline-flex items-center gap-2.5 min-w-0">
                        <span class="sidebar-icon-tile"><i data-lucide="shield-check" class="w-4 h-4 {{ $sidebarQualUrgent ? 'text-rose-400' : 'text-emerald-400' }}"></i></span>
                        <span class="truncate">{{ $sidebarUser->isBooker() ? 'Booking Status' : 'Qualification Review' }}</span>
                    </span>
                    @if($sidebarQualCount > 0)
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] font-extrabold {{ $sidebarQualUrgent ? 'bg-rose-500 text-white animate-pulse' : 'bg-amber-400 text-slate-950' }}">
                            {{ $sidebarQualCount }}
                        </span>
                    @endif
                </a>

                @if(!$sidebarUser->isCloser())
                <a href="{{ route('meetings.create') }}" class="sidebar-link {{ request()->routeIs('meetings.create') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="calendar-plus" class="w-4 h-4"></i></span>
                    <span class="truncate">Book First Meeting</span>
                </a>
                @endif

                <a href="{{ route('rescheduling.index') }}" class="sidebar-link {{ request()->routeIs('rescheduling.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="clock" class="w-4 h-4"></i></span>
                    <span class="truncate">Rescheduling</span>
                </a>

                <!-- Sales Pipeline & Deals -->
                @if($sidebarUser->isAdmin() || $sidebarUser->isCloser())
                <div class="sidebar-section-label pt-3 pb-1 px-2 text-[10px] font-bold uppercase tracking-widest text-slate-400/80">Pipeline &amp; Deals</div>

                <a href="{{ route('pipeline.index') }}" class="sidebar-link {{ request()->routeIs('pipeline.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="kanban" class="w-4 h-4"></i></span>
                    <span class="truncate">Sales Pipeline</span>
                </a>

                <a href="{{ route('deals.index') }}" class="sidebar-link {{ request()->routeIs('deals.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="badge-dollar-sign" class="w-4 h-4 text-emerald-400"></i></span>
                    <span class="truncate">Deal Closures</span>
                </a>
                @endif

                <!-- Registries -->
                <div class="sidebar-section-label pt-3 pb-1 px-2 text-[10px] font-bold uppercase tracking-widest text-slate-400/80">Compliance Registries</div>

                <a href="{{ route('dnc.index') }}" class="sidebar-link {{ request()->routeIs('dnc.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="shield-ban" class="w-4 h-4 text-rose-400"></i></span>
                    <span class="truncate">DNC Registry</span>
                </a>

                <a href="{{ route('already_clients.index') }}" class="sidebar-link {{ request()->routeIs('already_clients.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="check-circle-2" class="w-4 h-4 text-teal-400"></i></span>
                    <span class="truncate">Already Clients</span>
                </a>

                <!-- Analytics & Tools -->
                <div class="sidebar-section-label pt-3 pb-1 px-2 text-[10px] font-bold uppercase tracking-widest text-slate-400/80">Analytics &amp; Apps</div>

                <a href="{{ route('reports.index') }}" class="sidebar-link {{ request()->routeIs('reports.index', 'reports.print') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="bar-chart-3" class="w-4 h-4"></i></span>
                    <span class="truncate">Reports &amp; Exports</span>
                </a>

                <a href="{{ route('reports.periodic') }}" class="sidebar-link {{ request()->routeIs('reports.periodic*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="file-bar-chart-2" class="w-4 h-4 text-teal-400"></i></span>
                    <span class="truncate">Periodic Reports</span>
                </a>

                <a href="{{ route('integrations.index') }}" class="sidebar-link {{ request()->routeIs('integrations.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="plug-zap" class="w-4 h-4"></i></span>
                    <span class="truncate">Integrations</span>
                </a>

                <a href="{{ route('notifications.settings') }}" class="sidebar-link {{ request()->routeIs('notifications.settings') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="bell-ring" class="w-4 h-4 text-indigo-400"></i></span>
                    <span class="truncate">Notification Settings</span>
                </a>

                <!-- Admin Controls -->
                @if($sidebarUser->isAdmin())
                <div class="sidebar-section-label pt-3 pb-1 px-2 text-[10px] font-bold uppercase tracking-widest text-slate-400/80">Administration</div>

                <a href="{{ route('users.index') }}" class="sidebar-link {{ request()->routeIs('users.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="users-round" class="w-4 h-4"></i></span>
                    <span class="truncate">User Management</span>
                </a>

                <a href="{{ route('settings.index') }}" class="sidebar-link {{ request()->routeIs('settings.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="settings" class="w-4 h-4"></i></span>
                    <span class="truncate">System Settings</span>
                </a>

                <a href="{{ route('gamification.settings') }}" class="sidebar-link {{ request()->routeIs('gamification.settings*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="trophy" class="w-4 h-4 text-amber-400"></i></span>
                    <span class="truncate">Gamification Settings</span>
                </a>

                <a href="{{ route('audit_logs.index') }}" class="sidebar-link {{ request()->routeIs('audit_logs.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="scroll-text" class="w-4 h-4"></i></span>
                    <span class="truncate">Activity &amp; Audit Logs</span>
                </a>
                @endif
            </nav>

            <!-- Compact User Profile, Mobile Quick Controls & Level Footer Card -->
            <div class="p-3 border-t border-white/10 bg-black/20 flex-shrink-0 space-y-2.5">
                <!-- Mobile/Tablet Drawer Quick Controls (keeps top header clean on small viewports) -->
                <div class="lg:hidden space-y-2 pb-2.5 border-b border-white/10">
                    <div class="flex items-center justify-between gap-2">
                        <a href="{{ route('gamification.history') }}"
                           class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-white/10 text-white border border-white/10 hover:bg-white/15 transition">
                            <span class="w-2 h-2 rounded-full gam-score-dot"></span>
                            <span>{{ number_format($sidebarScore) }} pts</span>
                        </a>
                        @if(!auth()->user()->isCloser())
                            <a href="{{ route('meetings.create') }}"
                               class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-[#365CF5] text-white shadow-sm hover:opacity-95 transition">
                                <i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i>
                                <span>Book Meeting</span>
                            </a>
                        @else
                            <a href="{{ route('deals.create') }}"
                               class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-[#7C5CFC] text-white shadow-sm hover:opacity-95 transition">
                                <i data-lucide="badge-dollar-sign" class="w-3.5 h-3.5"></i>
                                <span>Submit Deal</span>
                            </a>
                        @endif
                    </div>

                    <div role="group"
                         aria-label="Mobile Theme Selection"
                         class="sm:hidden grid grid-cols-3 gap-1 p-1 rounded-xl bg-black/25 border border-white/10">
                        <button type="button"
                                data-theme-select="light"
                                data-theme-url="{{ route('theme.toggle') }}"
                                aria-pressed="{{ $activeTheme === 'light' ? 'true' : 'false' }}"
                                class="theme-pill-btn py-1.5 px-2 rounded-lg inline-flex items-center justify-center gap-1 text-[11px] font-semibold transition-all cursor-pointer">
                            <i data-lucide="sun" class="w-3.5 h-3.5 text-amber-400"></i>
                            <span>Light</span>
                        </button>
                        <button type="button"
                                data-theme-select="dark"
                                data-theme-url="{{ route('theme.toggle') }}"
                                aria-pressed="{{ $activeTheme === 'dark' ? 'true' : 'false' }}"
                                class="theme-pill-btn py-1.5 px-2 rounded-lg inline-flex items-center justify-center gap-1 text-[11px] font-semibold transition-all cursor-pointer">
                            <i data-lucide="moon" class="w-3.5 h-3.5 text-indigo-300"></i>
                            <span>Dark</span>
                        </button>
                        <button type="button"
                                data-theme-select="gamification"
                                data-theme-url="{{ route('theme.toggle') }}"
                                aria-pressed="{{ $activeTheme === 'gamification' ? 'true' : 'false' }}"
                                class="theme-pill-btn py-1.5 px-2 rounded-lg inline-flex items-center justify-center gap-1 text-[11px] font-semibold transition-all cursor-pointer">
                            <i data-lucide="trophy" class="w-3.5 h-3.5 text-amber-400"></i>
                            <span>Game</span>
                        </button>
                    </div>
                </div>

                <a id="crm-sidebar-footer-card" href="{{ route('profile') }}" class="flex items-center gap-2.5 p-2 rounded-xl hover:bg-white/10 transition-colors">
                    <x-avatar :user="$sidebarUser" size="md" />
                    <div class="min-w-0 flex-1">
                        <div class="text-[12.5px] font-bold text-white truncate leading-tight"><x-user-name :user="$sidebarUser" :on-dark="true" size="xs" name-class="text-[12.5px] font-bold text-white" /></div>
                        <div class="flex items-center gap-1.5 mt-0.5 min-w-0">
                            <span class="inline-flex items-center gap-1 text-[10px] font-bold text-amber-300 truncate">
                                <i data-lucide="crown" class="w-2.5 h-2.5 flex-shrink-0"></i> {{ $sidebarProfileTitle }}
                            </span>
                            @if(!$sidebarUser->isAdmin())
                                <span class="text-[10px] font-bold gam-sidebar-score-text flex-shrink-0">· {{ number_format($sidebarScore) }} pts</span>
                            @endif
                        </div>
                    </div>
                    <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 flex-shrink-0"></i>
                </a>
            </div>
        </aside>

        <!-- Main Workspace Column -->
        <div class="flex-1 flex flex-col min-w-0 overflow-hidden">
            <!-- Frosted Top Navigation Bar -->
            <header id="crm-topbar" class="h-14 sm:h-16 flex items-center justify-between gap-2 sm:gap-4 px-3 sm:px-6 border-b crm-border flex-shrink-0 backdrop-blur-md z-20"
                    style="background-color: var(--bg-header);">
                <!-- Left: Compact Logo on Mobile/Tablet; Page Title on Desktop -->
                <div class="flex items-center gap-2.5 sm:gap-3 flex-1 min-w-0">
                    <a href="{{ route('dashboard') }}" class="lg:hidden flex items-center gap-2.5 min-w-0">
                        <span class="w-8 h-8 rounded-xl bg-gradient-to-br from-[#365CF5] via-[#2748D6] to-[#13B8A6] flex items-center justify-center text-white shadow-sm shadow-blue-600/30 flex-shrink-0">
                            <i data-lucide="layers" class="w-4 h-4"></i>
                        </span>
                        <span class="min-w-0">
                            <span class="block font-display font-extrabold text-sm tracking-tight leading-tight truncate" style="color: var(--text-primary);">{{ $brandName }}</span>
                            <span class="block text-[10px] font-semibold uppercase tracking-wider leading-tight truncate" style="color: var(--text-muted);">{{ auth()->user()->short_role_label }}</span>
                        </span>
                    </a>
                    <div class="hidden lg:block min-w-0 flex-1">
                        <h1 class="font-display font-bold text-sm sm:text-base lg:text-lg tracking-tight truncate" style="color: var(--text-primary);">
                            @yield('header_title', 'Sales CRM')
                        </h1>
                        @hasSection('header_subtitle')
                            <p class="text-xs truncate" style="color: var(--text-muted);">@yield('header_subtitle')</p>
                        @endif
                    </div>
                </div>

                <!-- Header Actions (Mobile: Bell + Sign Out + Right Toggle; Desktop: full toolbar) -->
                <div class="flex items-center gap-1.5 sm:gap-2.5 flex-shrink-0">
                    <!-- Compact Live Score Pill -->
                    <a href="{{ route('gamification.history') }}"
                       class="hidden lg:inline-flex items-center gap-2 px-3 py-1.5 rounded-full text-xs font-bold transition hover:opacity-90 gam-header-score-pill whitespace-nowrap"
                       title="{{ $sidebarUser->isAdmin() ? 'Team Gamification Score & History' : 'My Gamification Score & Missions' }}">
                        <span class="w-2 h-2 rounded-full gam-score-dot"></span>
                        <span class="font-display font-extrabold">{{ number_format($sidebarScore) }}</span>
                        <span class="text-[10px] font-semibold opacity-75">pts</span>
                    </a>

                    <!-- Quick Action Button (Desktop Only; Mobile/Tablet use Dashboard Hero & Drawer) -->
                    @if(!auth()->user()->isCloser())
                        <a href="{{ route('meetings.create') }}" class="hidden lg:inline-flex btn-primary text-xs py-2 px-3 whitespace-nowrap">
                            <i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i>
                            <span>Book Meeting</span>
                        </a>
                    @else
                        <a href="{{ route('deals.create') }}" class="hidden lg:inline-flex btn-purple gam-cta-primary text-xs py-2 px-3 whitespace-nowrap">
                            <i data-lucide="badge-dollar-sign" class="w-3.5 h-3.5"></i>
                            <span>Submit Deal</span>
                        </a>
                    @endif

                    <!-- 3-Theme Switcher (Desktop header; Mobile/Tablet use Sidebar Drawer) -->
                    <div id="crm-theme-switcher"
                         role="group"
                         aria-label="Theme Selection"
                         class="hidden lg:inline-flex items-center p-0.5 rounded-xl border crm-border crm-subtle gap-0.5">
                        <button type="button"
                                data-theme-select="light"
                                data-theme-url="{{ route('theme.toggle') }}"
                                aria-pressed="{{ $activeTheme === 'light' ? 'true' : 'false' }}"
                                title="Light Theme"
                                aria-label="Light Theme"
                                class="theme-pill-btn p-1.5 sm:px-2 sm:py-1.5 rounded-lg inline-flex items-center gap-1 text-[11px] font-semibold transition-all cursor-pointer">
                            <i data-lucide="sun" class="w-3.5 h-3.5 text-amber-500"></i>
                            <span class="hidden xl:inline">Light</span>
                        </button>
                        <button type="button"
                                data-theme-select="dark"
                                data-theme-url="{{ route('theme.toggle') }}"
                                aria-pressed="{{ $activeTheme === 'dark' ? 'true' : 'false' }}"
                                title="Dark Theme"
                                aria-label="Dark Theme"
                                class="theme-pill-btn p-1.5 sm:px-2 sm:py-1.5 rounded-lg inline-flex items-center gap-1 text-[11px] font-semibold transition-all cursor-pointer">
                            <i data-lucide="moon" class="w-3.5 h-3.5 text-indigo-400"></i>
                            <span class="hidden xl:inline">Dark</span>
                        </button>
                        <button type="button"
                                data-theme-select="gamification"
                                data-theme-url="{{ route('theme.toggle') }}"
                                aria-pressed="{{ $activeTheme === 'gamification' ? 'true' : 'false' }}"
                                title="Gamification Theme"
                                aria-label="Gamification Theme"
                                class="theme-pill-btn p-1.5 sm:px-2.5 sm:py-1.5 rounded-lg inline-flex items-center gap-1 text-[11px] font-semibold transition-all cursor-pointer">
                            <i data-lucide="trophy" class="w-3.5 h-3.5 text-amber-400"></i>
                            <span class="hidden xl:inline">Gamification</span>
                        </button>
                    </div>

                    <!-- Notifications Center Bell -->
                    @php
                        $navUser = auth()->user();
                        $unreadCount = $navUser->unreadNotificationsCount();
                        $latestNotifId = (int) (\App\Models\CrmNotification::where('user_id', $navUser->id)->max('id') ?? 0);
                        $userNotifPref = \App\Models\UserNotificationPreference::forUser($navUser);
                        $notifConfigPayload = [
                            'userId' => $navUser->id,
                            'latestId' => $latestNotifId,
                            'unreadCount' => $unreadCount,
                            'feedUrl' => route('notifications.feed'),
                            'readUrlTemplate' => route('notifications.read', ['notification' => '__ID__']),
                            'subscribeUrl' => route('notifications.push.subscribe'),
                            'unsubscribeUrl' => route('notifications.push.unsubscribe'),
                            'testUrl' => route('notifications.test'),
                            'vapidPublicKey' => app(\App\Services\WebPushService::class)->publicKey(),
                            'preferences' => $userNotifPref->toFrontendArray($navUser->timezone),
                        ];
                    @endphp
                    <a href="{{ route('notifications.index') }}"
                       id="crm-bell-link"
                       class="p-2 rounded-xl border crm-border hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors relative"
                       title="Notifications">
                        <i data-lucide="bell" class="w-[18px] h-[18px]" style="color: var(--text-secondary);"></i>
                        <span id="crm-bell-badge"
                              data-count="{{ $unreadCount }}"
                              class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 {{ $unreadCount > 0 ? 'inline-flex' : 'hidden' }} items-center justify-center text-[10px] font-bold text-white bg-rose-500 rounded-full ring-2 ring-white dark:ring-[#111A2E]">
                            {{ $unreadCount > 99 ? '99+' : $unreadCount }}
                        </span>
                    </a>

                    <!-- Profile Menu, Sign Out & Mobile Right Drawer Toggle -->
                    <div class="flex items-center gap-1.5 sm:gap-2 lg:pl-2.5 lg:border-l crm-border flex-shrink-0">
                        <a href="{{ route('profile') }}" class="hidden lg:flex items-center gap-2 hover:opacity-85 transition-opacity min-w-0">
                            <x-avatar :user="auth()->user()" size="sm" />
                            <div class="hidden xl:block text-left leading-tight max-w-[165px]">
                                <div class="text-xs font-semibold truncate" style="color: var(--text-primary);">{{ auth()->user()->clean_name }}</div>
                                <div class="mt-0.5"><span class="crm-role-pill crm-role-pill--xs {{ \App\Models\User::roleBadgeMeta(auth()->user()->role?->name, auth()->user()->name)['pill_class'] }}">{{ auth()->user()->short_role_label }}</span></div>
                            </div>
                        </a>
                        <form action="{{ route('logout') }}" method="POST" class="inline flex-shrink-0">
                            @csrf
                            <button type="submit"
                                    class="p-2 lg:px-2.5 lg:py-1.5 rounded-xl border crm-border lg:border-transparent text-xs font-semibold text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40 transition-colors inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer"
                                    title="Sign Out"
                                    aria-label="Sign Out">
                                <i data-lucide="log-out" class="w-[18px] h-[18px] lg:w-4 lg:h-4 flex-shrink-0"></i>
                                <span class="hidden lg:inline">Sign Out</span>
                            </button>
                        </form>
                        <button type="button" id="mobile-menu-btn"
                                class="lg:hidden flex-shrink-0 p-2 rounded-xl border crm-border hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors cursor-pointer"
                                aria-label="Open menu">
                            <i data-lucide="menu" class="w-[18px] h-[18px]" style="color: var(--text-primary);"></i>
                        </button>
                    </div>
                </div>
            </header>

            <!-- Compact Mobile/Tablet Page Title Bar (clean separation below topbar) -->
            <div class="lg:hidden px-3 sm:px-6 py-2 border-b crm-border flex items-center justify-between gap-2 flex-shrink-0" style="background-color: var(--bg-header);">
                <div class="min-w-0 flex-1">
                    <h2 class="font-display font-bold text-sm sm:text-base tracking-tight truncate" style="color: var(--text-primary);">
                        @yield('header_title', 'Sales CRM')
                    </h2>
                    @hasSection('header_subtitle')
                        <p class="text-[11px] truncate" style="color: var(--text-muted);">@yield('header_subtitle')</p>
                    @endif
                </div>
            </div>

            <!-- Scrollable Content Canvas -->
            <main class="flex-1 overflow-y-auto overflow-x-hidden p-3 sm:p-5 lg:p-7">
                <div class="max-w-[1520px] mx-auto">
                    <!-- Flash Messages -->
                    @if(session('success'))
                        <div class="mb-5 p-4 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/70 text-emerald-900 dark:text-emerald-200 flex items-center justify-between gap-3 shadow-xs animate-fade-up">
                            <div class="flex items-center gap-2.5">
                                <i data-lucide="check-circle-2" class="w-5 h-5 text-emerald-500 flex-shrink-0"></i>
                                <span class="text-sm font-medium">{{ session('success') }}</span>
                            </div>
                            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-600/70 hover:text-emerald-800 dark:hover:text-emerald-100">
                                <i data-lucide="x" class="w-4 h-4"></i>
                            </button>
                        </div>
                    @endif

                    @if(session('info'))
                        <div class="mb-5 p-4 rounded-xl bg-blue-50 dark:bg-blue-950/40 border border-blue-200 dark:border-blue-800/70 text-blue-900 dark:text-blue-200 flex items-center justify-between gap-3 shadow-xs animate-fade-up">
                            <div class="flex items-center gap-2.5">
                                <i data-lucide="info" class="w-5 h-5 text-[#365CF5] flex-shrink-0"></i>
                                <span class="text-sm font-medium">{{ session('info') }}</span>
                            </div>
                            <button type="button" onclick="this.parentElement.remove()" class="text-blue-600/70 hover:text-blue-800 dark:hover:text-blue-100">
                                <i data-lucide="x" class="w-4 h-4"></i>
                            </button>
                        </div>
                    @endif

                    @if($errors->any())
                        <div class="mb-5 p-4 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800/70 text-rose-900 dark:text-rose-200 shadow-xs animate-fade-up">
                            <div class="flex items-center justify-between mb-1.5">
                                <div class="flex items-center gap-2">
                                    <i data-lucide="alert-circle" class="w-5 h-5 text-rose-500 flex-shrink-0"></i>
                                    <span class="text-sm font-bold">Please review the following issue(s):</span>
                                </div>
                                <button type="button" onclick="this.closest('.animate-fade-up').remove()" class="text-rose-500 hover:text-rose-700">
                                    <i data-lucide="x" class="w-4 h-4"></i>
                                </button>
                            </div>
                            <ul class="list-disc list-inside text-sm space-y-0.5 pl-1">
                                @foreach($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @yield('content')
                </div>
            </main>
        </div>
    </div>

    <!-- Shared Accessible Mission Detail Modal -->
    <div id="crm-mission-detail-modal" data-crm-modal role="dialog" aria-modal="true" aria-labelledby="crm-mission-detail-title"
         class="fixed inset-0 z-[95] hidden items-center justify-center p-4 bg-slate-950/65 backdrop-blur-xs">
        <div class="crm-card max-w-xl w-full p-4 sm:p-6 max-h-[90dvh] overflow-y-auto relative animate-fade-up">
            <div class="flex items-center justify-between gap-2 pb-3 mb-4 border-b crm-border">
                <h2 id="crm-mission-detail-title" class="font-display font-bold text-sm flex items-center gap-2">
                    <i data-lucide="target" class="w-4 h-4 text-[#365CF5]"></i> Mission Details &amp; Contributing Activity
                </h2>
                <button type="button" onclick="window.crmModal.close('crm-mission-detail-modal')" aria-label="Close mission modal"
                        class="p-1.5 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 transition cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>
            <div id="crm-mission-detail-body"></div>
        </div>
    </div>

    <!-- Real-Time Bottom-Right Toast Container & Per-User Notification Config (Public VAPID Key Only) -->
    <div id="crm-toast-stack"
         aria-live="polite"
         aria-atomic="false"
         class="fixed bottom-4 right-4 z-[90] flex flex-col-reverse gap-3 w-[calc(100vw-2rem)] sm:w-[390px] max-w-[390px] pointer-events-none"></div>
    <script type="application/json" id="crm-notification-config">@json($notifConfigPayload)</script>

    @stack('scripts')
</body>
</html>
