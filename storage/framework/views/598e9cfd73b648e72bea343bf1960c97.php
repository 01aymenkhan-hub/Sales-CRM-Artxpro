<?php $__env->startSection('title', 'Calling Board'); ?>
<?php $__env->startSection('header_title', 'Sales Calling Board'); ?>
<?php $__env->startSection('header_subtitle', 'Switch between Kanban Board & List View, copy phone numbers, open WhatsApp, and book Online/Physical meetings'); ?>

<?php $__env->startSection('content'); ?>
<?php
    $isAdmin = auth()->user()->isAdmin();
    $colorAccentMap = [
        'slate' => '#64748B',
        'blue' => '#365CF5',
        'teal' => '#14B8A6',
        'emerald' => '#10B981',
        'amber' => '#F59E0B',
        'rose' => '#F43F5E',
        'purple' => '#8B5CF6',
        'indigo' => '#6366F1',
        'sky' => '#0EA5E9',
    ];
    $statusSelectColorMap = [
        'slate' => 'bg-slate-100 text-slate-800 border-slate-300 dark:bg-slate-800/80 dark:text-slate-100 dark:border-slate-600',
        'blue' => 'bg-blue-50 text-blue-800 border-blue-300 dark:bg-blue-950/70 dark:text-blue-200 dark:border-blue-700',
        'teal' => 'bg-teal-50 text-teal-800 border-teal-300 dark:bg-teal-950/70 dark:text-teal-200 dark:border-teal-700',
        'emerald' => 'bg-emerald-50 text-emerald-800 border-emerald-300 dark:bg-emerald-950/70 dark:text-emerald-200 dark:border-emerald-700',
        'amber' => 'bg-amber-50 text-amber-900 border-amber-300 dark:bg-amber-950/70 dark:text-amber-200 dark:border-amber-700',
        'rose' => 'bg-rose-50 text-rose-800 border-rose-300 dark:bg-rose-950/70 dark:text-rose-200 dark:border-rose-700',
        'purple' => 'bg-purple-50 text-purple-800 border-purple-300 dark:bg-purple-950/70 dark:text-purple-200 dark:border-purple-700',
        'indigo' => 'bg-indigo-50 text-indigo-800 border-indigo-300 dark:bg-indigo-950/70 dark:text-indigo-200 dark:border-indigo-700',
        'sky' => 'bg-sky-50 text-sky-800 border-sky-300 dark:bg-sky-950/70 dark:text-sky-200 dark:border-sky-700',
    ];
    $columnsMetaJson = $columns->mapWithKeys(fn($c) => [
        $c->id => [
            'id' => $c->id,
            'name' => $c->name,
            'color' => $c->color,
            'system_key' => $c->system_key,
            'is_book_meeting' => $c->isBookMeeting(),
        ],
    ]);
    $pinnedColumn = $columns->first(fn($c) => $c->isNewLeads()) ?? $columns->first();
    $scrollableColumns = $columns->reject(fn($c) => $pinnedColumn && $c->id === $pinnedColumn->id)->values();
?>

<div class="space-y-4">
    <!-- Top Toolbar: Filters, Sort By, View Board / View List, Full Preview & Admin Column Controls -->
    <div id="calling-toolbar-card" class="crm-filter-panel p-4 animate-fade-up">
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3">
            <form method="GET" action="<?php echo e(route('calling_board.index')); ?>" id="calling-filter-form" class="flex flex-wrap items-center gap-2 flex-1">
                <input type="hidden" name="view" id="filter-view-input" value="<?php echo e($activeView); ?>">
                <div class="relative w-full sm:w-auto sm:flex-1 sm:min-w-[180px] sm:max-w-[240px]">
                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                        <i data-lucide="search" class="w-4 h-4"></i>
                    </span>
                    <input type="text" name="search" value="<?php echo e(request('search')); ?>" placeholder="Search business, phone, city..." class="crm-input !pl-9 text-xs py-2">
                </div>

                <select name="category" class="crm-select !w-auto text-xs py-2 sm:max-w-[175px]" aria-label="Category Filter">
                    <option value="">All Categories</option>
                    <?php $__currentLoopData = $categories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cat): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($cat); ?>" <?php echo e(request('category') === $cat ? 'selected' : ''); ?>><?php echo e($cat); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>

                <select name="source_of_lead" class="crm-select !w-auto text-xs py-2" aria-label="Source of Lead Filter">
                    <option value="">Source of Lead</option>
                    <?php $__currentLoopData = \App\Models\Lead::SOURCE_OF_LEAD_OPTIONS; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $srcOpt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($srcOpt); ?>" <?php echo e(request('source_of_lead') === $srcOpt ? 'selected' : ''); ?>><?php echo e($srcOpt); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>

                <input type="date" name="date" value="<?php echo e(request('date')); ?>" class="crm-input !w-auto text-xs py-1.5" title="Filter by Date Added / Imported" aria-label="Date Filter">

                <select name="sort_by" class="crm-select !w-auto text-xs py-2" aria-label="Sort By" onchange="this.form.submit()">
                    <option value="">Sort By</option>
                    <option value="area" <?php echo e(request('sort_by') === 'area' ? 'selected' : ''); ?>>Area</option>
                    <option value="city" <?php echo e(request('sort_by') === 'city' ? 'selected' : ''); ?>>City</option>
                    <option value="country" <?php echo e(request('sort_by') === 'country' ? 'selected' : ''); ?>>Country</option>
                    <option value="source_of_lead" <?php echo e(request('sort_by') === 'source_of_lead' ? 'selected' : ''); ?>>Source of Lead</option>
                    <option value="industry" <?php echo e(request('sort_by') === 'industry' ? 'selected' : ''); ?>>Industry</option>
                </select>

                <?php if($isAdmin && $salesPersons->isNotEmpty()): ?>
                    <select name="sales_person_id" class="crm-select !w-auto text-xs py-2" aria-label="Sales Person Filter">
                        <option value="">All Sales Persons</option>
                        <?php $__currentLoopData = $salesPersons; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $sp): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($sp->id); ?>" <?php echo e(request('sales_person_id') == $sp->id ? 'selected' : ''); ?>><?php echo e($sp->clean_name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                <?php endif; ?>

                <button type="submit" class="btn-primary text-xs py-2">Filter</button>
                <?php if(request()->anyFilled(['search', 'category', 'source_of_lead', 'date', 'sort_by', 'sales_person_id'])): ?>
                    <a href="<?php echo e(route('calling_board.index', ['view' => $activeView])); ?>" class="btn-secondary text-xs py-2">Reset</a>
                <?php endif; ?>
            </form>

            <!-- View Switcher (View Board / View List) + Full Preview + Admin Add Column -->
            <div class="flex flex-wrap items-center gap-2 flex-shrink-0">
                <div class="inline-flex rounded-xl border crm-border p-0.5 crm-subtle" role="group" aria-label="Calling Workspace View">
                    <button type="button"
                            data-view-toggle="board"
                            onclick="switchCallingView('board')"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition-all cursor-pointer <?php echo e($activeView === 'board' ? 'gam-tab-active' : 'hover:text-[#365CF5]'); ?>">
                        <i data-lucide="kanban" class="w-3.5 h-3.5"></i>
                        <span>View Board</span>
                    </button>
                    <button type="button"
                            data-view-toggle="list"
                            onclick="switchCallingView('list')"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition-all cursor-pointer <?php echo e($activeView === 'list' ? 'gam-tab-active' : 'hover:text-[#365CF5]'); ?>">
                        <i data-lucide="list" class="w-3.5 h-3.5"></i>
                        <span>View List</span>
                    </button>
                </div>

                <button type="button"
                        id="enter-full-preview-btn"
                        onclick="enterFullPreview()"
                        class="btn-secondary text-xs py-2"
                        title="Expand active view to Full Preview">
                    <i data-lucide="maximize-2" class="w-3.5 h-3.5 text-[#365CF5]"></i>
                    <span>Full Preview</span>
                </button>

                <?php if($isAdmin): ?>
                    <button type="button" id="open-add-column-btn" class="btn-secondary text-xs py-2">
                        <i data-lucide="plus-circle" class="w-4 h-4 text-[#365CF5]"></i> Add Column
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Live Board Status / Error Feedback Strip -->
    <div id="board-feedback" class="hidden p-3.5 rounded-xl border text-xs font-medium items-center justify-between gap-3" role="status" aria-live="polite">
        <span id="board-feedback-text"></span>
        <button type="button" onclick="hideBoardFeedback()" class="opacity-70 hover:opacity-100">
            <i data-lucide="x" class="w-4 h-4"></i>
        </button>
    </div>

    <!-- Calling Workspace Shell (Expands cleanly into Full Preview while keeping Kanban & List View interactive) -->
    <div id="calling-workspace-shell" class="space-y-3">
        <!-- Minimal Full Preview Header Bar (Shown ONLY while Full Preview is active) -->
        <div id="full-preview-bar" class="hidden flex-wrap items-center justify-between gap-2 sm:gap-3 px-3 sm:px-4 py-2.5 rounded-2xl border crm-border shadow-sm flex-shrink-0" style="background-color: var(--bg-card);">
            <div class="flex items-center gap-3 min-w-0">
                <span class="font-display font-bold text-sm truncate" style="color: var(--text-primary);">Calling Workspace</span>
                <span class="crm-badge badge-blue !text-[10px]">Full Preview</span>
                <span class="text-xs hidden sm:inline" style="color: var(--text-muted);"><?php echo e($leads->count()); ?> lead(s)</span>
            </div>

            <div class="flex items-center gap-2 flex-shrink-0">
                <div class="inline-flex rounded-xl border crm-border p-0.5 crm-subtle" role="group" aria-label="Full Preview View Switcher">
                    <button type="button"
                            data-view-toggle="board"
                            onclick="switchCallingView('board')"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold transition-all cursor-pointer <?php echo e($activeView === 'board' ? 'gam-tab-active' : 'hover:text-[#365CF5]'); ?>">
                        <i data-lucide="kanban" class="w-3.5 h-3.5"></i>
                        <span>View Board</span>
                    </button>
                    <button type="button"
                            data-view-toggle="list"
                            onclick="switchCallingView('list')"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold transition-all cursor-pointer <?php echo e($activeView === 'list' ? 'gam-tab-active' : 'hover:text-[#365CF5]'); ?>">
                        <i data-lucide="list" class="w-3.5 h-3.5"></i>
                        <span>View List</span>
                    </button>
                </div>

                <button type="button"
                        id="exit-full-preview-btn"
                        onclick="exitFullPreview()"
                        class="btn-secondary text-xs py-1.5 px-3 border-[#365CF5]/40 text-[#365CF5]"
                        title="Exit Full Preview (Esc)">
                    <i data-lucide="minimize-2" class="w-3.5 h-3.5"></i>
                    <span>Exit Full Preview</span>
                </button>
            </div>
        </div>

        <!-- VIEW 1: Asana-Style Kanban Board (Fixed Left New Leads Column + Scrollable Status Columns) -->
        <div id="calling-board-layout"
             class="<?php echo e($activeView === 'board' ? 'flex' : 'hidden'); ?> flex-col md:flex-row gap-4 items-stretch flex-1 min-h-0"
             style="min-height: calc(100vh - 260px);">
            <?php if($pinnedColumn): ?>
                <div id="calling-board-pinned" class="flex-shrink-0 md:pr-4 md:border-r crm-border flex">
                    <?php echo $__env->make('calling_board.partials.column', ['col' => $pinnedColumn, 'isPinned' => true], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                </div>
            <?php endif; ?>

            <div id="calling-board-scroll-wrap" class="flex-1 min-w-0 flex flex-col min-h-0">
                <div id="calling-board-scroll" class="flex gap-4 overflow-x-auto pb-3 items-stretch flex-1 min-h-0">
                    <?php $__currentLoopData = $scrollableColumns; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $col): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <?php echo $__env->make('calling_board.partials.column', ['col' => $col, 'isPinned' => false], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            </div>
        </div>

        <!-- VIEW 2: Two-Column Calling List View (Lead | Status) -->
        <div id="calling-list-view"
             class="<?php echo e($activeView === 'list' ? 'flex' : 'hidden'); ?> flex-col crm-card overflow-hidden flex-1 min-h-0">
            <div id="calling-list-scroll" class="overflow-auto flex-1 min-h-0 max-h-[calc(100vh-265px)]">
                <table class="crm-table">
                    <thead class="sticky top-0 z-10" style="background-color: var(--bg-card);">
                        <tr>
                            <th>Lead</th>
                            <th class="w-36 sm:w-56 md:w-64 text-right">Status</th>
                        </tr>
                    </thead>
                    <tbody id="calling-list-tbody">
                        <?php $__empty_1 = true; $__currentLoopData = $leads; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $lead): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <?php
                                $leadCol = $leadColumnMap[$lead->id] ?? $pinnedColumn;
                                $isLockedBm = $leadCol && $leadCol->isBookMeeting();
                                $selectColorClass = $statusSelectColorMap[$leadCol?->color ?? 'slate'] ?? $statusSelectColorMap['slate'];
                            ?>
                            <tr class="calling-list-row hover:bg-slate-50/70 dark:hover:bg-slate-800/35 transition-colors"
                                data-list-lead-id="<?php echo e($lead->id); ?>"
                                data-column-id="<?php echo e($leadCol?->id); ?>">
                                <td class="py-3">
                                    <div class="flex flex-col items-start gap-1 min-w-0">
                                        <button type="button"
                                                onclick="openLeadPanel(<?php echo e($lead->id); ?>)"
                                                class="font-display font-bold text-sm text-left hover:text-[#365CF5] transition-colors cursor-pointer"
                                                style="color: var(--text-primary);">
                                            <?php echo e($lead->business_name); ?>

                                        </button>
                                        <button type="button"
                                                data-copy-phone="<?php echo e($lead->phone); ?>"
                                                onclick="copyPhoneNumber(event, this)"
                                                class="group/copy inline-flex items-center gap-1.5 font-mono text-xs py-0.5 px-1.5 -ml-1.5 rounded-md transition-colors hover:bg-[#365CF5]/[0.08] hover:text-[#365CF5] cursor-pointer"
                                                style="color: var(--text-secondary);"
                                                title="Click to copy phone number">
                                            <span><?php echo e($lead->phone); ?></span>
                                            <span data-copied-pill class="hidden text-[10px] font-sans font-bold px-1.5 py-0.5 rounded-md bg-emerald-500/15 text-emerald-600 dark:text-emerald-400">
                                                Copied
                                            </span>
                                            <span data-copy-icon class="text-slate-400 group-hover/copy:text-[#365CF5] transition-colors">
                                                <i data-lucide="copy" class="w-3.5 h-3.5"></i>
                                            </span>
                                        </button>
                                    </div>
                                </td>
                                <td class="py-3 text-right">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <span data-list-lock-icon class="<?php echo e($isLockedBm ? 'inline-flex' : 'hidden'); ?> items-center text-emerald-600 dark:text-emerald-400" title="Locked in Book Meeting">
                                            <i data-lucide="lock" class="w-3.5 h-3.5"></i>
                                        </span>
                                        <select class="list-status-select rounded-xl border px-3 py-1.5 text-xs font-semibold transition-colors focus:outline-none focus:ring-2 focus:ring-[#365CF5]/35 <?php echo e($selectColorClass); ?> <?php echo e($isLockedBm ? 'opacity-90 cursor-not-allowed' : 'cursor-pointer'); ?>"
                                                data-lead-id="<?php echo e($lead->id); ?>"
                                                data-prev-col="<?php echo e($leadCol?->id); ?>"
                                                aria-label="Calling status for <?php echo e($lead->business_name); ?>"
                                                <?php echo e($isLockedBm ? 'disabled' : ''); ?>

                                                onchange="handleListStatusChange(this)">
                                            <?php $__currentLoopData = $columns; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $colOpt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                <option value="<?php echo e($colOpt->id); ?>"
                                                        data-color="<?php echo e($colOpt->color); ?>"
                                                        class="bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100"
                                                        <?php echo e($leadCol && $leadCol->id === $colOpt->id ? 'selected' : ''); ?>>
                                                    <?php echo e($colOpt->name); ?>

                                                </option>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                        </select>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <tr>
                                <td colspan="2" class="text-center py-12 text-xs" style="color: var(--text-muted);">
                                    No leads match the current filters.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Asana-Inspired Right-Side Slide-Over Details Panel (Sits cleanly ABOVE Full Preview: backdrop z-50, drawer z-[55]) -->
