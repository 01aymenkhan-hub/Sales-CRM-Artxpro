@props([
    'missions' => ['daily' => [], 'weekly' => [], 'monthly' => []],
    'userId' => null,
    'hasConfiguredRules' => true,
])
@php
    $allPeriods = [
        'daily' => ['label' => 'Daily', 'icon' => 'sun', 'accent' => 'text-amber-500'],
        'weekly' => ['label' => 'Weekly', 'icon' => 'calendar-range', 'accent' => 'text-[#365CF5]'],
        'monthly' => ['label' => 'Monthly', 'icon' => 'trophy', 'accent' => 'text-purple-500'],
    ];
    $totalMissions = count($missions['daily'] ?? []) + count($missions['weekly'] ?? []) + count($missions['monthly'] ?? []);
    $boardId = 'mission_board_' . substr(md5(uniqid('', true)), 0, 6);
@endphp

<div class="crm-card p-5 space-y-4" data-mission-board="{{ $boardId }}">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h2 class="font-display font-bold text-base flex items-center gap-2">
                <i data-lucide="target" class="w-4 h-4 text-[#365CF5]"></i> Active &amp; Completed Missions
            </h2>
            <p class="text-xs mt-0.5" style="color: var(--text-muted);">Click any mission to inspect its target, reward, and exact contributing CRM activity.</p>
        </div>

        <div class="inline-flex items-center rounded-xl border crm-border p-0.5 crm-subtle self-start sm:self-auto" role="tablist" aria-label="Mission Period Filter">
            @foreach($allPeriods as $pKey => $pMeta)
                @php $pCount = count($missions[$pKey] ?? []); @endphp
                <button type="button"
                        role="tab"
                        data-mission-tab="{{ $pKey }}"
                        onclick="switchMissionTab('{{ $boardId }}', '{{ $pKey }}')"
                        class="px-3 py-1 rounded-lg text-xs font-semibold transition cursor-pointer {{ $pKey === 'daily' ? 'gam-tab-active' : '' }}">
                    {{ $pMeta['label'] }} <span class="opacity-75">({{ $pCount }})</span>
                </button>
            @endforeach
        </div>
    </div>

    @if($totalMissions === 0)
        <div class="p-6 rounded-2xl crm-subtle border border-dashed crm-border text-center space-y-2">
            <i data-lucide="compass" class="w-8 h-8 mx-auto text-slate-400"></i>
            <div class="font-display font-bold text-sm">No Missions Configured Yet</div>
            <p class="text-xs max-w-md mx-auto" style="color: var(--text-muted);">
                @if(auth()->user()->isAdmin())
                    Configure Daily, Weekly, and Monthly missions in Gamification Settings to drive calling and closing momentum.
                @else
                    Your Sales Head hasn't configured active missions for your role yet. Once added, your progress will update automatically from real CRM activity.
                @endif
            </p>
            @if(auth()->user()->isAdmin())
                <a href="{{ route('gamification.settings') }}" class="btn-primary text-xs py-1.5 mt-2">Configure Gamification Settings</a>
            @endif
        </div>
    @else
        @foreach($allPeriods as $pKey => $pMeta)
            @php $list = $missions[$pKey] ?? []; @endphp
            <div data-mission-panel="{{ $pKey }}" class="{{ $pKey === 'daily' ? '' : 'hidden' }} grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3.5">
                @forelse($list as $m)
                    @php
                        $detailUrl = route('gamification.missions.show', $m['id']) . ($userId ? ('?user_id=' . $userId) : '');
                    @endphp
                    <button type="button"
                            onclick="window.openMissionDetailModal('{{ $detailUrl }}')"
                            class="text-left p-4 rounded-2xl border crm-border crm-card-hover transition cursor-pointer flex flex-col justify-between gap-3 {{ $m['is_completed'] ? 'border-emerald-400/60 bg-emerald-50/40 dark:bg-emerald-950/20' : '' }}"
                            style="{{ !$m['is_completed'] ? 'background-color: var(--bg-card-subtle);' : '' }}">
                        <div class="space-y-2">
                            <div class="flex items-start justify-between gap-2">
                                <div class="w-9 h-9 rounded-xl flex items-center justify-center flex-shrink-0 {{ $m['is_completed'] ? 'bg-emerald-600 text-white gam-badge-art' : 'gam-icon-tile-primary' }}">
                                    <i data-lucide="{{ $m['is_completed'] ? 'check-circle-2' : ($m['icon'] ?? 'target') }}" class="w-4 h-4"></i>
                                </div>
                                <div class="flex items-center gap-1 flex-wrap justify-end">
                                    <span class="crm-badge {{ $m['is_completed'] ? 'badge-emerald' : 'badge-blue' }} !text-[10px]">
                                        {{ $m['is_completed'] ? 'Completed' : 'Active' }}
                                    </span>
                                    @if(($m['reward_points'] ?? 0) > 0)
                                        <span class="crm-badge badge-amber !text-[10px]">+{{ $m['reward_points'] }} pts</span>
                                    @endif
                                </div>
                            </div>

                            <div>
                                <h3 class="font-display font-bold text-sm" style="color: var(--text-primary);">{{ $m['title'] }}</h3>
                                @if(!empty($m['description']))
                                    <p class="text-[11px] mt-0.5 line-clamp-2" style="color: var(--text-muted);">{{ $m['description'] }}</p>
                                @endif
                            </div>
                        </div>

                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between text-[11px]">
                                <span class="font-medium" style="color: var(--text-secondary);">{{ $m['exact_requirement_text'] }}</span>
                                <span class="font-bold {{ $m['is_completed'] ? 'text-emerald-600 dark:text-emerald-400' : 'gam-accent-text' }}">{{ $m['progress_pct'] }}%</span>
                            </div>
                            <div class="gam-bar-track !h-2">
                                <div class="gam-bar-fill {{ $m['is_completed'] ? 'bg-gradient-to-r from-emerald-500 to-teal-400' : '' }}"
                                     data-progress-width="{{ $m['progress_pct'] }}%"></div>
                            </div>
                            @if(!empty($m['badge_name']) || !empty($m['reward_label']))
                                <div class="flex items-center gap-2 pt-1 text-[10px] font-semibold" style="color: var(--text-muted);">
                                    @if(!empty($m['badge_name']))
                                        <span class="inline-flex items-center gap-1"><i data-lucide="award" class="w-3 h-3 text-amber-500"></i> {{ $m['badge_name'] }}</span>
                                    @endif
                                    @if(!empty($m['reward_label']))
                                        <span class="inline-flex items-center gap-1"><i data-lucide="gift" class="w-3 h-3 text-teal-500"></i> {{ $m['reward_label'] }}</span>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </button>
                @empty
                    <div class="col-span-full p-5 rounded-xl crm-subtle border crm-border text-center text-xs" style="color: var(--text-muted);">
                        No active {{ $pMeta['label'] }} missions configured.
                    </div>
                @endforelse
            </div>
        @endforeach
    @endif
</div>

@once
@push('scripts')
<script>
window.switchMissionTab = function(boardId, periodKey) {
    const board = document.querySelector(`[data-mission-board="${boardId}"]`);
    if (!board) return;
    board.querySelectorAll('[data-mission-tab]').forEach((btn) => {
        const active = btn.getAttribute('data-mission-tab') === periodKey;
        btn.classList.toggle('gam-tab-active', active);
    });
    board.querySelectorAll('[data-mission-panel]').forEach((panel) => {
        panel.classList.toggle('hidden', panel.getAttribute('data-mission-panel') !== periodKey);
    });
};
</script>
@endpush
@endonce
