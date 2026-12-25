@php
    $activeTheme = auth()->check() ? auth()->user()->effectiveTheme() : session('theme', 'light');
    if (!in_array($activeTheme, ['light', 'dark'], true)) {
        $activeTheme = 'light';
    }
    $activePalette = auth()->check() ? auth()->user()->effectiveColorPalette() : session('color_palette', 'cobalt');
    if (!array_key_exists($activePalette, \App\Models\User::COLOR_PALETTES)) {
        $activePalette = 'cobalt';
    }
    $isDarkSurface = $activeTheme === 'dark';
    $brandName = \App\Models\SystemSetting::get('company_name', config('app.name', 'SalesCRM ArtxPro'));
    $sidebarUser = auth()->user();
    $pendingDraftReports = $layoutPendingDraftReports ?? collect();
    $unassignedPoolCount = (int) ($layoutUnassignedPoolCount ?? 0);
    $unreadWhatsAppCount = (int) ($layoutUnreadWhatsAppCount ?? 0);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $activeTheme }}" data-accent="{{ $activePalette }}" class="{{ $isDarkSurface ? 'dark' : '' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $brandName }} — @yield('title', 'Day-Shift Sales CRM')</title>

    <!-- Fonts: Plus Jakarta Sans + Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">

    <!-- Zero-Flash Light/Dark & Color Palette Initialization -->
    <script>
        (function() {
            const savedTheme = "{{ $activeTheme }}";
            const resolved = ['light', 'dark'].includes(savedTheme) ? savedTheme : 'light';
            const savedPalette = "{{ $activePalette }}";
            document.documentElement.setAttribute('data-theme', resolved);
            document.documentElement.setAttribute('data-accent', savedPalette || 'cobalt');
            document.documentElement.classList.toggle('dark', resolved === 'dark');
        })();
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <!-- Per-User Premium Appearance Color Modes (Calibrated for crisp WCAG contrast in both Light & Dark modes) -->
    <style id="crm-appearance-palettes">
        :root, html[data-accent="cobalt"] {
            --sidebar-bg-gradient: linear-gradient(180deg, #0F1A38 0%, #13224A 60%, #0D1630 100%);
            --accent-solid: #365CF5;
            --accent-solid-hover: #2748D6;
            --accent-btn-gradient: linear-gradient(135deg, #365CF5 0%, #2B4CE0 100%);
            --accent-btn-hover: linear-gradient(135deg, #2B4CE0 0%, #1E3AC4 100%);
            --accent-ring: rgba(54, 92, 245, 0.2);
            --accent-sidebar-tag: #7CA0FF;
            --accent-brand-mark: linear-gradient(135deg, #365CF5 0%, #2748D6 55%, #13B8A6 100%);
        }
        html[data-accent="emerald"] {
            --primary: #059669;
            --primary-hover: #047857;
            --bg-page: #F2FAF7;
            --sidebar-bg-gradient: linear-gradient(180deg, #07221B 0%, #0C342A 60%, #051A14 100%);
            --accent-solid: #059669;
            --accent-solid-hover: #047857;
            --accent-btn-gradient: linear-gradient(135deg, #059669 0%, #047857 100%);
            --accent-btn-hover: linear-gradient(135deg, #047857 0%, #065F46 100%);
            --accent-ring: rgba(5, 150, 105, 0.22);
            --accent-sidebar-tag: #6EE7B7;
            --accent-brand-mark: linear-gradient(135deg, #10B981 0%, #059669 60%, #0D9488 100%);
        }
        html.dark[data-accent="emerald"] {
            --primary: #10B981;
            --primary-hover: #34D399;
            --bg-page: #071310;
            --bg-card: #0E1F1B;
            --bg-card-subtle: #142B25;
            --bg-header: rgba(14, 31, 27, 0.9);
            --border-color: #1D3A33;
            --border-subtle: #284D44;
        }
        html[data-accent="violet"] {
            --primary: #6D28D9;
            --primary-hover: #5B21B6;
            --bg-page: #F6F4FC;
            --sidebar-bg-gradient: linear-gradient(180deg, #181030 0%, #241849 60%, #120B24 100%);
            --accent-solid: #6D28D9;
            --accent-solid-hover: #5B21B6;
            --accent-btn-gradient: linear-gradient(135deg, #7C3AED 0%, #6D28D9 100%);
            --accent-btn-hover: linear-gradient(135deg, #6D28D9 0%, #5B21B6 100%);
            --accent-ring: rgba(109, 40, 217, 0.22);
            --accent-sidebar-tag: #C4B5FD;
            --accent-brand-mark: linear-gradient(135deg, #8B5CF6 0%, #6D28D9 60%, #EC4899 100%);
        }
        html.dark[data-accent="violet"] {
            --primary: #8B5CF6;
            --primary-hover: #A78BFA;
            --bg-page: #0C0918;
            --bg-card: #161129;
            --bg-card-subtle: #1E1836;
            --bg-header: rgba(22, 17, 41, 0.9);
            --border-color: #2C234B;
            --border-subtle: #3B3063;
        }
        html[data-accent="ocean"] {
            --primary: #0284C7;
            --primary-hover: #0369A1;
            --bg-page: #F1F8FC;
            --sidebar-bg-gradient: linear-gradient(180deg, #071F30 0%, #0C314B 60%, #051724 100%);
            --accent-solid: #0284C7;
            --accent-solid-hover: #0369A1;
            --accent-btn-gradient: linear-gradient(135deg, #0284C7 0%, #0369A1 100%);
            --accent-btn-hover: linear-gradient(135deg, #0369A1 0%, #075985 100%);
            --accent-ring: rgba(2, 132, 199, 0.22);
            --accent-sidebar-tag: #7DD3FC;
            --accent-brand-mark: linear-gradient(135deg, #0EA5E9 0%, #0284C7 60%, #14B8A6 100%);
        }
        html.dark[data-accent="ocean"] {
            --primary: #38BDF8;
            --primary-hover: #7DD3FC;
            --bg-page: #07121C;
            --bg-card: #0E1E2E;
            --bg-card-subtle: #142A3F;
            --bg-header: rgba(14, 30, 46, 0.9);
            --border-color: #1D3A54;
            --border-subtle: #284D6E;
        }
        html[data-accent="rose"] {
            --primary: #BE123C;
            --primary-hover: #9F1239;
            --bg-page: #FCF4F6;
            --sidebar-bg-gradient: linear-gradient(180deg, #240E18 0%, #361524 60%, #1A0911 100%);
            --accent-solid: #BE123C;
            --accent-solid-hover: #9F1239;
            --accent-btn-gradient: linear-gradient(135deg, #E11D48 0%, #BE123C 100%);
            --accent-btn-hover: linear-gradient(135deg, #BE123C 0%, #9F1239 100%);
            --accent-ring: rgba(190, 18, 60, 0.22);
            --accent-sidebar-tag: #FDA4AF;
            --accent-brand-mark: linear-gradient(135deg, #F43F5E 0%, #BE123C 60%, #FB7185 100%);
        }
        html.dark[data-accent="rose"] {
            --primary: #FB7185;
            --primary-hover: #FDA4AF;
            --bg-page: #14090E;
            --bg-card: #211018;
            --bg-card-subtle: #2C1620;
            --bg-header: rgba(33, 16, 24, 0.9);
            --border-color: #3F1F2E;
            --border-subtle: #542B3E;
        }
        html[data-accent="amber"] {
            --primary: #B45309;
            --primary-hover: #92400E;
            --bg-page: #FAF7F2;
            --sidebar-bg-gradient: linear-gradient(180deg, #1F1712 0%, #30231A 60%, #16100C 100%);
            --accent-solid: #B45309;
            --accent-solid-hover: #92400E;
            --accent-btn-gradient: linear-gradient(135deg, #D97706 0%, #B45309 100%);
            --accent-btn-hover: linear-gradient(135deg, #B45309 0%, #92400E 100%);
            --accent-ring: rgba(180, 83, 9, 0.22);
            --accent-sidebar-tag: #FCD34D;
            --accent-brand-mark: linear-gradient(135deg, #F59E0B 0%, #B45309 65%, #EA580C 100%);
        }
        html.dark[data-accent="amber"] {
            --primary: #F59E0B;
            --primary-hover: #FBBF24;
            --bg-page: #120E0B;
            --bg-card: #1E1712;
            --bg-card-subtle: #292019;
            --bg-header: rgba(30, 23, 18, 0.9);
            --border-color: #3A2D23;
            --border-subtle: #4E3D30;
        }
        html[data-accent="slate"] {
            --primary: #334155;
            --primary-hover: #1E293B;
            --bg-page: #F5F6F8;
            --sidebar-bg-gradient: linear-gradient(180deg, #111318 0%, #1C2029 60%, #0C0E12 100%);
            --accent-solid: #334155;
            --accent-solid-hover: #1E293B;
            --accent-btn-gradient: linear-gradient(135deg, #334155 0%, #1E293B 100%);
            --accent-btn-hover: linear-gradient(135deg, #1E293B 0%, #0F172A 100%);
            --accent-ring: rgba(51, 65, 85, 0.22);
            --accent-sidebar-tag: #CBD5E1;
            --accent-brand-mark: linear-gradient(135deg, #475569 0%, #1E293B 100%);
        }
        html.dark[data-accent="slate"] {
            --primary: #94A3B8;
            --primary-hover: #CBD5E1;
            --bg-page: #0B0D11;
            --bg-card: #14171F;
            --bg-card-subtle: #1C212B;
            --bg-header: rgba(20, 23, 31, 0.9);
            --border-color: #272D3B;
            --border-subtle: #363E50;
            --accent-btn-gradient: linear-gradient(135deg, #475569 0%, #334155 100%);
            --accent-btn-hover: linear-gradient(135deg, #64748B 0%, #475569 100%);
        }

        /* Apply active palette tokens seamlessly to primary controls & sidebar */
        #crm-sidebar {
            background: var(--sidebar-bg-gradient) !important;
        }
        #crm-sidebar-brand-mark {
            background: var(--accent-brand-mark) !important;
        }
        #crm-sidebar-role-tag {
            color: var(--accent-sidebar-tag) !important;
        }
        .btn-primary {
            background: var(--accent-btn-gradient) !important;
            color: #FFFFFF !important;
            box-shadow: 0 2px 10px -2px var(--accent-ring) !important;
        }
        .btn-primary:hover {
            background: var(--accent-btn-hover) !important;
        }
        .sidebar-link.active {
            background: var(--accent-btn-gradient) !important;
            color: #FFFFFF !important;
        }
        .crm-input:focus, .form-input:focus, .form-select:focus, .crm-select:focus {
            border-color: var(--primary) !important;
            box-shadow: 0 0 0 3px var(--accent-ring) !important;
        }
    </style>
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
                    <div id="crm-sidebar-brand-mark" class="w-9 h-9 rounded-xl bg-gradient-to-br from-[#365CF5] via-[#2748D6] to-[#13B8A6] flex items-center justify-center text-white shadow-lg shadow-blue-600/30 flex-shrink-0 group-hover:scale-105 transition-transform">
                        <i data-lucide="layers" class="w-5 h-5"></i>
                    </div>
                    <div class="min-w-0">
                        <span class="font-display font-extrabold text-[15px] tracking-tight text-white block truncate">{{ $brandName }}</span>
                        <span id="crm-sidebar-role-tag" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7CA0FF] truncate">
                            {{ $sidebarUser->role?->display_name ?? 'Day Shift' }}
                        </span>
                    </div>
                </a>
                <button type="button" id="mobile-sidebar-close" class="lg:hidden p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-white/10">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <!-- Independently Scrollable Navigation Links -->
            <nav class="flex-1 overflow-y-auto px-3 py-3 space-y-1.5" aria-label="Main Navigation">
                <!-- Overview -->
                <a href="{{ route('dashboard') }}" class="sidebar-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="layout-dashboard" class="w-4 h-4"></i></span>
                    <span class="truncate">Dashboard</span>
                </a>

                <a href="{{ route('whatsapp.index') }}" class="sidebar-link justify-between {{ request()->routeIs('whatsapp.*') ? 'active' : '' }}">
                    <span class="inline-flex items-center gap-2.5 min-w-0">
                        <span class="sidebar-icon-tile"><i data-lucide="message-circle" class="w-4 h-4 text-emerald-400"></i></span>
                        <span class="truncate">WhatsApp Control</span>
                    </span>
                    @if($unreadWhatsAppCount > 0)
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-500 text-white">
                            {{ $unreadWhatsAppCount > 99 ? '99+' : $unreadWhatsAppCount }}
                        </span>
                    @endif
                </a>

                <a href="{{ route('daily_reports.index') }}" class="sidebar-link justify-between {{ request()->routeIs('daily_reports.*') ? 'active' : '' }}">
                    <span class="inline-flex items-center gap-2.5 min-w-0">
                        <span class="sidebar-icon-tile"><i data-lucide="clipboard-list" class="w-4 h-4 text-amber-400"></i></span>
                        <span class="truncate">Daily EOD Reports</span>
                    </span>
                    @if($pendingDraftReports->count() > 0)
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-400 text-slate-950">
                            {{ $pendingDraftReports->count() }}
                        </span>
                    @endif
                </a>

                <!-- Leads & Prospecting -->
                <div class="sidebar-section-label pt-3 pb-1 px-2 text-[10px] font-bold uppercase tracking-widest text-slate-400/80">Leads &amp; Outreach</div>

                @if($sidebarUser->isAdmin())
                <a href="{{ route('leads.distribution') }}" class="sidebar-link justify-between {{ request()->routeIs('leads.distribution*') ? 'active' : '' }}">
                    <span class="inline-flex items-center gap-2.5 min-w-0">
                        <span class="sidebar-icon-tile"><i data-lucide="split" class="w-4 h-4 text-sky-400"></i></span>
                        <span class="truncate">Lead Distribution</span>
                    </span>
                    @if($unassignedPoolCount > 0)
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-sky-500 text-white">
                            {{ $unassignedPoolCount }}
                        </span>
                    @endif
                </a>
                @endif

                <a href="{{ route('leads.index') }}" class="sidebar-link {{ request()->routeIs('leads.index', 'leads.show', 'leads.edit') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="users" class="w-4 h-4"></i></span>
                    <span class="truncate">Leads &amp; Prospects</span>
                </a>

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

                <!-- Meetings & Calendar -->
                <div class="sidebar-section-label pt-3 pb-1 px-2 text-[10px] font-bold uppercase tracking-widest text-slate-400/80">Meetings &amp; Schedule</div>

                <a href="{{ route('calendar.index') }}" class="sidebar-link {{ request()->routeIs('calendar.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="calendar-days" class="w-4 h-4"></i></span>
                    <span class="truncate">Calendar</span>
                </a>

                <a href="{{ route('meetings.index') }}" class="sidebar-link {{ request()->routeIs('meetings.index', 'meetings.show', 'meetings.followup.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="video" class="w-4 h-4"></i></span>
                    <span class="truncate">Meetings (Online/Physical)</span>
                </a>

                <a href="{{ route('meetings.create') }}" class="sidebar-link {{ request()->routeIs('meetings.create') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="calendar-plus" class="w-4 h-4 text-sky-400"></i></span>
                    <span class="truncate">Book Meeting</span>
                </a>

                <a href="{{ route('rescheduling.index') }}" class="sidebar-link {{ request()->routeIs('rescheduling.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="clock" class="w-4 h-4"></i></span>
                    <span class="truncate">Rescheduling</span>
                </a>

                <!-- Sales Pipeline, Deals & Delivery -->
                <div class="sidebar-section-label pt-3 pb-1 px-2 text-[10px] font-bold uppercase tracking-widest text-slate-400/80">Deals, Clients &amp; Delivery</div>

                <a href="{{ route('pipeline.index') }}" class="sidebar-link {{ request()->routeIs('pipeline.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="kanban" class="w-4 h-4"></i></span>
                    <span class="truncate">Sales Pipeline</span>
                </a>

                <a href="{{ route('deals.index') }}" class="sidebar-link {{ request()->routeIs('deals.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="badge-dollar-sign" class="w-4 h-4 text-emerald-400"></i></span>
                    <span class="truncate">Deals &amp; Receipts</span>
                </a>

                <a href="{{ route('already_clients.index') }}" class="sidebar-link {{ request()->routeIs('already_clients.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="check-circle-2" class="w-4 h-4 text-teal-400"></i></span>
                    <span class="truncate">Already Clients</span>
                </a>

                <a href="{{ route('projects.index') }}" class="sidebar-link {{ request()->routeIs('projects.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="briefcase" class="w-4 h-4 text-indigo-400"></i></span>
                    <span class="truncate">Client Projects</span>
                </a>

                <a href="{{ route('services.index') }}" class="sidebar-link {{ request()->routeIs('services.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="package" class="w-4 h-4 text-sky-400"></i></span>
                    <span class="truncate">Services Catalog</span>
                </a>

                <a href="{{ route('dnc.index') }}" class="sidebar-link {{ request()->routeIs('dnc.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="shield-ban" class="w-4 h-4 text-rose-400"></i></span>
                    <span class="truncate">DNC Registry</span>
                </a>

                <!-- Performance & Culture -->
                <div class="sidebar-section-label pt-3 pb-1 px-2 text-[10px] font-bold uppercase tracking-widest text-slate-400/80">Performance &amp; Hub</div>

                <a href="{{ route('performance.index') }}" class="sidebar-link {{ request()->routeIs('performance.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="activity" class="w-4 h-4"></i></span>
                    <span class="truncate">My Performance</span>
                </a>

                <a href="{{ route('targets.index') }}" class="sidebar-link {{ request()->routeIs('targets.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="target" class="w-4 h-4 text-teal-400"></i></span>
                    <span class="truncate">Targets</span>
                </a>

                <a href="{{ route('leaderboard.index') }}" class="sidebar-link {{ request()->routeIs('leaderboard.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="trophy" class="w-4 h-4 text-amber-400"></i></span>
                    <span class="truncate">Leaderboard</span>
                </a>

                <a href="{{ route('achievements.index') }}" class="sidebar-link {{ request()->routeIs('achievements.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="award" class="w-4 h-4 text-amber-400"></i></span>
                    <span class="truncate">Achievements</span>
                </a>

                <a href="{{ route('team_hub.index') }}" class="sidebar-link {{ request()->routeIs('team_hub.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="sparkles" class="w-4 h-4 text-sky-400"></i></span>
                    <span class="truncate">Team Hub</span>
                </a>

                <!-- Analytics & Tools -->
                <div class="sidebar-section-label pt-3 pb-1 px-2 text-[10px] font-bold uppercase tracking-widest text-slate-400/80">Analytics &amp; Tools</div>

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

                <!-- Sales Head Controls -->
                @if($sidebarUser->isAdmin())
                <div class="sidebar-section-label pt-3 pb-1 px-2 text-[10px] font-bold uppercase tracking-widest text-slate-400/80">Sales Head Controls</div>

                <a href="{{ route('users.index') }}" class="sidebar-link {{ request()->routeIs('users.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="users-round" class="w-4 h-4"></i></span>
                    <span class="truncate">User Management</span>
                </a>

                <a href="{{ route('settings.index') }}" class="sidebar-link {{ request()->routeIs('settings.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="settings" class="w-4 h-4"></i></span>
                    <span class="truncate">System Settings</span>
                </a>

                <a href="{{ route('audit_logs.index') }}" class="sidebar-link {{ request()->routeIs('audit_logs.*') ? 'active' : '' }}">
                    <span class="sidebar-icon-tile"><i data-lucide="scroll-text" class="w-4 h-4"></i></span>
                    <span class="truncate">Activity &amp; Audit Logs</span>
                </a>
                @endif
            </nav>

            <!-- Compact User Profile & Mobile Quick Controls -->
            <div class="p-3 border-t border-white/10 bg-black/20 flex-shrink-0 space-y-2.5">
                <div class="lg:hidden space-y-2 pb-2.5 border-b border-white/10">
                    <div class="flex items-center justify-between gap-2">
                        <a href="{{ route('meetings.create') }}"
                           class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-[11px] font-bold bg-[#365CF5] text-white shadow-sm">
                            <i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i>
                            <span>Book Meeting</span>
                        </a>
                        <a href="{{ route('deals.create') }}"
                           class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-[11px] font-bold bg-emerald-600 text-white shadow-sm">
                            <i data-lucide="badge-dollar-sign" class="w-3.5 h-3.5"></i>
                            <span>Submit Deal</span>
                        </a>
                    </div>

                    <div role="group" aria-label="Mobile Theme Selection"
                         class="grid grid-cols-2 gap-1 p-1 rounded-xl bg-black/25 border border-white/10">
                        <button type="button" data-theme-select="light" data-theme-url="{{ route('theme.toggle') }}"
                                aria-pressed="{{ $activeTheme === 'light' ? 'true' : 'false' }}"
                                class="theme-pill-btn py-1.5 px-2 rounded-lg inline-flex items-center justify-center gap-1 text-[11px] font-semibold transition-all cursor-pointer">
                            <i data-lucide="sun" class="w-3.5 h-3.5 text-amber-400"></i>
                            <span>Light</span>
                        </button>
                        <button type="button" data-theme-select="dark" data-theme-url="{{ route('theme.toggle') }}"
                                aria-pressed="{{ $activeTheme === 'dark' ? 'true' : 'false' }}"
                                class="theme-pill-btn py-1.5 px-2 rounded-lg inline-flex items-center justify-center gap-1 text-[11px] font-semibold transition-all cursor-pointer">
                            <i data-lucide="moon" class="w-3.5 h-3.5 text-indigo-300"></i>
                            <span>Dark</span>
                        </button>
                    </div>
                </div>

                <a id="crm-sidebar-footer-card" href="{{ route('profile') }}" class="flex items-center gap-2.5 p-2 rounded-xl hover:bg-white/10 transition-colors">
                    <x-avatar :user="$sidebarUser" size="md" />
                    <div class="min-w-0 flex-1">
                        <div class="text-[12.5px] font-bold text-white truncate leading-tight">{{ $sidebarUser->clean_name }}</div>
                        <div class="text-[10px] font-semibold text-[#7CA0FF] truncate mt-0.5">
                            {{ $sidebarUser->isAdmin() ? 'Sales Head' : 'Sales Person' }} · PKT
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
                <div class="flex items-center gap-2.5 sm:gap-3 flex-1 min-w-0">
                    <a href="{{ route('dashboard') }}" class="lg:hidden flex items-center gap-2.5 min-w-0">
                        <span class="w-8 h-8 rounded-xl bg-gradient-to-br from-[#365CF5] via-[#2748D6] to-[#13B8A6] flex items-center justify-center text-white shadow-sm flex-shrink-0">
                            <i data-lucide="layers" class="w-4 h-4"></i>
                        </span>
                        <span class="min-w-0">
                            <span class="block font-display font-extrabold text-sm tracking-tight leading-tight truncate" style="color: var(--text-primary);">{{ $brandName }}</span>
                            <span class="block text-[10px] font-semibold uppercase tracking-wider leading-tight truncate" style="color: var(--text-muted);">{{ $sidebarUser->short_role_label }}</span>
                        </span>
                    </a>
                    <div class="hidden lg:block min-w-0 flex-1">
                        <h1 class="font-display font-bold text-sm sm:text-base lg:text-lg tracking-tight truncate" style="color: var(--text-primary);">
                            @yield('header_title', 'SalesCRM ArtxPro')
                        </h1>
                        @hasSection('header_subtitle')
                            <p class="text-xs truncate" style="color: var(--text-muted);">@yield('header_subtitle')</p>
                        @endif
                    </div>
                </div>

                <!-- Header Actions -->
                <div class="flex items-center gap-1.5 sm:gap-2.5 flex-shrink-0">
                    <!-- Lightweight Permission-Aware Global Search Trigger (Ctrl+K) -->
                    <button type="button" id="crm-global-search-btn" onclick="openGlobalSearch()"
                            class="inline-flex items-center gap-2 px-2.5 py-1.5 sm:px-3 sm:py-2 rounded-xl border crm-border hover:border-[#365CF5]/60 transition-colors text-xs cursor-pointer"
                            style="background-color: var(--bg-card-subtle); color: var(--text-muted);"
                            title="Global Search (Ctrl+K)" aria-label="Global Search">
                        <i data-lucide="search" class="w-3.5 h-3.5"></i>
                        <span class="hidden md:inline">Search...</span>
                        <kbd class="hidden xl:inline-block px-1.5 py-0.5 text-[10px] font-bold rounded border crm-border" style="background-color: var(--bg-card);">Ctrl K</kbd>
                    </button>

                    <a href="{{ route('meetings.create') }}" class="hidden lg:inline-flex btn-primary text-xs py-2 px-3 whitespace-nowrap">
                        <i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i>
                        <span>Book Meeting</span>
                    </a>
                    <a href="{{ route('deals.create') }}" class="hidden xl:inline-flex btn-success text-xs py-2 px-3 whitespace-nowrap">
                        <i data-lucide="badge-dollar-sign" class="w-3.5 h-3.5"></i>
                        <span>Submit Deal</span>
                    </a>

                    <!-- Clean 2-Theme Switcher (Light | Dark ONLY) -->
                    <div id="crm-theme-switcher" role="group" aria-label="Theme Selection"
                         class="hidden lg:inline-flex items-center p-0.5 rounded-xl border crm-border crm-subtle gap-0.5">
                        <button type="button" data-theme-select="light" data-theme-url="{{ route('theme.toggle') }}"
                                aria-pressed="{{ $activeTheme === 'light' ? 'true' : 'false' }}"
                                title="Light Theme" aria-label="Light Theme"
                                class="theme-pill-btn p-1.5 sm:px-2.5 sm:py-1.5 rounded-lg inline-flex items-center gap-1 text-[11px] font-semibold transition-all cursor-pointer">
                            <i data-lucide="sun" class="w-3.5 h-3.5 text-amber-500"></i>
                            <span class="hidden xl:inline">Light</span>
                        </button>
                        <button type="button" data-theme-select="dark" data-theme-url="{{ route('theme.toggle') }}"
                                aria-pressed="{{ $activeTheme === 'dark' ? 'true' : 'false' }}"
                                title="Dark Theme" aria-label="Dark Theme"
                                class="theme-pill-btn p-1.5 sm:px-2.5 sm:py-1.5 rounded-lg inline-flex items-center gap-1 text-[11px] font-semibold transition-all cursor-pointer">
                            <i data-lucide="moon" class="w-3.5 h-3.5 text-indigo-400"></i>
                            <span class="hidden xl:inline">Dark</span>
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
                    <a href="{{ route('notifications.index') }}" id="crm-bell-link"
                       class="p-2 rounded-xl border crm-border hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors relative"
                       title="Notifications">
                        <i data-lucide="bell" class="w-[18px] h-[18px]" style="color: var(--text-secondary);"></i>
                        <span id="crm-bell-badge" data-count="{{ $unreadCount }}"
                              class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 {{ $unreadCount > 0 ? 'inline-flex' : 'hidden' }} items-center justify-center text-[10px] font-bold text-white bg-rose-500 rounded-full ring-2 ring-white dark:ring-[#111A2E]">
                            {{ $unreadCount > 99 ? '99+' : $unreadCount }}
                        </span>
                    </a>

                    <div class="flex items-center gap-1.5 sm:gap-2 lg:pl-2.5 lg:border-l crm-border flex-shrink-0">
                        <a href="{{ route('profile') }}" class="hidden lg:flex items-center gap-2 hover:opacity-85 transition-opacity min-w-0">
                            <x-avatar :user="$sidebarUser" size="sm" />
                            <div class="hidden xl:block text-left leading-tight max-w-[165px]">
                                <div class="text-xs font-semibold truncate" style="color: var(--text-primary);">{{ $sidebarUser->clean_name }}</div>
                                <div class="mt-0.5"><span class="crm-role-pill crm-role-pill--xs {{ \App\Models\User::roleBadgeMeta($sidebarUser->role?->name, $sidebarUser->name)['pill_class'] }}">{{ $sidebarUser->short_role_label }}</span></div>
                            </div>
                        </a>
                        <form action="{{ route('logout') }}" method="POST" class="inline flex-shrink-0">
                            @csrf
                            <button type="submit"
                                    class="p-2 lg:px-2.5 lg:py-1.5 rounded-xl border crm-border lg:border-transparent text-xs font-semibold text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40 transition-colors inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer"
                                    title="Sign Out" aria-label="Sign Out">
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

            <!-- Compact Mobile/Tablet Page Title Bar -->
            <div class="lg:hidden px-3 sm:px-6 py-2 border-b crm-border flex items-center justify-between gap-2 flex-shrink-0" style="background-color: var(--bg-header);">
                <div class="min-w-0 flex-1">
                    <h2 class="font-display font-bold text-sm sm:text-base tracking-tight truncate" style="color: var(--text-primary);">
                        @yield('header_title', 'SalesCRM ArtxPro')
                    </h2>
                    @hasSection('header_subtitle')
                        <p class="text-[11px] truncate" style="color: var(--text-muted);">@yield('header_subtitle')</p>
                    @endif
                </div>
            </div>

            <!-- Scrollable Content Canvas -->
            <main class="flex-1 overflow-y-auto overflow-x-hidden p-3 sm:p-5 lg:p-6">
                <div class="max-w-[1720px] mx-auto">
                    <!-- Unsubmitted / Forgotten Draft Daily Report Reminder Banner -->
                    @if($pendingDraftReports->isNotEmpty() && !request()->routeIs('daily_reports.show'))
                        @php $latestDraft = $pendingDraftReports->first(); @endphp
                        <div class="mb-5 p-4 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-700/70 text-amber-950 dark:text-amber-100 flex flex-wrap items-center justify-between gap-3 shadow-xs">
                            <div class="flex items-center gap-3 min-w-0">
                                <span class="w-9 h-9 rounded-xl bg-amber-500/20 text-amber-600 dark:text-amber-400 flex items-center justify-center flex-shrink-0">
                                    <i data-lucide="clipboard-list" class="w-5 h-5"></i>
                                </span>
                                <div class="min-w-0">
                                    <div class="text-sm font-bold">
                                        Pending Daily EOD Report Draft ({{ $latestDraft->report_date->format('D, M d, Y') }})
                                        @if($pendingDraftReports->count() > 1)
                                            <span class="text-xs font-semibold opacity-80">+ {{ $pendingDraftReports->count() - 1 }} older draft(s)</span>
                                        @endif
                                    </div>
                                    <div class="text-xs opacity-85">Your automated end-of-day draft is saved — review, add any off-system activities, and submit to Sales Head.</div>
                                </div>
                            </div>
                            <a href="{{ route('daily_reports.show', $latestDraft->id) }}" class="btn-primary text-xs py-2 px-3.5 whitespace-nowrap">
                                <i data-lucide="send" class="w-3.5 h-3.5"></i> Review &amp; Submit Report
                            </a>
                        </div>
                    @endif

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

    <!-- Deal Won Congratulations Modal (Shown ONLY when Client Payment Receipt closes a Deal!) -->
    @if(session('deal_won_congrats'))
        @php $congrats = session('deal_won_congrats'); @endphp
        <div id="deal-won-congrats-modal" data-crm-modal role="dialog" aria-modal="true"
             class="fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-xs">
            <div class="crm-card max-w-md w-full p-6 text-center relative animate-fade-up border-2 border-emerald-400/60">
                <div class="w-16 h-16 mx-auto rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-500 flex items-center justify-center text-white shadow-lg shadow-emerald-500/30 mb-4">
                    <i data-lucide="party-popper" class="w-8 h-8"></i>
                </div>
                <span class="crm-badge badge-emerald mb-2">{{ $congrats['client_type_label'] ?? 'Deal Won' }}</span>
                <h2 class="font-display font-extrabold text-xl mt-1" style="color: var(--text-primary);">Congratulations! Deal Closed &amp; Won!</h2>
                <p class="text-sm mt-2" style="color: var(--text-secondary);">
                    Payment receipt verified for <strong>{{ $congrats['business_name'] ?? 'Client' }}</strong>
                    — <strong class="text-emerald-600 dark:text-emerald-400">{{ $congrats['amount'] ?? '' }}</strong>.
                    Sales Head has been notified and the Client Project workspace is now active!
                </p>
                <div class="mt-5 flex items-center justify-center gap-2.5">
                    @if(!empty($congrats['project_url']))
                        <a href="{{ $congrats['project_url'] }}" class="btn-primary text-xs py-2.5 px-4">
                            <i data-lucide="briefcase" class="w-4 h-4"></i> Open Client Project
                        </a>
                    @endif
                    <button type="button" onclick="window.crmModal.close('deal-won-congrats-modal')" class="btn-secondary text-xs py-2.5 px-4 cursor-pointer">
                        Awesome!
                    </button>
                </div>
            </div>
        </div>
    @endif

    <!-- Real-Time Bottom-Right Toast Container -->
    <div id="crm-toast-stack" aria-live="polite" aria-atomic="false"
         class="fixed bottom-4 right-4 z-[90] flex flex-col-reverse gap-3 w-[calc(100vw-2rem)] sm:w-[390px] max-w-[390px] pointer-events-none"></div>
    <script type="application/json" id="crm-notification-config">@json($notifConfigPayload)</script>

    <!-- Permission-Aware Global Search Modal (Ctrl+K) -->
    <div id="crm-global-search-modal" class="fixed inset-0 z-[95] hidden items-start justify-center pt-[10vh] p-4 bg-slate-950/60 backdrop-blur-xs" onclick="if (event.target === this) closeGlobalSearch()">
        <div class="crm-card w-full max-w-xl overflow-hidden shadow-2xl border crm-border">
            <div class="flex items-center gap-2.5 px-4 py-3 border-b crm-border">
                <i data-lucide="search" class="w-4 h-4 text-[#365CF5] flex-shrink-0"></i>
                <input type="text" id="crm-global-search-input" autocomplete="off"
                       placeholder="Search leads, clients, projects, meetings, deals, or phone..."
                       class="w-full bg-transparent border-0 outline-none text-sm" style="color: var(--text-primary);">
                <button type="button" onclick="closeGlobalSearch()" class="text-[11px] font-bold px-2 py-0.5 rounded border crm-border cursor-pointer" style="color: var(--text-muted);">ESC</button>
            </div>
            <div id="crm-global-search-results" class="max-h-[60vh] overflow-y-auto p-3 text-xs" style="color: var(--text-muted);">
                <div class="py-6 text-center">Type at least 2 characters to search across your CRM workspace.</div>
            </div>
        </div>
    </div>

    <script>
    (function() {
        const searchEndpoint = @json(route('search.global'));
        let searchTimer = null;
        let searchAbort = null;

        window.openGlobalSearch = function() {
            const modal = document.getElementById('crm-global-search-modal');
            const input = document.getElementById('crm-global-search-input');
            if (!modal) return;
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            setTimeout(() => input && input.focus(), 20);
        };

        window.closeGlobalSearch = function() {
            const modal = document.getElementById('crm-global-search-modal');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        };

        document.addEventListener('keydown', (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                openGlobalSearch();
            } else if (e.key === 'Escape') {
                closeGlobalSearch();
            }
        });

        const input = document.getElementById('crm-global-search-input');
        const resultsEl = document.getElementById('crm-global-search-results');

        if (input && resultsEl) {
            input.addEventListener('input', () => {
                const q = input.value.trim();
                if (searchTimer) clearTimeout(searchTimer);
                if (q.length < 2) {
                    resultsEl.innerHTML = '<div class="py-6 text-center">Type at least 2 characters to search across your CRM workspace.</div>';
                    return;
                }
                resultsEl.innerHTML = '<div class="py-6 text-center">Searching...</div>';
                searchTimer = setTimeout(async () => {
                    if (searchAbort) searchAbort.abort();
                    searchAbort = new AbortController();
                    try {
                        const res = await fetch(searchEndpoint + '?q=' + encodeURIComponent(q), {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            signal: searchAbort.signal
                        });
                        if (!res.ok) throw new Error('Search failed');
                        const data = await res.json();
                        const groups = data.groups || [];
                        if (groups.length === 0) {
                            resultsEl.innerHTML = '<div class="py-6 text-center">No matching records found.</div>';
                            return;
                        }
                        const esc = (s) => String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
                        resultsEl.innerHTML = groups.map(g => `
                            <div class="mb-3 last:mb-0">
                                <div class="px-2 py-1 text-[10px] font-bold uppercase tracking-wider opacity-75">${esc(g.label)}</div>
                                <div class="space-y-1">
                                    ${g.items.map(item => `
                                        <a href="${esc(item.url)}" class="flex items-center justify-between gap-3 px-3 py-2 rounded-xl hover:bg-[#365CF5]/10 transition-colors">
                                            <div class="min-w-0">
                                                <div class="font-semibold text-xs truncate" style="color: var(--text-primary);">${esc(item.title)}</div>
                                                <div class="text-[11px] truncate opacity-80">${esc(item.subtitle)}</div>
                                            </div>
                                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-md bg-slate-200/70 dark:bg-slate-800 flex-shrink-0">${esc(item.badge)}</span>
                                        </a>
                                    `).join('')}
                                </div>
                            </div>
                        `).join('');
                    } catch (err) {
                        if (err.name !== 'AbortError') {
                            resultsEl.innerHTML = '<div class="py-6 text-center text-rose-500">Unable to complete search right now.</div>';
                        }
                    }
                }, 180);
            });
        }

        // Lightweight double-submit protection on POST/PUT/DELETE forms
        document.addEventListener('submit', (e) => {
            const form = e.target;
            if (!form || form.method.toLowerCase() === 'get' || form.dataset.allowResubmit === '1') return;
            if (form.dataset.submitting === '1') {
                e.preventDefault();
                return;
            }
            form.dataset.submitting = '1';
            setTimeout(() => { delete form.dataset.submitting; }, 4000);
        });
    })();
    </script>

    @stack('scripts')
</body>
</html>