<div id="lead-drawer-backdrop"
     class="fixed inset-0 bg-slate-950/45 backdrop-blur-[1px] z-50 hidden opacity-0 transition-opacity duration-200"
     onclick="closeLeadPanel()"></div>

<aside id="lead-detail-drawer"
       aria-hidden="true"
       class="fixed inset-y-0 right-0 z-[55] w-full max-w-xl border-l crm-border shadow-2xl transform translate-x-full transition-transform duration-200 ease-out flex flex-col"
       style="background-color: var(--bg-card);">
    <!-- Drawer Header -->
    <div class="px-4 py-3.5 sm:px-5 sm:py-4 border-b crm-border flex items-start justify-between gap-3 flex-shrink-0">
        <div class="min-w-0 flex-1">
            <div class="flex items-center gap-2 flex-wrap">
                <h2 id="drawer-business-name" class="font-display font-extrabold text-lg truncate" style="color: var(--text-primary);">Loading lead...</h2>
                <span id="drawer-column-badge" class="crm-badge badge-blue !text-[10px]"></span>
            </div>
            <div id="drawer-client-subtitle" class="hidden text-xs mt-0.5 font-medium" style="color: var(--text-secondary);"></div>
            <div class="mt-1.5 flex items-center gap-2.5 flex-wrap text-xs">
                <button type="button"
                        id="drawer-copy-phone-btn"
                        onclick="copyPhoneNumber(event, this)"
                        data-copy-phone=""
                        class="inline-flex items-center gap-1.5 font-mono font-semibold text-[#365CF5] hover:underline cursor-pointer"
                        title="Copy primary phone number">
                    <i data-lucide="phone" class="w-3.5 h-3.5"></i>
                    <span id="drawer-phone-text"></span>
                    <i data-lucide="copy" class="w-3.5 h-3.5 opacity-75"></i>
                </button>
                <span data-copied-pill class="hidden text-[10px] font-bold px-1.5 py-0.5 rounded-md bg-emerald-500/15 text-emerald-600 dark:text-emerald-400">
                    Copied
                </span>
                <button type="button"
                        id="drawer-log-call-toggle"
                        onclick="toggleDrawerCallForm()"
                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg border border-blue-200 dark:border-blue-800 bg-blue-50/70 dark:bg-blue-950/30 text-[11px] font-semibold text-[#365CF5] dark:text-blue-300 hover:bg-[#365CF5] hover:text-white transition-colors cursor-pointer">
                    <i data-lucide="phone-outgoing" class="w-3 h-3"></i>
                    <span>Log Call</span>
                </button>
                <a id="drawer-whatsapp-link" href="#"
                   class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg border border-emerald-200 dark:border-emerald-800 bg-emerald-50/70 dark:bg-emerald-950/30 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300 hover:bg-emerald-600 hover:text-white transition-colors">
                    <i data-lucide="message-circle" class="w-3 h-3"></i>
                    <span>WhatsApp</span>
                </a>
                <a id="drawer-book-full-link" href="#"
                   class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50/70 dark:bg-amber-950/30 text-[11px] font-semibold text-amber-700 dark:text-amber-300 hover:bg-amber-600 hover:text-white transition-colors">
                    <i data-lucide="calendar-plus" class="w-3 h-3"></i>
                    <span>Book Meeting</span>
                </a>
                <a id="drawer-profile-link" href="#" class="text-[11px] font-semibold hover:text-[#365CF5] inline-flex items-center gap-1" style="color: var(--text-muted);">
                    <span>Full Profile</span>
                    <i data-lucide="external-link" class="w-3 h-3"></i>
                </a>
                <button type="button"
                        id="drawer-add-dnc-btn"
                        onclick="toggleDrawerDncForm()"
                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg border border-rose-200 dark:border-rose-900 bg-rose-50/70 dark:bg-rose-950/30 text-[11px] font-semibold text-rose-600 dark:text-rose-400 hover:bg-rose-600 hover:text-white transition-colors cursor-pointer">
                    <i data-lucide="shield-ban" class="w-3 h-3"></i>
                    <span>Add to DNC</span>
                </button>
            </div>
            <!-- Saved Secondary Numbers Bar -->
            <div id="drawer-header-extra-phones" class="hidden mt-2 flex flex-wrap items-center gap-1.5 text-[11px]"></div>
        </div>
        <button type="button"
                onclick="closeLeadPanel()"
                class="p-2 rounded-xl border crm-border hover:bg-slate-100 dark:hover:bg-slate-800 transition flex-shrink-0"
                aria-label="Close details panel">
            <i data-lucide="x" class="w-4 h-4"></i>
        </button>
    </div>

    <!-- Drawer Scrollable Body -->
    <div id="drawer-body" class="flex-1 overflow-y-auto p-4 sm:p-5 space-y-5">
        <div id="drawer-loading" class="py-12 text-center text-xs font-semibold text-[#365CF5] animate-pulse">
            Loading lead details...
        </div>

        <div id="drawer-content" class="hidden space-y-5">
            <!-- Quick Column Move Bar (Synchronized with Kanban & List View; Locked when in Book Meeting) -->
            <div class="p-3.5 rounded-xl crm-subtle border crm-border flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                <div class="text-xs">
                    <span class="text-[10px] font-bold uppercase tracking-wider block" style="color: var(--text-muted);">Calling Status</span>
                    <span id="drawer-lead-status-text" class="font-semibold"></span>
                    <span id="drawer-book-meeting-lock-note" class="hidden mt-0.5 text-[11px] font-semibold text-emerald-600 dark:text-emerald-400 flex items-center gap-1">
                        <i data-lucide="lock" class="w-3 h-3"></i> Locked in Book Meeting
                    </span>
                </div>
                <div class="flex items-center gap-2">
                    <label for="drawer-column-select" class="text-[11px] font-semibold" style="color: var(--text-muted);">Move to:</label>
                    <select id="drawer-column-select" class="crm-select !w-auto text-xs py-1.5" onchange="moveLeadFromDrawer(this.value)">
                        <?php $__currentLoopData = $columns; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $colOption): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($colOption->id); ?>"><?php echo e($colOption->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
            </div>

            <!-- Compact Prospect Snapshot -->
            <div id="drawer-meta-grid" class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 text-xs"></div>

            <!-- Inline Drawer Feedback -->
            <div id="drawer-feedback" class="hidden p-3 rounded-xl border text-xs font-medium"></div>

            <!-- Quick Inline Log Call Panel -->
            <section id="drawer-call-section" class="hidden p-4 rounded-2xl border border-[#365CF5]/35 bg-[#365CF5]/[0.04] dark:bg-[#365CF5]/10 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="font-display font-bold text-sm flex items-center gap-1.5 text-[#365CF5] dark:text-blue-300">
                        <i data-lucide="phone-outgoing" class="w-4 h-4"></i> Log Phone Call
                    </h3>
                    <button type="button" onclick="toggleDrawerCallForm(false)" class="p-1 rounded-lg hover:bg-slate-200/60 dark:hover:bg-slate-800">
                        <i data-lucide="x" class="w-3.5 h-3.5"></i>
                    </button>
                </div>
                <form id="drawer-call-form" class="space-y-3">
                    <div>
                        <label for="drawer_call_outcome" class="crm-label">Call Outcome</label>
                        <input type="text" id="drawer_call_outcome" name="outcome" placeholder="e.g., Connected, Voicemail, No Answer, Callback Requested" class="crm-input text-xs">
                    </div>
                    <div>
                        <label for="drawer_call_notes" class="crm-label">Call Summary <span class="text-rose-500">*</span></label>
                        <textarea id="drawer_call_notes" name="notes" rows="2" required placeholder="Summarize what happened on the call..." class="crm-input text-xs"></textarea>
                    </div>
                    <div class="flex items-center justify-end gap-2">
                        <button type="button" onclick="toggleDrawerCallForm(false)" class="btn-secondary text-xs py-1.5">Cancel</button>
                        <button type="submit" id="drawer-call-submit-btn" class="btn-primary text-xs py-1.5">
                            <i data-lucide="check" class="w-3.5 h-3.5"></i> Save Call Log
                        </button>
                    </div>
                </form>
            </section>

            <!-- Inline Add to Global DNC Confirmation Panel -->
            <section id="drawer-dnc-section" class="hidden p-4 rounded-2xl border border-rose-300 dark:border-rose-800/80 bg-rose-50/60 dark:bg-rose-950/25 space-y-3">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <h3 class="font-display font-bold text-sm flex items-center gap-1.5 text-rose-600 dark:text-rose-400">
                            <i data-lucide="shield-ban" class="w-4 h-4"></i> Add to Global DNC Registry
                        </h3>
                        <p class="text-[11px] mt-0.5" style="color: var(--text-secondary);">
                            Immediately blocks all prospecting and imports CRM-wide. Only an Admin can remove it with a mandatory audit reason.
                        </p>
                    </div>
                    <button type="button" onclick="toggleDrawerDncForm(false)" class="p-1 rounded-lg hover:bg-rose-100 dark:hover:bg-rose-900/40 text-rose-500">
                        <i data-lucide="x" class="w-3.5 h-3.5"></i>
                    </button>
                </div>

                <form id="drawer-dnc-form" class="space-y-3">
                    <div>
                        <label for="drawer_dnc_reason" class="crm-label">Mandatory Reason <span class="text-rose-500">*</span></label>
                        <textarea id="drawer_dnc_reason" name="reason" rows="2" required minlength="5" placeholder="Explain why this contact requested Do Not Contact..." class="crm-input text-xs"></textarea>
                    </div>
                    <div class="flex items-center justify-end gap-2">
                        <button type="button" onclick="toggleDrawerDncForm(false)" class="btn-secondary text-xs py-1.5">Cancel</button>
                        <button type="submit" id="drawer-dnc-submit-btn" class="btn-danger text-xs py-1.5">
                            <i data-lucide="shield-ban" class="w-3.5 h-3.5"></i> Confirm Global DNC
                        </button>
                    </div>
                </form>
            </section>

            <!-- SECTION A: Interested Lead Details (Client Name, Primary + Additional Phone Numbers, Response, Callback, Document, Notes) -->
            <section id="drawer-interested-section" class="hidden p-4 rounded-2xl border border-teal-500/35 bg-teal-50/40 dark:bg-teal-950/20 space-y-4">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <h3 class="font-display font-bold text-sm flex items-center gap-2 text-teal-700 dark:text-teal-300">
                            <i data-lucide="sparkles" class="w-4 h-4"></i> Interested Lead Details
                        </h3>
                        <p class="text-[11px] mt-0.5" style="color: var(--text-muted);">Save client contact details, additional phone numbers, response, and follow-up schedule.</p>
                    </div>
                </div>

                <form id="interested-details-form" class="space-y-3.5" enctype="multipart/form-data">
                    <!-- Client Name & Phone Numbers (Primary + Plus Button for Secondary Numbers) -->
                    <div class="p-3 rounded-xl border crm-border space-y-3" style="background-color: var(--bg-card);">
                        <div>
                            <label for="int_client_name" class="crm-label">Client Name</label>
                            <input type="text" id="int_client_name" name="client_name" maxlength="255" placeholder="Decision maker / contact person's full name" class="crm-input text-xs">
                        </div>

                        <div class="space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <label class="crm-label !mb-0">Phone Numbers</label>
                                <button type="button"
                                        id="add-extra-phone-btn"
                                        onclick="appendAdditionalPhoneInput()"
                                        class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-teal-500/40 bg-teal-500/10 text-teal-700 dark:text-teal-300 text-[11px] font-bold hover:bg-teal-500 hover:text-white transition-colors cursor-pointer"
                                        title="Attach an additional phone number to this lead">
                                    <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                                    <span>Add Number</span>
                                </button>
                            </div>

                            <!-- Existing Primary Phone (Read-only display) -->
                            <div class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl crm-subtle border crm-border text-xs">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="crm-badge badge-blue !text-[9px] !py-0.5 !px-1.5">Primary</span>
                                    <span id="int-primary-phone-display" class="font-mono font-semibold truncate"></span>
                                </div>
                                <button type="button" id="int-copy-primary-btn" data-copy-phone="" onclick="copyPhoneNumber(event, this)" class="text-[11px] text-[#365CF5] hover:underline flex items-center gap-1 cursor-pointer flex-shrink-0">
                                    <span data-copied-pill class="hidden text-emerald-600 dark:text-emerald-400 font-bold">Copied</span>
                                    <span data-copy-icon><i data-lucide="copy" class="w-3.5 h-3.5"></i></span>
                                </button>
                            </div>

                            <!-- Existing Saved Additional Numbers -->
                            <div id="int-saved-phones-list" class="space-y-1.5"></div>

                            <!-- Dynamic Inputs for Newly Added Secondary Phone Numbers -->
                            <div id="int-new-phones-container" class="space-y-2"></div>
                            <p class="text-[10px]" style="color: var(--text-muted);">
                                All additional numbers are normalized and checked for duplicates across all Bookers and leads.
                            </p>
                        </div>
                    </div>

                    <div>
                        <label for="int_customer_response" class="crm-label">Customer's Response <span class="text-rose-500">*</span></label>
                        <textarea id="int_customer_response" name="customer_response" rows="3" required placeholder="Summarize what the prospect said, their interest level, and requirements..." class="crm-input text-xs"></textarea>
                    </div>

                    <div>
                        <label for="int_callback_at" class="crm-label">Callback Date &amp; Time <span class="text-[11px] font-normal" style="color: var(--text-muted);">(Optional · <?php echo e($viewerTzLabel); ?>)</span></label>
                        <input type="datetime-local" id="int_callback_at" name="callback_at" class="crm-input text-xs">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="int_document" class="crm-label">Upload Document <span class="text-[11px] font-normal" style="color: var(--text-muted);">(Optional)</span></label>
                            <input type="file" id="int_document" name="document" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png,.zip" class="crm-input text-xs py-1.5">
                        </div>
                        <div>
                            <label for="int_document_link" class="crm-label">Or Document Link <span class="text-[11px] font-normal" style="color: var(--text-muted);">(Optional URL)</span></label>
                            <input type="url" id="int_document_link" name="document_link" placeholder="https://docs.google.com/..." class="crm-input text-xs">
                        </div>
                    </div>

                    <div>
                        <label for="int_notes" class="crm-label">Notes <span class="text-[11px] font-normal" style="color: var(--text-muted);">(Optional)</span></label>
                        <textarea id="int_notes" name="notes" rows="2" placeholder="Additional context or internal notes..." class="crm-input text-xs"></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-1">
                        <button type="button" onclick="closeLeadPanel()" class="btn-secondary text-xs py-2">Close</button>
                        <button type="submit" id="int-save-btn" class="btn-primary text-xs py-2">
                            <i data-lucide="save" class="w-3.5 h-3.5"></i> Save Interested Details
                        </button>
                    </div>
                </form>
            </section>

            <!-- SECTION B: Book Meeting Panel (Booking Form until created; Meeting Details + Reschedule & Cancel after creation) -->
            <section id="drawer-book-meeting-section" class="hidden p-4 rounded-2xl border border-[#365CF5]/35 bg-[#365CF5]/[0.04] dark:bg-[#365CF5]/10 space-y-4">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <h3 class="font-display font-bold text-sm flex items-center gap-2 text-[#365CF5] dark:text-blue-300">
                            <i data-lucide="calendar-plus" class="w-4 h-4"></i>
                            <span id="bm-section-heading">Book First Client Consultation</span>
                        </h3>
                        <p id="bm-section-subtitle" class="text-[11px] mt-0.5" style="color: var(--text-muted);">
                            Checks live Sales Head (mandatory) &amp; Sales Person availability across schedules. Need a Physical meeting with Google Maps or external invitees? Use "Book Meeting" above.
                        </p>
                    </div>
                    <span class="crm-badge badge-emerald !text-[10px] flex-shrink-0">
                        <i data-lucide="lock" class="w-3 h-3"></i> Locked
                    </span>
                </div>

                <div id="bm-restriction-alert" class="hidden p-3 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-xs text-rose-800 dark:text-rose-200 font-medium"></div>

                <!-- Post-Booking Details + Reschedule & Cancel Actions (Shown after a meeting is created) -->
                <div id="bm-booked-meetings-panel" class="hidden space-y-3"></div>

                <!-- Booking Form (Shown until a meeting is created) -->
                <form id="drawer-booking-form" class="space-y-3.5">
                    <input type="hidden" id="bm_lead_id" name="lead_id" value="">
                    <input type="hidden" id="bm_closer_id" name="closer_id" value="">
                    <input type="hidden" id="bm_assign_sales_head" name="assign_sales_head" value="0">

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="bm_meeting_date" class="crm-label">Meeting Date <span class="text-rose-500">*</span></label>
                            <input type="date" id="bm_meeting_date" name="meeting_date" value="<?php echo e(now()->addDay()->format('Y-m-d')); ?>" min="<?php echo e(now()->format('Y-m-d')); ?>" required class="crm-input text-xs" onchange="drawerCheckAvailability()">
                        </div>
                        <div>
                            <label for="bm_meeting_time" class="crm-label">Start Time (Client Local) <span class="text-rose-500">*</span></label>
                            <input type="time" id="bm_meeting_time" name="meeting_time" value="10:00" required class="crm-input text-xs" onchange="drawerCheckAvailability()">
                            <span class="text-[10px] block mt-0.5" style="color: var(--text-muted);">Duration: <?php echo e($defaultDuration); ?> mins</span>
                        </div>
                    </div>

                    <div>
                        <label for="bm_client_timezone" class="crm-label">Client IANA Timezone <span class="text-rose-500">*</span></label>
                        <select id="bm_client_timezone" name="client_timezone" required class="crm-select text-xs" onchange="drawerCheckAvailability()">
                            <?php echo $__env->make('partials.timezone-options', ['selected' => 'Asia/Karachi'], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
                        </select>
                    </div>

                    <!-- Viewer Local Time Preview -->
                    <div id="bm-viewer-tz-preview" class="hidden flex-wrap items-center justify-between gap-2 p-2.5 rounded-xl border crm-border text-[11px]" style="background-color: var(--bg-card);">
                        <span style="color: var(--text-secondary);">
                            Your Time (<strong><?php echo e($viewerTzLabel); ?></strong>):
                            <strong id="bm-viewer-tz-time" class="text-[#365CF5] dark:text-blue-400"></strong>
                        </span>
                        <span id="bm-availability-badge" class="crm-badge badge-slate !text-[10px]"></span>
                    </div>

                    <!-- Choose Closer / Sales Head Fallback Selector -->
                    <div class="space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <label class="crm-label !mb-0">Choose Sales Person / Assignee (Sales Head Included)</label>
                            <button type="button" onclick="drawerCheckAvailability()" class="text-[11px] font-semibold text-[#365CF5] hover:underline inline-flex items-center gap-1">
                                <i data-lucide="refresh-cw" class="w-3 h-3"></i> Refresh
                            </button>
                        </div>

                        <div id="bm-availability-loading" class="hidden py-3 px-3 rounded-xl crm-subtle border crm-border text-center text-xs font-semibold text-[#365CF5] animate-pulse">
                            Checking Closer availability across timezones...
                        </div>

                        <div id="bm-availability-message" class="hidden text-xs p-2.5 rounded-xl"></div>

                        <!-- Sales Head Auto-Fallback Banner Card -->
                        <div id="bm-sales-head-fallback-card" class="hidden p-3 rounded-xl border border-amber-400/70 bg-amber-50 dark:bg-amber-950/40 text-xs space-y-1"></div>

                        <div id="bm-closer-list" class="space-y-2 max-h-56 overflow-y-auto pr-0.5"></div>
                    </div>

                    <div class="grid grid-cols-1 gap-3">
                        <div>
                            <label for="bm_agenda" class="crm-label">Meeting Agenda</label>
                            <input type="text" id="bm_agenda" name="agenda" value="Introductory Discovery & Needs Assessment" class="crm-input text-xs">
                        </div>
                        <div>
                            <label for="bm_notes" class="crm-label">Briefing Notes for Sales Head &amp; Team</label>
                            <textarea id="bm_notes" name="notes" rows="2" placeholder="Pain points, goals, budget context..." class="crm-input text-xs"></textarea>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-1">
                        <button type="button" onclick="closeLeadPanel()" class="btn-secondary text-xs py-2">Close</button>
                        <button type="submit" id="bm-submit-btn" disabled class="btn-primary text-xs py-2 disabled:opacity-50 disabled:cursor-not-allowed">
                            <i data-lucide="calendar-check" class="w-3.5 h-3.5"></i> Confirm &amp; Book Meeting
                        </button>
                    </div>
                </form>
            </section>

            <!-- SECTION C: Saved Interested Summary (when viewing a lead in other columns) -->
            <section id="drawer-saved-summary" class="hidden p-4 rounded-2xl crm-subtle border crm-border space-y-2.5 text-xs"></section>

            <!-- Scheduled Meetings List (Strictly no join URLs for Bookers) -->
            <section id="drawer-meetings-section" class="space-y-2.5">
                <h3 class="font-display font-bold text-xs uppercase tracking-wider" style="color: var(--text-muted);">Scheduled Meetings</h3>
                <div id="drawer-meetings-list" class="space-y-2 text-xs"></div>
            </section>

            <!-- Attached Documents -->
            <section id="drawer-documents-section" class="space-y-2.5">
                <h3 class="font-display font-bold text-xs uppercase tracking-wider" style="color: var(--text-muted);">Attached Documents</h3>
                <div id="drawer-documents-list" class="space-y-2 text-xs"></div>
            </section>

            <!-- Calling & Activity History -->
            <section class="space-y-2.5">
                <h3 class="font-display font-bold text-xs uppercase tracking-wider" style="color: var(--text-muted);">Activity History</h3>
                <div id="drawer-activities-list" class="space-y-2 text-xs"></div>
            </section>
        </div>
    </div>
</aside>

<?php if($isAdmin): ?>
<!-- Admin Modal: Add Column -->
<div id="addColumnModal" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs z-[60] hidden items-center justify-center p-4">
    <div class="crm-card max-w-md w-full p-6 animate-fade-up space-y-4">
        <div class="flex items-center justify-between pb-3 border-b crm-border">
            <h3 class="font-display font-bold text-base">Add Calling Board Column</h3>
            <button type="button" onclick="closeColumnModal('addColumnModal')" class="p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
        <form id="add-column-form" class="space-y-3.5">
            <div>
                <label for="new_column_name" class="crm-label">Column Name <span class="text-rose-500">*</span></label>
                <input type="text" id="new_column_name" name="name" required maxlength="80" placeholder="e.g., WhatsApp Sent, Follow-Up Later" class="crm-input text-xs">
            </div>
            <div>
                <label for="new_column_color" class="crm-label">Accent Color</label>
                <select id="new_column_color" name="color" class="crm-select text-xs">
                    <?php $__currentLoopData = \App\Models\CallingBoardColumn::COLOR_OPTIONS; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cOpt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($cOpt); ?>" <?php echo e($cOpt === 'blue' ? 'selected' : ''); ?>><?php echo e(ucfirst($cOpt)); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeColumnModal('addColumnModal')" class="btn-secondary text-xs">Cancel</button>
                <button type="submit" class="btn-primary text-xs">Create Column</button>
            </div>
        </form>
    </div>
</div>

<!-- Admin Modal: Rename Column -->
<div id="renameColumnModal" class="fixed inset-0 bg-slate-950/60 backdrop-blur-xs z-[60] hidden items-center justify-center p-4">
    <div class="crm-card max-w-md w-full p-6 animate-fade-up space-y-4">
        <div class="flex items-center justify-between pb-3 border-b crm-border">
            <h3 class="font-display font-bold text-base">Rename Calling Column</h3>
            <button type="button" onclick="closeColumnModal('renameColumnModal')" class="p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
        <p class="text-xs" style="color: var(--text-muted);">
            Renaming preserves all existing lead assignments and keeps built-in Interested / Book Meeting actions intact.
        </p>
        <form id="rename-column-form" class="space-y-3.5">
            <input type="hidden" id="rename_column_id" value="">
            <div>
                <label for="rename_column_name" class="crm-label">Column Label <span class="text-rose-500">*</span></label>
                <input type="text" id="rename_column_name" name="name" required maxlength="80" class="crm-input text-xs">
            </div>
            <div>
                <label for="rename_column_color" class="crm-label">Accent Color</label>
                <select id="rename_column_color" name="color" class="crm-select text-xs">
                    <?php $__currentLoopData = \App\Models\CallingBoardColumn::COLOR_OPTIONS; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cOpt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($cOpt); ?>"><?php echo e(ucfirst($cOpt)); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeColumnModal('renameColumnModal')" class="btn-secondary text-xs">Cancel</button>
                <button type="submit" class="btn-primary text-xs">Save Changes</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
<script>
const BOARD_CONFIG = {
    csrf: document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
    leadShowUrl: "<?php echo e(route('calling_board.lead.show', ['lead' => '__ID__'])); ?>",
    leadMoveUrl: "<?php echo e(route('calling_board.lead.move', ['lead' => '__ID__'])); ?>",
    leadInterestedUrl: "<?php echo e(route('calling_board.lead.interested', ['lead' => '__ID__'])); ?>",
    leadLogCallUrl: "<?php echo e(route('calling_board.lead.log_call', ['lead' => '__ID__'])); ?>",
    leadPhoneCopyUrl: "<?php echo e(route('calling_board.lead.phone_copy', ['lead' => '__ID__'])); ?>",
    availabilityUrl: "<?php echo e(route('meetings.check_availability')); ?>",
    meetingStoreUrl: "<?php echo e(route('meetings.store')); ?>",
    meetingCancelUrl: "<?php echo e(route('meetings.cancel', ['meeting' => '__ID__'])); ?>",
    dncStoreUrl: "<?php echo e(route('dnc.store')); ?>",
    columnStoreUrl: "<?php echo e($isAdmin ? route('calling_board.columns.store') : ''); ?>",
    columnUpdateUrl: "<?php echo e($isAdmin ? route('calling_board.columns.update', ['column' => '__ID__']) : ''); ?>",
    columnReorderUrl: "<?php echo e($isAdmin ? route('calling_board.columns.reorder') : ''); ?>",
    defaultDuration: <?php echo e((int) $defaultDuration); ?>,
    isAdmin: <?php echo e($isAdmin ? 'true' : 'false'); ?>,
    initialView: "<?php echo e($activeView); ?>",
    columnsMeta: <?php echo json_encode($columnsMetaJson, 15, 512) ?>,
    statusSelectColorMap: <?php echo json_encode($statusSelectColorMap, 15, 512) ?>,
};

let currentView = BOARD_CONFIG.initialView || 'board';
let isFullPreview = false;
let draggedCard = null;
let activeLeadId = null;
let activePanelData = null;
let savedBoardScrollLeft = 0;
let savedColumnScrollTops = {};
let savedListScrollTop = 0;
let savedMainScrollTop = 0;
let bmClosersCache = [];
let bmSelectedCloserId = null;
let bmSalesHeadFallback = false;
let pendingRemovedPhoneIds = [];

function esc(v) {
    return String(v ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function showBoardFeedback(message, type = 'success') {
    const box = document.getElementById('board-feedback');
    const text = document.getElementById('board-feedback-text');
    if (!box || !text) return;

    box.className = 'p-3.5 rounded-xl border text-xs font-medium flex items-center justify-between gap-3 ' + (
        type === 'error'
            ? 'bg-rose-50 dark:bg-rose-950/40 border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200'
            : 'bg-emerald-50 dark:bg-emerald-950/40 border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200'
    );
    text.textContent = message;
    box.classList.remove('hidden');
    box.style.display = 'flex';

    clearTimeout(window._boardFeedbackTimer);
    if (type !== 'error') {
        window._boardFeedbackTimer = setTimeout(hideBoardFeedback, 3500);
    }
}

function hideBoardFeedback() {
    const box = document.getElementById('board-feedback');
    if (!box) return;
    box.classList.add('hidden');
    box.style.display = 'none';
}

function showDrawerFeedback(message, type = 'success') {
    const box = document.getElementById('drawer-feedback');
    if (!box) return;
    box.className = 'p-3 rounded-xl border text-xs font-medium ' + (
        type === 'error'
            ? 'bg-rose-50 dark:bg-rose-950/40 border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200'
            : 'bg-emerald-50 dark:bg-emerald-950/40 border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200'
    );
    box.textContent = message;
    box.classList.remove('hidden');
}

function hideDrawerFeedback() {
    const box = document.getElementById('drawer-feedback');
    if (box) box.classList.add('hidden');
}

/* ==================== View Switcher (Board / List) ==================== */
function switchCallingView(mode) {
    if (mode !== 'board' && mode !== 'list') return;
    currentView = mode;

    const boardEl = document.getElementById('calling-board-layout');
    const listEl = document.getElementById('calling-list-view');
    const filterInput = document.getElementById('filter-view-input');

    if (boardEl) {
        boardEl.classList.toggle('hidden', mode !== 'board');
        boardEl.classList.toggle('flex', mode === 'board');
    }
    if (listEl) {
        listEl.classList.toggle('hidden', mode !== 'list');
        listEl.classList.toggle('flex', mode === 'list');
    }
    if (filterInput) {
        filterInput.value = mode;
    }

    document.querySelectorAll('[data-view-toggle]').forEach((btn) => {
        const isActive = btn.getAttribute('data-view-toggle') === mode;
        btn.classList.toggle('gam-tab-active', isActive);
        btn.classList.toggle('hover:text-[#365CF5]', !isActive);
    });

    // Preserve active view & filters cleanly in URL without reloading
    try {
        const url = new URL(window.location.href);
        url.searchParams.set('view', mode);
        window.history.replaceState({}, '', url.toString());
    } catch (e) {}

    if (window.refreshIcons) window.refreshIcons();
}

/* ==================== Full Preview Mode (Kanban & List View) ==================== */
function captureWorkspaceScroll() {
    const scroller = document.getElementById('calling-board-scroll');
    const listScroller = document.getElementById('calling-list-scroll');
    const mainEl = document.querySelector('main');
    savedBoardScrollLeft = scroller ? scroller.scrollLeft : 0;
    savedListScrollTop = listScroller ? listScroller.scrollTop : 0;
    savedMainScrollTop = mainEl ? mainEl.scrollTop : window.scrollY;
    savedColumnScrollTops = {};
    document.querySelectorAll('.calling-dropzone').forEach((z) => {
        savedColumnScrollTops[z.getAttribute('data-column-id')] = z.scrollTop;
    });
}

function restoreWorkspaceScroll() {
    const scroller = document.getElementById('calling-board-scroll');
    const listScroller = document.getElementById('calling-list-scroll');
    const mainEl = document.querySelector('main');
    if (scroller) scroller.scrollLeft = savedBoardScrollLeft;
    if (listScroller) listScroller.scrollTop = savedListScrollTop;
    if (mainEl && !isFullPreview) mainEl.scrollTop = savedMainScrollTop;
    document.querySelectorAll('.calling-dropzone').forEach((z) => {
        const colId = z.getAttribute('data-column-id');
        if (savedColumnScrollTops[colId] !== undefined) {
            z.scrollTop = savedColumnScrollTops[colId];
        }
    });
}

function enterFullPreview() {
    if (isFullPreview) return;
    captureWorkspaceScroll();

    // Close any open Lead Details panel on entry without clobbering captured scroll
    if (activeLeadId !== null) {
        closeLeadPanel(false);
    }

    isFullPreview = true;
    const shell = document.getElementById('calling-workspace-shell');
    const fpBar = document.getElementById('full-preview-bar');
    const sidebar = document.getElementById('crm-sidebar');
    const topbar = document.getElementById('crm-topbar');
    const toolbar = document.getElementById('calling-toolbar-card');
    const boardEl = document.getElementById('calling-board-layout');
    const listScroll = document.getElementById('calling-list-scroll');

    if (sidebar) sidebar.classList.add('!hidden');
    if (topbar) topbar.classList.add('!hidden');
    if (toolbar) toolbar.classList.add('hidden');
    if (shell) {
        shell.classList.remove('space-y-3');
        shell.classList.add('fixed', 'inset-0', 'z-[45]', 'w-screen', 'h-screen', 'flex', 'flex-col', 'gap-3', 'p-3', 'sm:p-4', 'overflow-hidden');
        shell.style.height = '100dvh';
        shell.style.backgroundColor = 'var(--bg-page)';
    }
    if (fpBar) {
        fpBar.classList.remove('hidden');
        fpBar.classList.add('flex');
    }
    if (boardEl) {
        boardEl.style.minHeight = '0';
        boardEl.classList.add('h-full');
    }
    document.querySelectorAll('.calling-board-column').forEach((c) => {
        c.classList.remove('max-h-[58vh]', 'md:max-h-[calc(100vh-270px)]', 'max-h-[calc(100vh-270px)]');
        c.classList.add('h-full', 'max-h-full');
    });
    if (listScroll) {
        listScroll.classList.remove('max-h-[calc(100vh-265px)]');
        listScroll.classList.add('h-full', 'max-h-none');
    }

    requestAnimationFrame(restoreWorkspaceScroll);
    if (window.refreshIcons) window.refreshIcons();
}

function exitFullPreview() {
    if (!isFullPreview) return;
    captureWorkspaceScroll();
    isFullPreview = false;

    const shell = document.getElementById('calling-workspace-shell');
    const fpBar = document.getElementById('full-preview-bar');
    const sidebar = document.getElementById('crm-sidebar');
    const topbar = document.getElementById('crm-topbar');
    const toolbar = document.getElementById('calling-toolbar-card');
    const boardEl = document.getElementById('calling-board-layout');
    const listScroll = document.getElementById('calling-list-scroll');

    if (sidebar) sidebar.classList.remove('!hidden');
    if (topbar) topbar.classList.remove('!hidden');
    if (toolbar) toolbar.classList.remove('hidden');
    if (shell) {
        shell.classList.remove('fixed', 'inset-0', 'z-[45]', 'w-screen', 'h-screen', 'flex', 'flex-col', 'gap-3', 'p-3', 'sm:p-4', 'overflow-hidden');
        shell.classList.add('space-y-3');
        shell.style.height = '';
        shell.style.backgroundColor = '';
    }
    if (fpBar) {
        fpBar.classList.add('hidden');
        fpBar.classList.remove('flex');
    }
    if (boardEl) {
        boardEl.style.minHeight = 'calc(100vh - 260px)';
        boardEl.classList.remove('h-full');
    }
    document.querySelectorAll('.calling-board-column').forEach((c) => {
        c.classList.add('max-h-[58vh]', 'md:max-h-[calc(100vh-270px)]');
        c.classList.remove('h-full', 'max-h-full');
    });
    if (listScroll) {
        listScroll.classList.add('max-h-[calc(100vh-265px)]');
        listScroll.classList.remove('h-full', 'max-h-none');
    }

    requestAnimationFrame(restoreWorkspaceScroll);
    if (window.refreshIcons) window.refreshIcons();
}

/* ==================== Phone Copy Feedback ==================== */
function copyPhoneNumber(event, btnEl) {
    event.stopPropagation();
    event.preventDefault();
    const phone = btnEl.getAttribute('data-copy-phone') || '';
    if (!phone) return;

    const showCopiedState = () => {
        const pill = btnEl.querySelector('[data-copied-pill]')
            || (btnEl.parentElement ? btnEl.parentElement.querySelector('[data-copied-pill]') : null);
        const copyIcon = btnEl.querySelector('[data-copy-icon]');
        if (pill) {
            pill.classList.remove('hidden');
            if (copyIcon) copyIcon.classList.add('hidden');
            clearTimeout(pill._copyTimer);
            pill._copyTimer = setTimeout(() => {
                pill.classList.add('hidden');
                if (copyIcon) copyIcon.classList.remove('hidden');
            }, 1600);
        }

        // Non-blocking server record of distinct phone copy (tracked separately from logged calls & board moves)
        const leadId = btnEl.closest('[data-lead-id]')?.getAttribute('data-lead-id') || activeLeadId;
        if (leadId && BOARD_CONFIG.leadPhoneCopyUrl) {
            fetch(BOARD_CONFIG.leadPhoneCopyUrl.replace('__ID__', leadId), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': BOARD_CONFIG.csrf,
                },
                body: JSON.stringify({ phone }),
                keepalive: true,
            }).catch(() => {});
        }
    };

    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(phone).then(showCopiedState).catch(() => fallbackCopy(phone, showCopiedState));
    } else {
        fallbackCopy(phone, showCopiedState);
    }
}

function fallbackCopy(text, onDone) {
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); } catch (e) {}
    document.body.removeChild(ta);
    onDone();
}

