<?php
    $activeTheme = auth()->check() ? auth()->user()->effectiveTheme() : session('theme', 'light');
    if (!in_array($activeTheme, ['light', 'dark'], true)) {
        $activeTheme = 'light';
    }
    $isDarkSurface = $activeTheme === 'dark';
    $brandName = \App\Models\SystemSetting::get('company_name', config('app.name', 'SalesCRM ArtxPro'));
    $sidebarUser = auth()->user();
    $pendingDraftReports = $layoutPendingDraftReports ?? collect();
    $unassignedPoolCount = (int) ($layoutUnassignedPoolCount ?? 0);
    $unreadWhatsAppCount = (int) ($layoutUnreadWhatsAppCount ?? 0);
?>
<!DOCTYPE html>
<html lang="<?php echo e(str_replace('_', '-', app()->getLocale())); ?>" data-theme="<?php echo e($activeTheme); ?>" class="<?php echo e($isDarkSurface ? 'dark' : ''); ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">

    <title><?php echo e($brandName); ?> — <?php echo $__env->yieldContent('title', 'Day-Shift Sales CRM'); ?></title>

    <!-- Fonts: Plus Jakarta Sans + Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">

    <!-- Zero-Flash Light/Dark Initialization -->
    <script>
        (function() {
            const savedTheme = "<?php echo e($activeTheme); ?>";
            const resolved = ['light', 'dark'].includes(savedTheme) ? savedTheme : 'light';
            document.documentElement.setAttribute('data-theme', resolved);
            document.documentElement.classList.toggle('dark', resolved === 'dark');
        })();
    </script>

    <?php echo app('Illuminate\Foundation\Vite')(['resources/css/app.css', 'resources/js/app.js']); ?>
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
                <a href="<?php echo e(route('dashboard')); ?>" class="flex items-center gap-3 group min-w-0">
                    <div id="crm-sidebar-brand-mark" class="w-9 h-9 rounded-xl bg-gradient-to-br from-[#365CF5] via-[#2748D6] to-[#13B8A6] flex items-center justify-center text-white shadow-lg shadow-blue-600/30 flex-shrink-0 group-hover:scale-105 transition-transform">
                        <i data-lucide="layers" class="w-5 h-5"></i>
                    </div>
                    <div class="min-w-0">
                        <span class="font-display font-extrabold text-[15px] tracking-tight text-white block truncate"><?php echo e($brandName); ?></span>
                        <span id="crm-sidebar-role-tag" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7CA0FF] truncate">
                            <?php echo e($sidebarUser->role?->display_name ?? 'Day Shift'); ?>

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
                <a href="<?php echo e(route('dashboard')); ?>" class="sidebar-link <?php echo e(request()->routeIs('dashboard') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="layout-dashboard" class="w-4 h-4"></i></span>
                    <span class="truncate">Dashboard</span>
                </a>

                <a href="<?php echo e(route('whatsapp.index')); ?>" class="sidebar-link justify-between <?php echo e(request()->routeIs('whatsapp.*') ? 'active' : ''); ?>">
                    <span class="inline-flex items-center gap-2.5 min-w-0">
                        <span class="sidebar-icon-tile"><i data-lucide="message-circle" class="w-4 h-4 text-emerald-400"></i></span>
                        <span class="truncate">WhatsApp Control</span>
                    </span>
                    <?php if($unreadWhatsAppCount > 0): ?>
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-500 text-white">
                            <?php echo e($unreadWhatsAppCount > 99 ? '99+' : $unreadWhatsAppCount); ?>

                        </span>
                    <?php endif; ?>
                </a>

                <a href="<?php echo e(route('daily_reports.index')); ?>" class="sidebar-link justify-between <?php echo e(request()->routeIs('daily_reports.*') ? 'active' : ''); ?>">
                    <span class="inline-flex items-center gap-2.5 min-w-0">
                        <span class="sidebar-icon-tile"><i data-lucide="clipboard-list" class="w-4 h-4 text-amber-400"></i></span>
                        <span class="truncate">Daily EOD Reports</span>
                    </span>
                    <?php if($pendingDraftReports->count() > 0): ?>
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-400 text-slate-950">
                            <?php echo e($pendingDraftReports->count()); ?>

                        </span>
                    <?php endif; ?>
                </a>

                <!-- Leads & Prospecting -->
                <div class="sidebar-section-label pt-3 pb-1 px-2 text-[10px] font-bold uppercase tracking-widest text-slate-400/80">Leads &amp; Outreach</div>

                <?php if($sidebarUser->isAdmin()): ?>
                <a href="<?php echo e(route('leads.distribution')); ?>" class="sidebar-link justify-between <?php echo e(request()->routeIs('leads.distribution*') ? 'active' : ''); ?>">
                    <span class="inline-flex items-center gap-2.5 min-w-0">
                        <span class="sidebar-icon-tile"><i data-lucide="split" class="w-4 h-4 text-sky-400"></i></span>
                        <span class="truncate">Lead Distribution</span>
                    </span>
                    <?php if($unassignedPoolCount > 0): ?>
                        <span class="px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-sky-500 text-white">
                            <?php echo e($unassignedPoolCount); ?>

                        </span>
                    <?php endif; ?>
                </a>
                <?php endif; ?>

                <a href="<?php echo e(route('leads.index')); ?>" class="sidebar-link <?php echo e(request()->routeIs('leads.index', 'leads.show', 'leads.edit') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="users" class="w-4 h-4"></i></span>
                    <span class="truncate">Leads &amp; Prospects</span>
                </a>

                <a href="<?php echo e(route('calling_board.index')); ?>" class="sidebar-link <?php echo e(request()->routeIs('calling_board.*') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="phone-call" class="w-4 h-4 text-emerald-400"></i></span>
                    <span class="truncate">Calling Board</span>
                </a>

                <a href="<?php echo e(route('leads.create')); ?>" class="sidebar-link <?php echo e(request()->routeIs('leads.create') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="user-plus" class="w-4 h-4"></i></span>
                    <span class="truncate">Add New Lead</span>
                </a>

                <a href="<?php echo e(route('leads.import')); ?>" class="sidebar-link <?php echo e(request()->routeIs('leads.import*') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="file-spreadsheet" class="w-4 h-4 text-emerald-400"></i></span>
                    <span class="truncate">Import (CSV / Excel)</span>
                </a>

                <!-- Meetings & Calendar -->
                <div class="sidebar-section-label pt-3 pb-1 px-2 text-[10px] font-bold uppercase tracking-widest text-slate-400/80">Meetings &amp; Schedule</div>

                <a href="<?php echo e(route('calendar.index')); ?>" class="sidebar-link <?php echo e(request()->routeIs('calendar.*') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="calendar-days" class="w-4 h-4"></i></span>
                    <span class="truncate">Calendar</span>
                </a>

                <a href="<?php echo e(route('meetings.index')); ?>" class="sidebar-link <?php echo e(request()->routeIs('meetings.index', 'meetings.show', 'meetings.followup.*') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="video" class="w-4 h-4"></i></span>
                    <span class="truncate">Meetings (Online/Physical)</span>
                </a>

                <a href="<?php echo e(route('meetings.create')); ?>" class="sidebar-link <?php echo e(request()->routeIs('meetings.create') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="calendar-plus" class="w-4 h-4 text-sky-400"></i></span>
                    <span class="truncate">Book Meeting</span>
                </a>

                <a href="<?php echo e(route('rescheduling.index')); ?>" class="sidebar-link <?php echo e(request()->routeIs('rescheduling.*') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="clock" class="w-4 h-4"></i></span>
                    <span class="truncate">Rescheduling</span>
                </a>

                <!-- Sales Pipeline, Deals & Delivery -->
                <div class="sidebar-section-label pt-3 pb-1 px-2 text-[10px] font-bold uppercase tracking-widest text-slate-400/80">Deals, Clients &amp; Delivery</div>

                <a href="<?php echo e(route('pipeline.index')); ?>" class="sidebar-link <?php echo e(request()->routeIs('pipeline.*') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="kanban" class="w-4 h-4"></i></span>
                    <span class="truncate">Sales Pipeline</span>
                </a>

                <a href="<?php echo e(route('deals.index')); ?>" class="sidebar-link <?php echo e(request()->routeIs('deals.*') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="badge-dollar-sign" class="w-4 h-4 text-emerald-400"></i></span>
                    <span class="truncate">Deals &amp; Receipts</span>
                </a>

                <a href="<?php echo e(route('already_clients.index')); ?>" class="sidebar-link <?php echo e(request()->routeIs('already_clients.*') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="check-circle-2" class="w-4 h-4 text-teal-400"></i></span>
                    <span class="truncate">Already Clients</span>
                </a>

                <a href="<?php echo e(route('projects.index')); ?>" class="sidebar-link <?php echo e(request()->routeIs('projects.*') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="briefcase" class="w-4 h-4 text-indigo-400"></i></span>
                    <span class="truncate">Client Projects</span>
                </a>

                <a href="<?php echo e(route('services.index')); ?>" class="sidebar-link <?php echo e(request()->routeIs('services.*') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="package" class="w-4 h-4 text-sky-400"></i></span>
                    <span class="truncate">Services Catalog</span>
                </a>

                <a href="<?php echo e(route('dnc.index')); ?>" class="sidebar-link <?php echo e(request()->routeIs('dnc.*') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="shield-ban" class="w-4 h-4 text-rose-400"></i></span>
                    <span class="truncate">DNC Registry</span>
                </a>

                <!-- Performance & Culture -->
                <div class="sidebar-section-label pt-3 pb-1 px-2 text-[10px] font-bold uppercase tracking-widest text-slate-400/80">Performance &amp; Hub</div>

                <a href="<?php echo e(route('performance.index')); ?>" class="sidebar-link <?php echo e(request()->routeIs('performance.*') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="activity" class="w-4 h-4"></i></span>
                    <span class="truncate">My Performance</span>
                </a>

                <a href="<?php echo e(route('targets.index')); ?>" class="sidebar-link <?php echo e(request()->routeIs('targets.*') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="target" class="w-4 h-4 text-teal-400"></i></span>
                    <span class="truncate">Targets</span>
                </a>

                <a href="<?php echo e(route('leaderboard.index')); ?>" class="sidebar-link <?php echo e(request()->routeIs('leaderboard.*') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="trophy" class="w-4 h-4 text-amber-400"></i></span>
                    <span class="truncate">Leaderboard</span>
                </a>

                <a href="<?php echo e(route('achievements.index')); ?>" class="sidebar-link <?php echo e(request()->routeIs('achievements.*') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="award" class="w-4 h-4 text-amber-400"></i></span>
                    <span class="truncate">Achievements</span>
                </a>

                <a href="<?php echo e(route('team_hub.index')); ?>" class="sidebar-link <?php echo e(request()->routeIs('team_hub.*') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="sparkles" class="w-4 h-4 text-sky-400"></i></span>
                    <span class="truncate">Team Hub</span>
                </a>

                <!-- Analytics & Tools -->
                <div class="sidebar-section-label pt-3 pb-1 px-2 text-[10px] font-bold uppercase tracking-widest text-slate-400/80">Analytics &amp; Tools</div>

                <a href="<?php echo e(route('reports.index')); ?>" class="sidebar-link <?php echo e(request()->routeIs('reports.index', 'reports.print') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="bar-chart-3" class="w-4 h-4"></i></span>
                    <span class="truncate">Reports &amp; Exports</span>
                </a>

                <a href="<?php echo e(route('reports.periodic')); ?>" class="sidebar-link <?php echo e(request()->routeIs('reports.periodic*') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="file-bar-chart-2" class="w-4 h-4 text-teal-400"></i></span>
                    <span class="truncate">Periodic Reports</span>
                </a>

                <a href="<?php echo e(route('integrations.index')); ?>" class="sidebar-link <?php echo e(request()->routeIs('integrations.*') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="plug-zap" class="w-4 h-4"></i></span>
                    <span class="truncate">Integrations</span>
                </a>

                <a href="<?php echo e(route('notifications.settings')); ?>" class="sidebar-link <?php echo e(request()->routeIs('notifications.settings') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="bell-ring" class="w-4 h-4 text-indigo-400"></i></span>
                    <span class="truncate">Notification Settings</span>
                </a>

                <!-- Sales Head Controls -->
                <?php if($sidebarUser->isAdmin()): ?>
                <div class="sidebar-section-label pt-3 pb-1 px-2 text-[10px] font-bold uppercase tracking-widest text-slate-400/80">Sales Head Controls</div>

                <a href="<?php echo e(route('users.index')); ?>" class="sidebar-link <?php echo e(request()->routeIs('users.*') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="users-round" class="w-4 h-4"></i></span>
                    <span class="truncate">User Management</span>
                </a>

                <a href="<?php echo e(route('settings.index')); ?>" class="sidebar-link <?php echo e(request()->routeIs('settings.*') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="settings" class="w-4 h-4"></i></span>
                    <span class="truncate">System Settings</span>
                </a>

                <a href="<?php echo e(route('audit_logs.index')); ?>" class="sidebar-link <?php echo e(request()->routeIs('audit_logs.*') ? 'active' : ''); ?>">
                    <span class="sidebar-icon-tile"><i data-lucide="scroll-text" class="w-4 h-4"></i></span>
                    <span class="truncate">Activity &amp; Audit Logs</span>
                </a>
                <?php endif; ?>
            </nav>

            <!-- Compact User Profile & Mobile Quick Controls -->
            <div class="p-3 border-t border-white/10 bg-black/20 flex-shrink-0 space-y-2.5">
                <div class="lg:hidden space-y-2 pb-2.5 border-b border-white/10">
                    <div class="flex items-center justify-between gap-2">
                        <a href="<?php echo e(route('meetings.create')); ?>"
                           class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-[11px] font-bold bg-[#365CF5] text-white shadow-sm">
                            <i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i>
                            <span>Book Meeting</span>
                        </a>
                        <a href="<?php echo e(route('deals.create')); ?>"
                           class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-[11px] font-bold bg-emerald-600 text-white shadow-sm">
                            <i data-lucide="badge-dollar-sign" class="w-3.5 h-3.5"></i>
                            <span>Submit Deal</span>
                        </a>
                    </div>

                    <div role="group" aria-label="Mobile Theme Selection"
                         class="grid grid-cols-2 gap-1 p-1 rounded-xl bg-black/25 border border-white/10">
                        <button type="button" data-theme-select="light" data-theme-url="<?php echo e(route('theme.toggle')); ?>"
                                aria-pressed="<?php echo e($activeTheme === 'light' ? 'true' : 'false'); ?>"
                                class="theme-pill-btn py-1.5 px-2 rounded-lg inline-flex items-center justify-center gap-1 text-[11px] font-semibold transition-all cursor-pointer">
                            <i data-lucide="sun" class="w-3.5 h-3.5 text-amber-400"></i>
                            <span>Light</span>
                        </button>
                        <button type="button" data-theme-select="dark" data-theme-url="<?php echo e(route('theme.toggle')); ?>"
                                aria-pressed="<?php echo e($activeTheme === 'dark' ? 'true' : 'false'); ?>"
                                class="theme-pill-btn py-1.5 px-2 rounded-lg inline-flex items-center justify-center gap-1 text-[11px] font-semibold transition-all cursor-pointer">
                            <i data-lucide="moon" class="w-3.5 h-3.5 text-indigo-300"></i>
                            <span>Dark</span>
                        </button>
                    </div>
                </div>

                <a id="crm-sidebar-footer-card" href="<?php echo e(route('profile')); ?>" class="flex items-center gap-2.5 p-2 rounded-xl hover:bg-white/10 transition-colors">
                    <?php if (isset($component)) { $__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.avatar','data' => ['user' => $sidebarUser,'size' => 'md']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('avatar'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($sidebarUser),'size' => 'md']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b)): ?>
<?php $attributes = $__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b; ?>
<?php unset($__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b)): ?>
<?php $component = $__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b; ?>
<?php unset($__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b); ?>
<?php endif; ?>
                    <div class="min-w-0 flex-1">
                        <div class="text-[12.5px] font-bold text-white truncate leading-tight"><?php echo e($sidebarUser->clean_name); ?></div>
                        <div class="text-[10px] font-semibold text-[#7CA0FF] truncate mt-0.5">
                            <?php echo e($sidebarUser->isAdmin() ? 'Sales Head' : 'Sales Person'); ?> · PKT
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
                    <a href="<?php echo e(route('dashboard')); ?>" class="lg:hidden flex items-center gap-2.5 min-w-0">
                        <span class="w-8 h-8 rounded-xl bg-gradient-to-br from-[#365CF5] via-[#2748D6] to-[#13B8A6] flex items-center justify-center text-white shadow-sm flex-shrink-0">
                            <i data-lucide="layers" class="w-4 h-4"></i>
                        </span>
                        <span class="min-w-0">
                            <span class="block font-display font-extrabold text-sm tracking-tight leading-tight truncate" style="color: var(--text-primary);"><?php echo e($brandName); ?></span>
                            <span class="block text-[10px] font-semibold uppercase tracking-wider leading-tight truncate" style="color: var(--text-muted);"><?php echo e($sidebarUser->short_role_label); ?></span>
                        </span>
                    </a>
                    <div class="hidden lg:block min-w-0 flex-1">
                        <h1 class="font-display font-bold text-sm sm:text-base lg:text-lg tracking-tight truncate" style="color: var(--text-primary);">
                            <?php echo $__env->yieldContent('header_title', 'SalesCRM ArtxPro'); ?>
                        </h1>
                        <?php if (! empty(trim($__env->yieldContent('header_subtitle')))): ?>
                            <p class="text-xs truncate" style="color: var(--text-muted);"><?php echo $__env->yieldContent('header_subtitle'); ?></p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Header Actions -->
                <div class="flex items-center gap-1.5 sm:gap-2.5 flex-shrink-0">
                    <a href="<?php echo e(route('meetings.create')); ?>" class="hidden lg:inline-flex btn-primary text-xs py-2 px-3 whitespace-nowrap">
                        <i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i>
                        <span>Book Meeting</span>
                    </a>
                    <a href="<?php echo e(route('deals.create')); ?>" class="hidden xl:inline-flex btn-success text-xs py-2 px-3 whitespace-nowrap">
                        <i data-lucide="badge-dollar-sign" class="w-3.5 h-3.5"></i>
                        <span>Submit Deal</span>
                    </a>

                    <!-- Clean 2-Theme Switcher (Light | Dark ONLY) -->
                    <div id="crm-theme-switcher" role="group" aria-label="Theme Selection"
                         class="hidden lg:inline-flex items-center p-0.5 rounded-xl border crm-border crm-subtle gap-0.5">
                        <button type="button" data-theme-select="light" data-theme-url="<?php echo e(route('theme.toggle')); ?>"
                                aria-pressed="<?php echo e($activeTheme === 'light' ? 'true' : 'false'); ?>"
                                title="Light Theme" aria-label="Light Theme"
                                class="theme-pill-btn p-1.5 sm:px-2.5 sm:py-1.5 rounded-lg inline-flex items-center gap-1 text-[11px] font-semibold transition-all cursor-pointer">
                            <i data-lucide="sun" class="w-3.5 h-3.5 text-amber-500"></i>
                            <span class="hidden xl:inline">Light</span>
                        </button>
                        <button type="button" data-theme-select="dark" data-theme-url="<?php echo e(route('theme.toggle')); ?>"
                                aria-pressed="<?php echo e($activeTheme === 'dark' ? 'true' : 'false'); ?>"
                                title="Dark Theme" aria-label="Dark Theme"
                                class="theme-pill-btn p-1.5 sm:px-2.5 sm:py-1.5 rounded-lg inline-flex items-center gap-1 text-[11px] font-semibold transition-all cursor-pointer">
                            <i data-lucide="moon" class="w-3.5 h-3.5 text-indigo-400"></i>
                            <span class="hidden xl:inline">Dark</span>
                        </button>
                    </div>

                    <!-- Notifications Center Bell -->
                    <?php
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
                    ?>
                    <a href="<?php echo e(route('notifications.index')); ?>" id="crm-bell-link"
                       class="p-2 rounded-xl border crm-border hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors relative"
                       title="Notifications">
                        <i data-lucide="bell" class="w-[18px] h-[18px]" style="color: var(--text-secondary);"></i>
                        <span id="crm-bell-badge" data-count="<?php echo e($unreadCount); ?>"
                              class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 <?php echo e($unreadCount > 0 ? 'inline-flex' : 'hidden'); ?> items-center justify-center text-[10px] font-bold text-white bg-rose-500 rounded-full ring-2 ring-white dark:ring-[#111A2E]">
                            <?php echo e($unreadCount > 99 ? '99+' : $unreadCount); ?>

                        </span>
                    </a>

                    <div class="flex items-center gap-1.5 sm:gap-2 lg:pl-2.5 lg:border-l crm-border flex-shrink-0">
                        <a href="<?php echo e(route('profile')); ?>" class="hidden lg:flex items-center gap-2 hover:opacity-85 transition-opacity min-w-0">
                            <?php if (isset($component)) { $__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.avatar','data' => ['user' => $sidebarUser,'size' => 'sm']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('avatar'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['user' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($sidebarUser),'size' => 'sm']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b)): ?>
<?php $attributes = $__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b; ?>
<?php unset($__attributesOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b)): ?>
<?php $component = $__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b; ?>
<?php unset($__componentOriginal8ca5b43b8fff8bb34ab2ba4eb4bdd67b); ?>
<?php endif; ?>
                            <div class="hidden xl:block text-left leading-tight max-w-[165px]">
                                <div class="text-xs font-semibold truncate" style="color: var(--text-primary);"><?php echo e($sidebarUser->clean_name); ?></div>
                                <div class="mt-0.5"><span class="crm-role-pill crm-role-pill--xs <?php echo e(\App\Models\User::roleBadgeMeta($sidebarUser->role?->name, $sidebarUser->name)['pill_class']); ?>"><?php echo e($sidebarUser->short_role_label); ?></span></div>
                            </div>
                        </a>
                        <form action="<?php echo e(route('logout')); ?>" method="POST" class="inline flex-shrink-0">
                            <?php echo csrf_field(); ?>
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
                        <?php echo $__env->yieldContent('header_title', 'SalesCRM ArtxPro'); ?>
                    </h2>
                    <?php if (! empty(trim($__env->yieldContent('header_subtitle')))): ?>
                        <p class="text-[11px] truncate" style="color: var(--text-muted);"><?php echo $__env->yieldContent('header_subtitle'); ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Scrollable Content Canvas -->
            <main class="flex-1 overflow-y-auto overflow-x-hidden p-3 sm:p-5 lg:p-7">
                <div class="max-w-[1520px] mx-auto">
                    <!-- Unsubmitted / Forgotten Draft Daily Report Reminder Banner -->
                    <?php if($pendingDraftReports->isNotEmpty() && !request()->routeIs('daily_reports.show')): ?>
                        <?php $latestDraft = $pendingDraftReports->first(); ?>
                        <div class="mb-5 p-4 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-700/70 text-amber-950 dark:text-amber-100 flex flex-wrap items-center justify-between gap-3 shadow-xs">
                            <div class="flex items-center gap-3 min-w-0">
                                <span class="w-9 h-9 rounded-xl bg-amber-500/20 text-amber-600 dark:text-amber-400 flex items-center justify-center flex-shrink-0">
                                    <i data-lucide="clipboard-list" class="w-5 h-5"></i>
                                </span>
                                <div class="min-w-0">
                                    <div class="text-sm font-bold">
                                        Pending Daily EOD Report Draft (<?php echo e($latestDraft->report_date->format('D, M d, Y')); ?>)
                                        <?php if($pendingDraftReports->count() > 1): ?>
                                            <span class="text-xs font-semibold opacity-80">+ <?php echo e($pendingDraftReports->count() - 1); ?> older draft(s)</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="text-xs opacity-85">Your automated end-of-day draft is saved — review, add any off-system activities, and submit to Sales Head.</div>
                                </div>
                            </div>
                            <a href="<?php echo e(route('daily_reports.show', $latestDraft->id)); ?>" class="btn-primary text-xs py-2 px-3.5 whitespace-nowrap">
                                <i data-lucide="send" class="w-3.5 h-3.5"></i> Review &amp; Submit Report
                            </a>
                        </div>
                    <?php endif; ?>

                    <!-- Flash Messages -->
                    <?php if(session('success')): ?>
                        <div class="mb-5 p-4 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/70 text-emerald-900 dark:text-emerald-200 flex items-center justify-between gap-3 shadow-xs animate-fade-up">
                            <div class="flex items-center gap-2.5">
                                <i data-lucide="check-circle-2" class="w-5 h-5 text-emerald-500 flex-shrink-0"></i>
                                <span class="text-sm font-medium"><?php echo e(session('success')); ?></span>
                            </div>
                            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-600/70 hover:text-emerald-800 dark:hover:text-emerald-100">
                                <i data-lucide="x" class="w-4 h-4"></i>
                            </button>
                        </div>
                    <?php endif; ?>

                    <?php if(session('info')): ?>
                        <div class="mb-5 p-4 rounded-xl bg-blue-50 dark:bg-blue-950/40 border border-blue-200 dark:border-blue-800/70 text-blue-900 dark:text-blue-200 flex items-center justify-between gap-3 shadow-xs animate-fade-up">
                            <div class="flex items-center gap-2.5">
                                <i data-lucide="info" class="w-5 h-5 text-[#365CF5] flex-shrink-0"></i>
                                <span class="text-sm font-medium"><?php echo e(session('info')); ?></span>
                            </div>
                            <button type="button" onclick="this.parentElement.remove()" class="text-blue-600/70 hover:text-blue-800 dark:hover:text-blue-100">
                                <i data-lucide="x" class="w-4 h-4"></i>
                            </button>
                        </div>
                    <?php endif; ?>

                    <?php if($errors->any()): ?>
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
                                <?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <li><?php echo e($error); ?></li>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <?php echo $__env->yieldContent('content'); ?>
                </div>
            </main>
        </div>
    </div>

    <!-- Deal Won Congratulations Modal (Shown ONLY when Client Payment Receipt closes a Deal!) -->
    <?php if(session('deal_won_congrats')): ?>
        <?php $congrats = session('deal_won_congrats'); ?>
        <div id="deal-won-congrats-modal" data-crm-modal role="dialog" aria-modal="true"
             class="fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-xs">
            <div class="crm-card max-w-md w-full p-6 text-center relative animate-fade-up border-2 border-emerald-400/60">
                <div class="w-16 h-16 mx-auto rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-500 flex items-center justify-center text-white shadow-lg shadow-emerald-500/30 mb-4">
                    <i data-lucide="party-popper" class="w-8 h-8"></i>
                </div>
                <span class="crm-badge badge-emerald mb-2"><?php echo e($congrats['client_type_label'] ?? 'Deal Won'); ?></span>
                <h2 class="font-display font-extrabold text-xl mt-1" style="color: var(--text-primary);">Congratulations! Deal Closed &amp; Won!</h2>
                <p class="text-sm mt-2" style="color: var(--text-secondary);">
                    Payment receipt verified for <strong><?php echo e($congrats['business_name'] ?? 'Client'); ?></strong>
                    — <strong class="text-emerald-600 dark:text-emerald-400"><?php echo e($congrats['amount'] ?? ''); ?></strong>.
                    Sales Head has been notified and the Client Project workspace is now active!
                </p>
                <div class="mt-5 flex items-center justify-center gap-2.5">
                    <?php if(!empty($congrats['project_url'])): ?>
                        <a href="<?php echo e($congrats['project_url']); ?>" class="btn-primary text-xs py-2.5 px-4">
                            <i data-lucide="briefcase" class="w-4 h-4"></i> Open Client Project
                        </a>
                    <?php endif; ?>
                    <button type="button" onclick="window.crmModal.close('deal-won-congrats-modal')" class="btn-secondary text-xs py-2.5 px-4 cursor-pointer">
                        Awesome!
                    </button>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Real-Time Bottom-Right Toast Container -->
    <div id="crm-toast-stack" aria-live="polite" aria-atomic="false"
         class="fixed bottom-4 right-4 z-[90] flex flex-col-reverse gap-3 w-[calc(100vw-2rem)] sm:w-[390px] max-w-[390px] pointer-events-none"></div>
    <script type="application/json" id="crm-notification-config"><?php echo json_encode($notifConfigPayload, 15, 512) ?></script>

    <?php echo $__env->yieldPushContent('scripts'); ?>
</body>
</html>
<?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/layouts/app.blade.php ENDPATH**/ ?>