/* ==================== Synchronized Status Updates (Kanban + List View + Drawer) ==================== */
function refreshColumnCounts() {
    document.querySelectorAll('.calling-dropzone').forEach((zone) => {
        const colId = zone.getAttribute('data-column-id');
        const cards = zone.querySelectorAll('.calling-lead-card');
        const countEl = document.querySelector(`[data-col-count="${colId}"]`);
        if (countEl) countEl.textContent = cards.length;
        const placeholder = zone.querySelector('.empty-col-placeholder');
        if (placeholder) placeholder.classList.toggle('hidden', cards.length > 0);
    });
}

function applySelectColorClasses(selectEl, colorKey) {
    const allColorClasses = Object.values(BOARD_CONFIG.statusSelectColorMap).join(' ').split(/\s+/).filter(Boolean);
    selectEl.classList.remove(...allColorClasses);
    const chosen = (BOARD_CONFIG.statusSelectColorMap[colorKey] || BOARD_CONFIG.statusSelectColorMap.slate).split(/\s+/).filter(Boolean);
    selectEl.classList.add(...chosen);
}

function syncLeadLockAndStatusAcrossViews(leadId, targetColId, isLockedBm, colColor) {
    // 1. Sync Kanban card position & lock state
    const card = document.querySelector(`.calling-lead-card[data-lead-id="${leadId}"]`);
    const targetZone = document.querySelector(`.calling-dropzone[data-column-id="${targetColId}"]`);
    if (card && targetZone && String(card.getAttribute('data-column-id')) !== String(targetColId)) {
        const placeholder = targetZone.querySelector('.empty-col-placeholder');
        targetZone.insertBefore(card, targetZone.firstChild);
        if (placeholder) targetZone.appendChild(placeholder);
        card.setAttribute('data-column-id', targetColId);
    }
    if (card && isLockedBm) {
        card.setAttribute('draggable', 'false');
        card.setAttribute('data-locked', 'true');
        card.classList.remove('cursor-grab', 'active:cursor-grabbing');
        card.classList.add('cursor-default', 'border-emerald-500/35');
        const badge = card.querySelector('[data-card-lock-badge]');
        if (badge) {
            badge.classList.remove('hidden');
            badge.classList.add('inline-flex');
        }
    }

    // 2. Sync List View row select value, color & lock state
    const listRow = document.querySelector(`.calling-list-row[data-list-lead-id="${leadId}"]`);
    if (listRow) {
        listRow.setAttribute('data-column-id', targetColId);
        const sel = listRow.querySelector('.list-status-select');
        if (sel) {
            sel.value = String(targetColId);
            sel.setAttribute('data-prev-col', String(targetColId));
            const color = colColor || BOARD_CONFIG.columnsMeta[targetColId]?.color || 'slate';
            applySelectColorClasses(sel, color);
            if (isLockedBm) {
                sel.disabled = true;
                sel.classList.remove('cursor-pointer');
                sel.classList.add('opacity-90', 'cursor-not-allowed');
                const lockIcon = listRow.querySelector('[data-list-lock-icon]');
                if (lockIcon) {
                    lockIcon.classList.remove('hidden');
                    lockIcon.classList.add('inline-flex');
                }
            }
        }
    }

    refreshColumnCounts();
}

function bindCardEvents(card) {
    card.addEventListener('dragstart', (e) => {
        if (card.getAttribute('data-locked') === 'true' || card.getAttribute('draggable') === 'false') {
            e.preventDefault();
            showBoardFeedback('This lead is locked in Book Meeting and cannot be moved to another calling status.', 'error');
            return;
        }
        draggedCard = card;
        card.classList.add('opacity-50', 'scale-[0.98]');
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', card.getAttribute('data-lead-id'));
    });

    card.addEventListener('dragend', () => {
        stopBoardAutoScroll();
        card.classList.remove('opacity-50', 'scale-[0.98]');
        document.querySelectorAll('.calling-dropzone').forEach((z) => {
            z.classList.remove('ring-2', 'ring-[#365CF5]/50', 'bg-[#365CF5]/[0.05]');
        });
        draggedCard = null;
    });
}

/* Smooth horizontal auto-scroll while dragging cards near edges */
let boardAutoScrollSpeed = 0;
let boardAutoScrollRaf = null;

function stepBoardAutoScroll() {
    const scroller = document.getElementById('calling-board-scroll');
    if (scroller && draggedCard && boardAutoScrollSpeed !== 0) {
        scroller.scrollLeft += boardAutoScrollSpeed;
        boardAutoScrollRaf = requestAnimationFrame(stepBoardAutoScroll);
    } else {
        boardAutoScrollRaf = null;
    }
}

function stopBoardAutoScroll() {
    boardAutoScrollSpeed = 0;
    if (boardAutoScrollRaf) {
        cancelAnimationFrame(boardAutoScrollRaf);
        boardAutoScrollRaf = null;
    }
}

function handleDragEdgeAutoScroll(clientX) {
    const scroller = document.getElementById('calling-board-scroll');
    if (!scroller || !draggedCard) {
        stopBoardAutoScroll();
        return;
    }
    const rect = scroller.getBoundingClientRect();
    const edgeThreshold = 95;
    let nextSpeed = 0;

    if (clientX > rect.right - edgeThreshold && clientX <= rect.right + 40) {
        const intensity = Math.min(1, (clientX - (rect.right - edgeThreshold)) / edgeThreshold);
        nextSpeed = Math.round(6 + intensity * 14);
    } else if (clientX < rect.left + edgeThreshold && clientX >= rect.left - 30) {
        const intensity = Math.min(1, ((rect.left + edgeThreshold) - clientX) / edgeThreshold);
        nextSpeed = -Math.round(6 + intensity * 14);
    }

    boardAutoScrollSpeed = nextSpeed;
    if (boardAutoScrollSpeed !== 0 && !boardAutoScrollRaf) {
        boardAutoScrollRaf = requestAnimationFrame(stepBoardAutoScroll);
    } else if (boardAutoScrollSpeed === 0) {
        stopBoardAutoScroll();
    }
}

function bindDropzoneEvents(zone) {
    zone.addEventListener('dragover', (e) => {
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
        zone.classList.add('ring-2', 'ring-[#365CF5]/50', 'bg-[#365CF5]/[0.05]');
    });

    zone.addEventListener('dragleave', (e) => {
        if (!zone.contains(e.relatedTarget)) {
            zone.classList.remove('ring-2', 'ring-[#365CF5]/50', 'bg-[#365CF5]/[0.05]');
        }
    });

    zone.addEventListener('drop', (e) => {
        e.preventDefault();
        stopBoardAutoScroll();
        zone.classList.remove('ring-2', 'ring-[#365CF5]/50', 'bg-[#365CF5]/[0.05]');
        if (!draggedCard) return;

        const targetColId = zone.getAttribute('data-column-id');
        const currentColId = draggedCard.getAttribute('data-column-id');
        if (String(targetColId) === String(currentColId)) return;

        performCardMove(draggedCard, zone);
    });
}

function performCardMove(card, targetZone) {
    const leadId = card.getAttribute('data-lead-id');
    const prevColId = card.getAttribute('data-column-id');
    const prevZone = card.parentElement;
    const prevNextSibling = card.nextElementSibling;
    const targetColId = targetZone.getAttribute('data-column-id');

    // Optimistic UI move
    const placeholder = targetZone.querySelector('.empty-col-placeholder');
    targetZone.insertBefore(card, targetZone.firstChild);
    if (placeholder) targetZone.appendChild(placeholder);
    card.setAttribute('data-column-id', targetColId);
    refreshColumnCounts();

    fetch(BOARD_CONFIG.leadMoveUrl.replace('__ID__', leadId), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': BOARD_CONFIG.csrf,
        },
        body: JSON.stringify({ column_id: Number(targetColId) }),
    })
    .then(async (res) => {
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Unable to save calling status. Card restored to its previous column.');
        }
        const isLockedBm = Boolean(data.lead?.is_locked_book_meeting || data.lead?.system_key === 'book_meeting');
        syncLeadLockAndStatusAcrossViews(leadId, targetColId, isLockedBm, data.lead?.column_color);
        showBoardFeedback(data.message || 'Calling status saved.', 'success');
        if (activeLeadId && String(activeLeadId) === String(leadId)) {
            loadLeadPanelData(leadId);
        }
    })
    .catch((err) => {
        if (prevZone) {
            if (prevNextSibling && prevNextSibling.parentElement === prevZone) {
                prevZone.insertBefore(card, prevNextSibling);
            } else {
                const prevPlaceholder = prevZone.querySelector('.empty-col-placeholder');
                prevZone.insertBefore(card, prevPlaceholder || null);
            }
        }
        card.setAttribute('data-column-id', prevColId);
        refreshColumnCounts();
        showBoardFeedback(err.message || 'Save failed. Card kept in previous column.', 'error');
        if (activeLeadId && String(activeLeadId) === String(leadId)) {
            const sel = document.getElementById('drawer-column-select');
            if (sel) sel.value = prevColId;
        }
    });
}

function handleListStatusChange(selectEl) {
    const leadId = selectEl.getAttribute('data-lead-id');
    const prevColId = selectEl.getAttribute('data-prev-col');
    const targetColId = selectEl.value;
    if (!leadId || !targetColId || String(prevColId) === String(targetColId)) return;

    selectEl.disabled = true;

    fetch(BOARD_CONFIG.leadMoveUrl.replace('__ID__', leadId), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': BOARD_CONFIG.csrf,
        },
        body: JSON.stringify({ column_id: Number(targetColId) }),
    })
    .then(async (res) => {
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Unable to save calling status.');
        }
        const isLockedBm = Boolean(data.lead?.is_locked_book_meeting || data.lead?.system_key === 'book_meeting');
        if (!isLockedBm) {
            selectEl.disabled = false;
        }
        syncLeadLockAndStatusAcrossViews(leadId, targetColId, isLockedBm, data.lead?.column_color);
        showBoardFeedback(data.message || 'Calling status saved.', 'success');
        if (activeLeadId && String(activeLeadId) === String(leadId)) {
            loadLeadPanelData(leadId);
        }
    })
    .catch((err) => {
        selectEl.disabled = false;
        selectEl.value = prevColId;
        const prevColor = BOARD_CONFIG.columnsMeta[prevColId]?.color || 'slate';
        applySelectColorClasses(selectEl, prevColor);
        showBoardFeedback(err.message || 'Failed to save calling status.', 'error');
    });
}

function moveLeadFromDrawer(newColId) {
    if (!activeLeadId || !newColId) return;
    const card = document.querySelector(`.calling-lead-card[data-lead-id="${activeLeadId}"]`);
    const targetZone = document.querySelector(`.calling-dropzone[data-column-id="${newColId}"]`);
    if (card && targetZone) {
        performCardMove(card, targetZone);
    }
}

/* ==================== Right-Side Slide-Over Panel ==================== */
function openLeadPanel(leadId) {
    captureWorkspaceScroll();
    activeLeadId = leadId;
    pendingRemovedPhoneIds = [];
    hideDrawerFeedback();
    toggleDrawerDncForm(false);
    toggleDrawerCallForm(false);

    const backdrop = document.getElementById('lead-drawer-backdrop');
    const drawer = document.getElementById('lead-detail-drawer');
    const loading = document.getElementById('drawer-loading');
    const content = document.getElementById('drawer-content');

    if (backdrop) {
        backdrop.classList.remove('hidden');
        requestAnimationFrame(() => backdrop.classList.remove('opacity-0'));
    }
    if (drawer) {
        drawer.setAttribute('aria-hidden', 'false');
        drawer.classList.remove('translate-x-full');
    }
    if (loading) loading.classList.remove('hidden');
    if (content) content.classList.add('hidden');

    loadLeadPanelData(leadId);
}

function closeLeadPanel(shouldRestoreScroll = true) {
    const backdrop = document.getElementById('lead-drawer-backdrop');
    const drawer = document.getElementById('lead-detail-drawer');
    if (drawer) {
        drawer.classList.add('translate-x-full');
        drawer.setAttribute('aria-hidden', 'true');
    }
    if (backdrop) {
        backdrop.classList.add('opacity-0');
        setTimeout(() => backdrop.classList.add('hidden'), 200);
    }
    activeLeadId = null;
    if (shouldRestoreScroll) {
        restoreWorkspaceScroll();
    }
}

function loadLeadPanelData(leadId) {
    fetch(BOARD_CONFIG.leadShowUrl.replace('__ID__', leadId), {
        headers: { 'Accept': 'application/json' },
    })
    .then(async (res) => {
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Unable to load lead details.');
        }
        activePanelData = data;
        renderLeadPanel(data);
    })
    .catch((err) => {
        const loading = document.getElementById('drawer-loading');
        if (loading) loading.textContent = err.message || 'Failed to load lead details.';
    });
}

function appendAdditionalPhoneInput(initialValue = '') {
    const container = document.getElementById('int-new-phones-container');
    if (!container) return;

    const row = document.createElement('div');
    row.className = 'flex items-center gap-2 extra-phone-input-row';
    row.innerHTML = `
        <input type="text" name="additional_phones[]" value="${esc(initialValue)}" maxlength="50" placeholder="Enter additional phone number (e.g., +44 7700 900123)" class="crm-input text-xs flex-1 font-mono">
        <button type="button" onclick="this.closest('.extra-phone-input-row').remove()" class="p-2 rounded-xl border crm-border text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/30 transition cursor-pointer" title="Remove phone field">
            <i data-lucide="x" class="w-3.5 h-3.5"></i>
        </button>
    `;
    container.appendChild(row);
    const input = row.querySelector('input');
    if (input) input.focus();
    if (window.refreshIcons) window.refreshIcons();
}

function markSavedPhoneForRemoval(phoneId, btnEl) {
    const idNum = Number(phoneId);
    if (!pendingRemovedPhoneIds.includes(idNum)) {
        pendingRemovedPhoneIds.push(idNum);
    }
    const row = btnEl.closest('[data-saved-phone-row]');
    if (row) row.remove();
}

function renderSavedPhonesInInterested(additionalPhones) {
    const listEl = document.getElementById('int-saved-phones-list');
    const newContainer = document.getElementById('int-new-phones-container');
    if (newContainer) newContainer.innerHTML = '';
    pendingRemovedPhoneIds = [];

    if (!listEl) return;
    if (!additionalPhones || !additionalPhones.length) {
        listEl.innerHTML = '';
        return;
    }

    listEl.innerHTML = additionalPhones.map((p) => `
        <div data-saved-phone-row="${Number(p.id)}" class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl crm-subtle border crm-border text-xs">
            <div class="flex items-center gap-2 min-w-0">
                <span class="crm-badge badge-teal !text-[9px] !py-0.5 !px-1.5">Additional</span>
                <span class="font-mono font-semibold truncate">${esc(p.phone)}</span>
            </div>
            <div class="flex items-center gap-2 flex-shrink-0">
                <button type="button" data-copy-phone="${esc(p.phone)}" onclick="copyPhoneNumber(event, this)" class="text-[11px] text-[#365CF5] hover:underline flex items-center gap-1 cursor-pointer">
                    <span data-copied-pill class="hidden text-emerald-600 dark:text-emerald-400 font-bold">Copied</span>
                    <span data-copy-icon><i data-lucide="copy" class="w-3.5 h-3.5"></i></span>
                </button>
                <button type="button" onclick="markSavedPhoneForRemoval(${Number(p.id)}, this)" class="text-rose-500 hover:text-rose-700 p-0.5 cursor-pointer" title="Remove secondary phone when saving">
                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                </button>
            </div>
        </div>
    `).join('');
}

function renderBookedMeetingsInBookMeetingPanel(meetings) {
    const panel = document.getElementById('bm-booked-meetings-panel');
    if (!panel) return;

    panel.innerHTML = meetings.map((m) => {
        const badgeCls = m.status === 'confirmed' ? 'badge-emerald' : (m.status === 'completed' ? 'badge-blue' : 'badge-rose');
        const modeBadge = m.meeting_mode === 'physical'
            ? `<span class="crm-badge badge-amber !text-[10px]">Physical</span>`
            : `<span class="crm-badge badge-blue !text-[10px]">Online</span>`;

        return `
            <div class="p-3.5 rounded-xl border crm-border space-y-2.5 text-xs" style="background-color: var(--bg-card);">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <a href="${esc(m.show_url)}" class="font-display font-bold text-sm text-[#365CF5] hover:underline block truncate">${esc(m.title)}</a>
                        <div class="mt-1 flex items-center gap-1.5 flex-wrap">
                            <span class="crm-badge ${badgeCls} !text-[10px]">${esc(m.status)}</span>
                            ${modeBadge}
                        </div>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-[11px] p-2.5 rounded-lg crm-subtle border crm-border">
                    <div>
                        <span class="block text-[10px] uppercase font-bold" style="color: var(--text-muted);">Participants</span>
                        <strong style="color: var(--text-primary);">${esc(m.assignee_name)}</strong>
                    </div>
                    <div>
                        <span class="block text-[10px] uppercase font-bold" style="color: var(--text-muted);">Booked By</span>
                        <strong style="color: var(--text-primary);">${esc(m.booked_by_name)}</strong>
                    </div>
                    <div class="sm:col-span-2">
                        <span class="block text-[10px] uppercase font-bold" style="color: var(--text-muted);">Scheduled Slot</span>
                        <strong class="text-[#365CF5] dark:text-blue-400">${esc(m.viewer_slot_label)}</strong>
                        <span class="block text-[10px]" style="color: var(--text-muted);">Client TZ: ${esc(m.client_slot_label)}</span>
                    </div>
                </div>
                ${m.cancellation_reason ? `
                    <div class="p-2 rounded-lg bg-rose-50 dark:bg-rose-950/35 border border-rose-200 dark:border-rose-800 text-[11px] text-rose-700 dark:text-rose-300">
                        <strong>Cancelled Reason:</strong> ${esc(m.cancellation_reason)}
                    </div>
                ` : ''}
                <div class="flex flex-wrap items-center gap-2 pt-1">
                    <a href="${esc(m.show_url)}" class="btn-secondary !py-1 !px-2.5 text-[11px]">Meeting Details</a>
                    ${m.can_reschedule ? `
                        <a href="${esc(m.reschedule_url)}" class="btn-secondary !py-1 !px-2.5 text-[11px] border-amber-300 text-amber-700 dark:text-amber-300">
                            <i data-lucide="clock" class="w-3 h-3"></i> Reschedule
                        </a>
                    ` : ''}
                    ${m.can_cancel ? `
                        <button type="button" onclick="toggleInlineCancelMeeting(${Number(m.id)})" class="btn-danger !py-1 !px-2.5 text-[11px]">
                            <i data-lucide="x-circle" class="w-3 h-3"></i> Cancel
                        </button>
                    ` : ''}
                    ${m.can_join && m.join_url ? `
                        <a href="${esc(m.join_url)}" target="_blank" rel="noopener" class="btn-primary !py-1 !px-2.5 text-[11px]">
                            <i data-lucide="video" class="w-3 h-3"></i> Join Zoom
                        </a>
                    ` : ''}
                </div>
                ${m.can_cancel ? `
                    <form id="inline-cancel-form-${Number(m.id)}" onsubmit="submitInlineCancelMeeting(event, ${Number(m.id)})" class="hidden pt-2 border-t crm-border space-y-2">
                        <label class="crm-label !mb-0 !text-[11px]">Cancellation Reason <span class="text-rose-500">*</span></label>
                        <textarea name="cancellation_reason" rows="2" required minlength="3" placeholder="Explain why this meeting is being cancelled..." class="crm-input text-xs"></textarea>
                        <div class="flex justify-end gap-2">
                            <button type="button" onclick="toggleInlineCancelMeeting(${Number(m.id)}, false)" class="btn-secondary !py-1 !px-2 text-[11px]">Close</button>
                            <button type="submit" class="btn-danger !py-1 !px-2.5 text-[11px]">Confirm Cancel</button>
                        </div>
                    </form>
                ` : ''}
            </div>
        `;
    }).join('');
}

function toggleInlineCancelMeeting(meetingId, forceState = null) {
    const form = document.getElementById(`inline-cancel-form-${meetingId}`);
    if (!form) return;
    const shouldShow = forceState !== null ? forceState : form.classList.contains('hidden');
    form.classList.toggle('hidden', !shouldShow);
}

function submitInlineCancelMeeting(event, meetingId) {
    event.preventDefault();
    const form = event.target;
    const reason = (form.querySelector('textarea[name="cancellation_reason"]')?.value || '').trim();
    if (reason.length < 3) {
        showDrawerFeedback('Please enter a cancellation reason (at least 3 characters).', 'error');
        return;
    }

    const submitBtn = form.querySelector('button[type="submit"]');
    if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.textContent = 'Cancelling...';
    }
    hideDrawerFeedback();

    fetch(BOARD_CONFIG.meetingCancelUrl.replace('__ID__', meetingId), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': BOARD_CONFIG.csrf,
        },
        body: JSON.stringify({ cancellation_reason: reason }),
    })
    .then(async (res) => {
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.success) {
            const firstErr = data.errors ? Object.values(data.errors)[0][0] : null;
            throw new Error(firstErr || data.message || 'Unable to cancel meeting.');
        }
        showDrawerFeedback(data.message || 'Meeting cancelled.', 'success');
        showBoardFeedback(data.message || 'Meeting cancelled.', 'success');
        if (activeLeadId) loadLeadPanelData(activeLeadId);
    })
    .catch((err) => {
        showDrawerFeedback(err.message || 'Failed to cancel meeting.', 'error');
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.textContent = 'Confirm Cancel';
        }
    });
}

function renderLeadPanel(data) {
    const lead = data.lead;
    const col = data.column;
    const systemKey = col ? (col.system_key || '') : '';
    const isLockedBm = Boolean(data.is_locked_book_meeting || systemKey === 'book_meeting');

    document.getElementById('drawer-loading').classList.add('hidden');
    document.getElementById('drawer-content').classList.remove('hidden');

    const dncBtn = document.getElementById('drawer-add-dnc-btn');
    if (dncBtn) {
        const hideDnc = Boolean(lead.is_dnc);
        dncBtn.classList.toggle('hidden', hideDnc);
        dncBtn.style.display = hideDnc ? 'none' : 'inline-flex';
    }
    toggleDrawerDncForm(false);
    toggleDrawerCallForm(false);

    document.getElementById('drawer-business-name').textContent = lead.business_name;
    document.getElementById('drawer-column-badge').textContent = col ? col.name : 'New Leads';
    document.getElementById('drawer-phone-text').textContent = lead.phone;
    document.getElementById('drawer-copy-phone-btn').setAttribute('data-copy-phone', lead.phone);
    document.getElementById('drawer-profile-link').setAttribute('href', lead.profile_url);
    document.getElementById('drawer-whatsapp-link')?.setAttribute('href', `/whatsapp/lead/${lead.id}`);
    document.getElementById('drawer-book-full-link')?.setAttribute('href', `/meetings/create?lead_id=${lead.id}`);
    document.getElementById('drawer-lead-status-text').textContent = lead.status_label + (lead.not_interested_until ? ` (Hold until ${lead.not_interested_until})` : '');

    // Client Name subtitle
    const clientSub = document.getElementById('drawer-client-subtitle');
    if (clientSub) {
        if (lead.client_name) {
            clientSub.textContent = 'Client: ' + lead.client_name;
            clientSub.classList.remove('hidden');
        } else {
            clientSub.classList.add('hidden');
        }
    }

    // Header saved additional phones strip
    const headerExtraPhones = document.getElementById('drawer-header-extra-phones');
    if (headerExtraPhones) {
        if (lead.additional_phones && lead.additional_phones.length > 0) {
            headerExtraPhones.classList.remove('hidden');
            headerExtraPhones.innerHTML = lead.additional_phones.map((p) => `
                <button type="button" data-copy-phone="${esc(p.phone)}" onclick="copyPhoneNumber(event, this)"
                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg crm-subtle border crm-border font-mono text-[11px] hover:border-[#365CF5] cursor-pointer"
                        title="Click to copy secondary phone">
                    <span>${esc(p.phone)}</span>
                    <span data-copied-pill class="hidden text-emerald-600 dark:text-emerald-400 font-sans font-bold">Copied</span>
                    <span data-copy-icon class="opacity-70"><i data-lucide="copy" class="w-3 h-3"></i></span>
                </button>
            `).join('');
        } else {
            headerExtraPhones.classList.add('hidden');
            headerExtraPhones.innerHTML = '';
        }
    }

    // Move-to dropdown (disabled when locked in Book Meeting)
    const colSelect = document.getElementById('drawer-column-select');
    const lockNote = document.getElementById('drawer-book-meeting-lock-note');
    if (colSelect && col) {
        colSelect.value = col.id;
        colSelect.disabled = isLockedBm;
        colSelect.classList.toggle('opacity-70', isLockedBm);
        colSelect.classList.toggle('cursor-not-allowed', isLockedBm);
    }
    if (lockNote) {
        lockNote.classList.toggle('hidden', !isLockedBm);
    }

    // Metadata Snapshot
    const metaGrid = document.getElementById('drawer-meta-grid');
    const locationStr = [lead.area, lead.city, lead.country].filter(Boolean).join(', ') || '—';
    const sourceStr = [lead.source_of_lead, lead.source_of_person].filter(Boolean).join(' · ') || '—';
    metaGrid.innerHTML = `
        <div class="p-2.5 rounded-xl crm-subtle border crm-border">
            <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Campaign / Category</span>
            <span class="font-semibold block mt-0.5 truncate">${esc(lead.category || '—')}</span>
        </div>
        <div class="p-2.5 rounded-xl crm-subtle border crm-border">
            <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Area / City / Country</span>
            <span class="font-semibold block mt-0.5 truncate">${esc(locationStr)}</span>
        </div>
        <div class="p-2.5 rounded-xl crm-subtle border crm-border">
            <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Lead &amp; Person Source</span>
            <span class="font-semibold block mt-0.5 truncate">${esc(sourceStr)}</span>
        </div>
        <div class="p-2.5 rounded-xl crm-subtle border crm-border">
            <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Client / Email / Website</span>
            <span class="font-semibold block mt-0.5 truncate">${esc(lead.client_name || lead.email || lead.website || '—')}</span>
        </div>
    `;

    // Toggle column-specific action sections by immutable system_key
    const intSec = document.getElementById('drawer-interested-section');
    const bmSec = document.getElementById('drawer-book-meeting-section');
    const savedSummarySec = document.getElementById('drawer-saved-summary');

    intSec.classList.add('hidden');
    bmSec.classList.add('hidden');
    savedSummarySec.classList.add('hidden');

    if (systemKey === 'interested') {
        intSec.classList.remove('hidden');
        document.getElementById('int_client_name').value = lead.client_name || '';
        document.getElementById('int-primary-phone-display').textContent = lead.phone;
        document.getElementById('int-copy-primary-btn').setAttribute('data-copy-phone', lead.phone);
        renderSavedPhonesInInterested(lead.additional_phones || []);
        document.getElementById('int_customer_response').value = lead.customer_response || '';
        document.getElementById('int_callback_at').value = lead.callback_at_local || '';
        document.getElementById('int_document_link').value = lead.document_link || '';
        document.getElementById('int_notes').value = lead.notes || '';
        document.getElementById('int_document').value = '';
    } else if (systemKey === 'book_meeting') {
        bmSec.classList.remove('hidden');
        document.getElementById('bm_lead_id').value = lead.id;
        const restrictionEl = document.getElementById('bm-restriction-alert');
        const bookingForm = document.getElementById('drawer-booking-form');
        const bookedPanel = document.getElementById('bm-booked-meetings-panel');
        const headingEl = document.getElementById('bm-section-heading');
        const subtitleEl = document.getElementById('bm-section-subtitle');

        if (data.meetings && data.meetings.length > 0) {
            // Meeting already created -> show meeting details + Reschedule & Cancel actions, hide booking form
            restrictionEl.classList.add('hidden');
            bookingForm.classList.add('hidden');
            bookedPanel.classList.remove('hidden');
            if (headingEl) headingEl.textContent = 'Booked Consultation Details';
            if (subtitleEl) subtitleEl.textContent = 'Rescheduling or cancelling updates meeting status while the lead stays locked in Book Meeting.';
            renderBookedMeetingsInBookMeetingPanel(data.meetings);
        } else if (!data.can_book_meeting && data.booking_restriction_reason) {
            restrictionEl.textContent = data.booking_restriction_reason;
            restrictionEl.classList.remove('hidden');
            bookingForm.classList.add('hidden');
            bookedPanel.classList.add('hidden');
        } else {
            restrictionEl.classList.add('hidden');
            bookedPanel.classList.add('hidden');
            bookingForm.classList.remove('hidden');
            if (headingEl) headingEl.textContent = 'Book First Client Consultation';
            if (subtitleEl) subtitleEl.textContent = 'Checks live Sales Head (mandatory) & Sales Person availability across schedules.';
            drawerCheckAvailability();
        }
    } else if (lead.customer_response || lead.callback_at_label || lead.document_link || lead.notes) {
        savedSummarySec.classList.remove('hidden');
        savedSummarySec.innerHTML = `
            <h3 class="font-display font-bold text-xs uppercase tracking-wider" style="color: var(--text-muted);">Saved Lead Notes &amp; Details</h3>
            ${lead.customer_response ? `<div><strong class="block text-[11px]">Customer Response</strong><p class="whitespace-pre-line mt-0.5" style="color: var(--text-secondary);">${esc(lead.customer_response)}</p></div>` : ''}
            ${lead.callback_at_label ? `<div><strong class="block text-[11px]">Scheduled Callback</strong><p class="mt-0.5 text-[#365CF5] font-semibold">${esc(lead.callback_at_label)}</p></div>` : ''}
            ${lead.document_link ? `<div><strong class="block text-[11px]">Document Link</strong><a href="${esc(lead.document_link)}" target="_blank" rel="noopener" class="text-[#365CF5] hover:underline break-all">${esc(lead.document_link)}</a></div>` : ''}
            ${lead.notes ? `<div><strong class="block text-[11px]">Notes</strong><p class="whitespace-pre-line mt-0.5" style="color: var(--text-secondary);">${esc(lead.notes)}</p></div>` : ''}
        `;
    }

    // Meetings list
    const meetingsList = document.getElementById('drawer-meetings-list');
    if (data.meetings && data.meetings.length > 0) {
        meetingsList.innerHTML = data.meetings.map((m) => `
            <div class="p-3 rounded-xl crm-subtle border crm-border space-y-1.5">
                <div class="flex items-center justify-between gap-2">
                    <a href="${esc(m.show_url)}" class="font-bold text-[#365CF5] hover:underline truncate">${esc(m.title)}</a>
                    <span class="crm-badge ${m.status === 'confirmed' ? 'badge-emerald' : (m.status === 'cancelled' ? 'badge-rose' : 'badge-blue')} !text-[10px]">${esc(m.status)}</span>
                </div>
                <div class="text-[11px]" style="color: var(--text-secondary);">
                    ${esc(m.viewer_slot_label)} · Participants: <strong>${esc(m.assignee_name)}</strong>
                </div>
                ${m.can_join && m.join_url ? `
                    <a href="${esc(m.join_url)}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-[11px] font-semibold text-[#365CF5] hover:underline">
                        <i data-lucide="video" class="w-3 h-3"></i> Join Zoom
                    </a>
                ` : ''}
            </div>
        `).join('');
    } else {
        meetingsList.innerHTML = `<p class="text-[11px] py-2" style="color: var(--text-muted);">No meetings scheduled yet.</p>`;
    }

    // Attached Documents
    const docsList = document.getElementById('drawer-documents-list');
    const docItems = [];
    if (lead.document_link) {
        docItems.push(`
            <div class="p-2.5 rounded-xl crm-subtle border crm-border flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <span class="font-semibold block truncate">Shared Document Link</span>
                    <span class="text-[10px] block truncate" style="color: var(--text-muted);">${esc(lead.document_link)}</span>
                </div>
                <a href="${esc(lead.document_link)}" target="_blank" rel="noopener" class="btn-secondary !py-1 !px-2 text-[11px]">Open</a>
            </div>
        `);
    }
    if (data.documents && data.documents.length > 0) {
        data.documents.forEach((d) => {
            docItems.push(`
                <div class="p-2.5 rounded-xl crm-subtle border crm-border flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <span class="font-semibold block truncate">${esc(d.original_name)}</span>
                        <span class="text-[10px]" style="color: var(--text-muted);">${esc(d.formatted_size)} · ${esc(d.uploaded_at)}</span>
                    </div>
                    <a href="${esc(d.download_url)}" class="btn-secondary !py-1 !px-2 text-[11px]">Download</a>
                </div>
            `);
        });
    }
    docsList.innerHTML = docItems.length ? docItems.join('') : `<p class="text-[11px] py-2" style="color: var(--text-muted);">No documents attached yet.</p>`;

    // Activity History
    const actList = document.getElementById('drawer-activities-list');
    if (data.activities && data.activities.length > 0) {
        actList.innerHTML = data.activities.map((a) => `
            <div class="p-3 rounded-xl crm-subtle border crm-border space-y-1">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold">${esc(a.user_name)}</span>
                    <span class="text-[10px]" style="color: var(--text-muted);">${esc(a.date_label)}</span>
                </div>
                ${a.outcome ? `<div class="text-[11px] font-semibold text-[#365CF5]">${esc(a.outcome)}</div>` : ''}
                <p class="whitespace-pre-line text-[11px]" style="color: var(--text-secondary);">${esc(a.notes)}</p>
            </div>
        `).join('');
    } else {
        actList.innerHTML = `<p class="text-[11px] py-2" style="color: var(--text-muted);">No activity recorded yet.</p>`;
    }

    if (window.refreshIcons) window.refreshIcons();
}

/* ==================== Quick Log Call From Detail Sidebar ==================== */
function toggleDrawerCallForm(forceState = null) {
    const sec = document.getElementById('drawer-call-section');
    if (!sec) return;
    const shouldOpen = forceState !== null ? forceState : sec.classList.contains('hidden');
    sec.classList.toggle('hidden', !shouldOpen);
    if (shouldOpen) {
        toggleDrawerDncForm(false);
        hideDrawerFeedback();
        const notesEl = document.getElementById('drawer_call_notes');
        const outcomeEl = document.getElementById('drawer_call_outcome');
        if (notesEl) notesEl.value = '';
        if (outcomeEl) outcomeEl.value = '';
        setTimeout(() => outcomeEl?.focus(), 50);
    }
}

document.getElementById('drawer-call-form')?.addEventListener('submit', (e) => {
    e.preventDefault();
    if (!activeLeadId) return;

    const btn = document.getElementById('drawer-call-submit-btn');
    const origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.textContent = 'Saving...';
    hideDrawerFeedback();

    fetch(BOARD_CONFIG.leadLogCallUrl.replace('__ID__', activeLeadId), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': BOARD_CONFIG.csrf,
        },
        body: JSON.stringify({
            outcome: document.getElementById('drawer_call_outcome')?.value || '',
            notes: document.getElementById('drawer_call_notes')?.value || '',
        }),
    })
    .then(async (res) => {
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.success) {
            const firstErr = data.errors ? Object.values(data.errors)[0][0] : null;
            throw new Error(firstErr || data.message || 'Unable to save call log.');
        }
        renderLeadPanel(data);
        showDrawerFeedback(data.message || 'Call logged successfully.', 'success');
    })
    .catch((err) => showDrawerFeedback(err.message || 'Failed to log call.', 'error'))
    .finally(() => {
        btn.disabled = false;
        btn.innerHTML = origHtml;
        if (window.refreshIcons) window.refreshIcons();
    });
});

/* ==================== Add to Global DNC From Detail Sidebar ==================== */
function toggleDrawerDncForm(forceState = null) {
    const sec = document.getElementById('drawer-dnc-section');
    const reasonEl = document.getElementById('drawer_dnc_reason');
    if (!sec) return;

    const shouldOpen = forceState !== null ? forceState : sec.classList.contains('hidden');
    sec.classList.toggle('hidden', !shouldOpen);
    if (shouldOpen) {
        toggleDrawerCallForm(false);
        hideDrawerFeedback();
        if (reasonEl) {
            reasonEl.value = '';
            setTimeout(() => reasonEl.focus(), 50);
        }
        sec.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
}

document.getElementById('drawer-dnc-form')?.addEventListener('submit', (e) => {
    e.preventDefault();
    if (!activeLeadId || !activePanelData?.lead) return;

    const reason = (document.getElementById('drawer_dnc_reason')?.value || '').trim();
    if (reason.length < 5) {
        showDrawerFeedback('Please provide a reason of at least 5 characters for adding to Global DNC.', 'error');
        return;
    }

    const btn = document.getElementById('drawer-dnc-submit-btn');
    const origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.textContent = 'Adding to DNC...';
    hideDrawerFeedback();

    const lead = activePanelData.lead;

    fetch(BOARD_CONFIG.dncStoreUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': BOARD_CONFIG.csrf,
        },
        body: JSON.stringify({
            lead_id: lead.id,
            phone: lead.phone,
            business_name: lead.business_name,
            email: lead.email || null,
            website: lead.website || null,
            reason: reason,
        }),
    })
    .then(async (res) => {
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.success) {
            const firstErr = data.errors ? Object.values(data.errors)[0][0] : null;
            throw new Error(firstErr || data.message || 'Unable to add lead to Global DNC.');
        }

        const card = document.querySelector(`.calling-lead-card[data-lead-id="${lead.id}"]`);
        if (card) card.remove();
        const listRow = document.querySelector(`.calling-list-row[data-list-lead-id="${lead.id}"]`);
        if (listRow) listRow.remove();
        refreshColumnCounts();
        closeLeadPanel();
        showBoardFeedback(`${lead.business_name} added to Global Do Not Call (DNC) Registry.`, 'success');
    })
    .catch((err) => {
        showDrawerFeedback(err.message || 'Failed to add lead to Global DNC.', 'error');
    })
    .finally(() => {
        btn.disabled = false;
        btn.innerHTML = origHtml;
        if (window.refreshIcons) window.refreshIcons();
    });
});

/* ==================== Interested Details AJAX Form (with Client Name & Additional Phones) ==================== */
document.getElementById('interested-details-form')?.addEventListener('submit', (e) => {
    e.preventDefault();
    if (!activeLeadId) return;

    const btn = document.getElementById('int-save-btn');
    const origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.textContent = 'Saving...';
    hideDrawerFeedback();

    const fd = new FormData(e.target);
    pendingRemovedPhoneIds.forEach((id) => fd.append('remove_phone_ids[]', String(id)));

    fetch(BOARD_CONFIG.leadInterestedUrl.replace('__ID__', activeLeadId), {
        method: 'POST',
        headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': BOARD_CONFIG.csrf,
        },
        body: fd,
    })
    .then(async (res) => {
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.success) {
            const firstErr = data.errors ? Object.values(data.errors)[0][0] : null;
            throw new Error(firstErr || data.message || 'Unable to save Interested details.');
        }
        renderLeadPanel(data);
        showDrawerFeedback(data.message || 'Interested lead details saved.', 'success');
    })
    .catch((err) => {
        showDrawerFeedback(err.message || 'Failed to save Interested details.', 'error');
    })
    .finally(() => {
        btn.disabled = false;
        btn.innerHTML = origHtml;
        if (window.refreshIcons) window.refreshIcons();
    });
});

/* ==================== Book Meeting Inside Right-Side Panel (with Sales Head Fallback) ==================== */
function drawerCheckAvailability() {
    const date = document.getElementById('bm_meeting_date')?.value;
    const time = document.getElementById('bm_meeting_time')?.value;
    const timezone = document.getElementById('bm_client_timezone')?.value;
    if (!date || !time || !timezone) return;

    const loading = document.getElementById('bm-availability-loading');
    const msg = document.getElementById('bm-availability-message');
    const shCard = document.getElementById('bm-sales-head-fallback-card');
    const list = document.getElementById('bm-closer-list');
    const submitBtn = document.getElementById('bm-submit-btn');
    const closerInput = document.getElementById('bm_closer_id');
    const assignShInput = document.getElementById('bm_assign_sales_head');
    const previewBox = document.getElementById('bm-viewer-tz-preview');
    const previewTime = document.getElementById('bm-viewer-tz-time');
    const badge = document.getElementById('bm-availability-badge');

    loading.classList.remove('hidden');
    msg.classList.add('hidden');
    if (shCard) shCard.classList.add('hidden');
    submitBtn.disabled = true;
    bmSalesHeadFallback = false;

    fetch(BOARD_CONFIG.availabilityUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': BOARD_CONFIG.csrf,
        },
        body: JSON.stringify({
            meeting_date: date,
            meeting_time: time,
            client_timezone: timezone,
            duration_minutes: BOARD_CONFIG.defaultDuration,
        }),
    })
    .then(res => res.json())
    .then((data) => {
        loading.classList.add('hidden');

        if (data.viewer_slot_label && previewBox && previewTime) {
            previewTime.textContent = data.viewer_slot_label;
            previewBox.classList.remove('hidden');
            previewBox.classList.add('flex');
        }

        if (!data.success) {
            bmClosersCache = [];
            bmSelectedCloserId = null;
            closerInput.value = '';
            if (assignShInput) assignShInput.value = '0';
            list.innerHTML = '';
            if (badge) {
                badge.className = 'crm-badge badge-rose !text-[10px]';
                badge.textContent = 'Invalid Slot';
            }
            msg.className = 'text-xs p-2.5 rounded-xl bg-amber-50 dark:bg-amber-950/35 text-amber-800 dark:text-amber-200 border border-amber-200 dark:border-amber-800 block';
            msg.textContent = data.message || 'Select a valid future date and time.';
            return;
        }

        bmClosersCache = data.all_closers || data.closers || [];
        const available = bmClosersCache.filter(c => c.available);
        const unavailableCount = bmClosersCache.length - available.length;

        const stillValid = available.find(c => Number(c.closer_id) === Number(bmSelectedCloserId));
        bmSelectedCloserId = stillValid ? Number(stillValid.closer_id) : (available.length ? Number(available[0].closer_id) : null);

        if (available.length === 0 && data.fallback_to_sales_head && data.sales_head_available && data.sales_head) {
            bmSalesHeadFallback = true;
            closerInput.value = '';
            if (assignShInput) assignShInput.value = '1';
            submitBtn.disabled = false;

            if (badge) {
                badge.className = 'crm-badge badge-amber !text-[10px]';
                badge.textContent = 'Sales Head Fallback';
            }

            msg.className = 'text-xs p-3 rounded-xl bg-amber-50 dark:bg-amber-950/45 text-amber-900 dark:text-amber-200 border border-amber-300 dark:border-amber-700 block font-semibold';
            msg.textContent = data.fallback_message || 'No Closer is available at this time. This meeting will be assigned to the Sales Head.';

            if (shCard) {
                shCard.classList.remove('hidden');
                shCard.innerHTML = `
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <span class="inline-flex items-center gap-1.5 flex-wrap font-display font-bold text-amber-900 dark:text-amber-200">
                            <span>${esc(String(data.sales_head.name || '').replace(/\s*\((?:sales\s*head|admin|booker|closer)\)/gi, '').trim())}</span>
                            <span class="crm-role-pill crm-role-pill--xs crm-role-pill--admin">Sales Head</span>
                        </span>
                        <span class="crm-badge badge-amber !text-[9px]">Auto-Selected</span>
                    </div>
                    <div class="text-[11px]" style="color: var(--text-secondary);">
                        ${esc(data.sales_head.timezone)} · Slot: <strong>${esc(data.sales_head.local_start_time)} – ${esc(data.sales_head.local_end_time)} ${esc(data.sales_head.local_tz_abbr)}</strong>
                    </div>
                `;
            }
            renderDrawerCloserOptions();
        } else if (available.length === 0) {
            bmSalesHeadFallback = false;
            closerInput.value = '';
            if (assignShInput) assignShInput.value = '0';
            submitBtn.disabled = true;

            if (badge) {
                badge.className = 'crm-badge badge-rose !text-[10px]';
                badge.textContent = 'Slot Unavailable';
            }

            msg.className = 'text-xs p-3 rounded-xl bg-rose-50 dark:bg-rose-950/40 text-rose-800 dark:text-rose-200 border border-rose-200 dark:border-rose-800 block font-medium';
            msg.textContent = data.fallback_message || 'No Closer is available and the Sales Head is also unavailable for this slot. Please select another time slot.';
            renderDrawerCloserOptions();
        } else {
            bmSalesHeadFallback = false;
            closerInput.value = bmSelectedCloserId || '';
            if (assignShInput) assignShInput.value = '0';
            submitBtn.disabled = !bmSelectedCloserId;

            if (badge) {
                badge.className = 'crm-badge badge-emerald !text-[10px]';
                badge.textContent = `${available.length} Available · ${unavailableCount} Busy`;
            }

            msg.className = 'text-xs p-2.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/35 text-emerald-800 dark:text-emerald-200 border border-emerald-200 dark:border-emerald-800 block';
            msg.textContent = `${available.length} Closer(s) available for this slot.`;
            renderDrawerCloserOptions();
        }
    })
    .catch(() => {
        loading.classList.add('hidden');
        msg.className = 'text-xs p-2.5 rounded-xl bg-rose-50 dark:bg-rose-950/35 text-rose-800 dark:text-rose-200 block';
        msg.textContent = 'Error checking Closer availability. Please retry.';
    });
}

function selectDrawerCloser(closerId) {
    const c = bmClosersCache.find(x => Number(x.closer_id) === Number(closerId));
    if (!c || !c.available) return;
    bmSalesHeadFallback = false;
    bmSelectedCloserId = Number(c.closer_id);
    document.getElementById('bm_closer_id').value = bmSelectedCloserId;
    const assignSh = document.getElementById('bm_assign_sales_head');
    if (assignSh) assignSh.value = '0';
    document.getElementById('bm-submit-btn').disabled = false;
    renderDrawerCloserOptions();
}

function renderDrawerCloserOptions() {
    const list = document.getElementById('bm-closer-list');
    if (!list) return;
    if (!bmClosersCache.length) {
        list.innerHTML = `<p class="text-xs text-center py-2" style="color: var(--text-muted);">No active Closers found.</p>`;
        return;
    }

    list.innerHTML = bmClosersCache.map((c) => {
        const isSel = c.available && Number(bmSelectedCloserId) === Number(c.closer_id);
        return `
            <div onclick="${c.available ? `selectDrawerCloser(${Number(c.closer_id)})` : ''}"
                 class="p-2.5 rounded-xl border transition text-xs ${
                    c.available
                        ? (isSel ? 'border-[#365CF5] bg-[#365CF5]/10 cursor-pointer' : 'crm-border cursor-pointer hover:border-[#365CF5]/60')
                        : 'crm-border opacity-65 cursor-not-allowed crm-subtle'
                 }"
                 style="${c.available && !isSel ? 'background-color: var(--bg-card);' : ''}">
                <div class="flex items-center justify-between gap-2">
                    <div class="font-bold flex items-center gap-1.5 flex-wrap">
                        <span>${esc(c.name)}</span>
                        <span class="crm-badge ${c.available ? 'badge-emerald' : 'badge-rose'} !text-[9px] !py-0 !px-1.5">
                            ${c.available ? 'Available' : 'Unavailable'}
                        </span>
                    </div>
                    ${isSel ? '<span class="text-[10px] font-bold text-[#365CF5]">Selected</span>' : ''}
                </div>
                <div class="text-[11px] mt-0.5" style="color: var(--text-muted);">
                    ${esc(c.timezone)} ${c.available ? `· ${esc(c.local_start_time)} – ${esc(c.local_end_time)} ${esc(c.local_tz_abbr)}` : (c.reason ? `· ${esc(c.reason)}` : '')}
                </div>
                ${!c.available && c.next_available_client ? `<div class="text-[10px] mt-1 text-amber-700 dark:text-amber-300">Next free (Client TZ): <strong>${esc(c.next_available_client)}</strong></div>` : ''}
            </div>
        `;
    }).join('');
}

document.getElementById('drawer-booking-form')?.addEventListener('submit', (e) => {
    e.preventDefault();
    const btn = document.getElementById('bm-submit-btn');
    const origHtml = btn.innerHTML;
    btn.disabled = true;
    btn.textContent = 'Booking...';
    hideDrawerFeedback();

    const closerIdVal = document.getElementById('bm_closer_id').value;
    const payload = {
        lead_id: document.getElementById('bm_lead_id').value,
        meeting_mode: 'online',
        sales_person_id: closerIdVal ? Number(closerIdVal) : null,
        meeting_date: document.getElementById('bm_meeting_date').value,
        meeting_time: document.getElementById('bm_meeting_time').value,
        client_timezone: document.getElementById('bm_client_timezone').value,
        agenda: document.getElementById('bm_agenda').value,
        notes: document.getElementById('bm_notes').value,
    };

    fetch(BOARD_CONFIG.meetingStoreUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': BOARD_CONFIG.csrf,
        },
        body: JSON.stringify(payload),
    })
    .then(async (res) => {
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.success) {
            const firstErr = data.errors ? Object.values(data.errors)[0][0] : null;
            throw new Error(firstErr || data.message || 'Unable to book meeting.');
        }
        if (data.calling_column_id && activeLeadId) {
            syncLeadLockAndStatusAcrossViews(activeLeadId, data.calling_column_id, true, 'emerald');
        }
        showDrawerFeedback(data.message || 'Meeting booked successfully!', 'success');
        showBoardFeedback(data.message || 'Meeting booked successfully!', 'success');
        if (activeLeadId) {
            loadLeadPanelData(activeLeadId);
        }
    })
    .catch((err) => {
        showDrawerFeedback(err.message || 'Meeting booking failed.', 'error');
    })
    .finally(() => {
        btn.disabled = !(bmSelectedCloserId || bmSalesHeadFallback);
        btn.innerHTML = origHtml;
        if (window.refreshIcons) window.refreshIcons();
    });
});

/* ==================== Admin Column Management (Add, Rename, Reorder) ==================== */
function openColumnModal(id) {
    const m = document.getElementById(id);
    if (!m) return;
    m.classList.remove('hidden');
    m.classList.add('flex');
}

function closeColumnModal(id) {
    const m = document.getElementById(id);
    if (!m) return;
    m.classList.add('hidden');
    m.classList.remove('flex');
}

document.getElementById('open-add-column-btn')?.addEventListener('click', () => {
    document.getElementById('new_column_name').value = '';
    openColumnModal('addColumnModal');
    setTimeout(() => document.getElementById('new_column_name')?.focus(), 60);
});

document.getElementById('add-column-form')?.addEventListener('submit', (e) => {
    e.preventDefault();
    const name = document.getElementById('new_column_name').value.trim();
    const color = document.getElementById('new_column_color').value;
    if (!name) return;

    fetch(BOARD_CONFIG.columnStoreUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': BOARD_CONFIG.csrf,
        },
        body: JSON.stringify({ name, color }),
    })
    .then(async (res) => {
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Could not add column.');
        }
        closeColumnModal('addColumnModal');
        window.location.reload();
    })
    .catch((err) => showBoardFeedback(err.message, 'error'));
});

function openRenameColumnModal(colId) {
    const wrapper = document.querySelector(`[data-column-wrapper="${colId}"]`);
    if (!wrapper) return;
    document.getElementById('rename_column_id').value = colId;
    document.getElementById('rename_column_name').value = wrapper.getAttribute('data-column-name') || '';
    document.getElementById('rename_column_color').value = wrapper.getAttribute('data-column-color') || 'blue';
    openColumnModal('renameColumnModal');
    setTimeout(() => document.getElementById('rename_column_name')?.focus(), 60);
}

document.getElementById('rename-column-form')?.addEventListener('submit', (e) => {
    e.preventDefault();
    const colId = document.getElementById('rename_column_id').value;
    const name = document.getElementById('rename_column_name').value.trim();
    const color = document.getElementById('rename_column_color').value;
    if (!colId || !name) return;

    fetch(BOARD_CONFIG.columnUpdateUrl.replace('__ID__', colId), {
        method: 'PUT',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': BOARD_CONFIG.csrf,
        },
        body: JSON.stringify({ name, color }),
    })
    .then(async (res) => {
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Could not rename column.');
        }
        const wrapper = document.querySelector(`[data-column-wrapper="${colId}"]`);
        const titleEl = document.querySelector(`[data-col-title="${colId}"]`);
        if (wrapper) {
            wrapper.setAttribute('data-column-name', data.column.name);
            wrapper.setAttribute('data-column-color', data.column.color);
        }
        if (titleEl) {
            titleEl.textContent = data.column.name;
            titleEl.setAttribute('title', data.column.name);
        }
        if (BOARD_CONFIG.columnsMeta[colId]) {
            BOARD_CONFIG.columnsMeta[colId].name = data.column.name;
            BOARD_CONFIG.columnsMeta[colId].color = data.column.color;
        }
        document.querySelectorAll(`#drawer-column-select option[value="${colId}"], .list-status-select option[value="${colId}"]`).forEach((opt) => {
            opt.textContent = data.column.name;
            opt.setAttribute('data-color', data.column.color);
        });
        document.querySelectorAll(`.list-status-select`).forEach((sel) => {
            if (String(sel.value) === String(colId)) {
                applySelectColorClasses(sel, data.column.color);
            }
        });
        closeColumnModal('renameColumnModal');
        showBoardFeedback(data.message || 'Column renamed.', 'success');
    })
    .catch((err) => showBoardFeedback(err.message, 'error'));
});

function reorderColumn(colId, delta) {
    const board = document.getElementById('calling-board-scroll');
    const cols = Array.from(board.querySelectorAll('.calling-board-column'));
    const idx = cols.findIndex(c => String(c.getAttribute('data-column-id')) === String(colId));
    const targetIdx = idx + delta;
    if (idx < 0 || targetIdx < 0 || targetIdx >= cols.length) return;

    if (delta < 0) {
        board.insertBefore(cols[idx], cols[targetIdx]);
    } else {
        board.insertBefore(cols[idx], cols[targetIdx].nextElementSibling);
    }

    const pinnedIds = Array.from(document.querySelectorAll('#calling-board-pinned .calling-board-column'))
        .map(c => Number(c.getAttribute('data-column-id')));
    const scrollableIds = Array.from(board.querySelectorAll('.calling-board-column'))
        .map(c => Number(c.getAttribute('data-column-id')));
    const newOrder = [...pinnedIds, ...scrollableIds];

    fetch(BOARD_CONFIG.columnReorderUrl, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': BOARD_CONFIG.csrf,
        },
        body: JSON.stringify({ order: newOrder }),
    })
    .then(async (res) => {
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'Could not save column order.');
        }
        showBoardFeedback(data.message || 'Column order updated.', 'success');
    })
    .catch((err) => {
        showBoardFeedback(err.message, 'error');
        window.location.reload();
    });
}

/* ==================== Init & Escape Handling ==================== */
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.calling-lead-card').forEach(bindCardEvents);
    document.querySelectorAll('.calling-dropzone').forEach(bindDropzoneEvents);
    refreshColumnCounts();

    const scroller = document.getElementById('calling-board-scroll');
    if (scroller) {
        scroller.addEventListener('dragover', (e) => {
            if (!draggedCard) return;
            e.preventDefault();
            handleDragEdgeAutoScroll(e.clientX);
        });
        scroller.addEventListener('dragleave', (e) => {
            if (!scroller.contains(e.relatedTarget)) {
                stopBoardAutoScroll();
            }
        });
    }
});

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        const addModal = document.getElementById('addColumnModal');
        const renameModal = document.getElementById('renameColumnModal');
        const modalOpen = (addModal && !addModal.classList.contains('hidden'))
            || (renameModal && !renameModal.classList.contains('hidden'));

        if (modalOpen) {
            closeColumnModal('addColumnModal');
            closeColumnModal('renameColumnModal');
            return;
        }
        if (activeLeadId !== null) {
            closeLeadPanel();
            return;
        }
        if (isFullPreview) {
            exitFullPreview();
        }
    }
});
</script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Mehmood\SalesCRM Local\SalesCRM ArtxPro\resources\views/calling_board/index.blade.php ENDPATH**/ ?>