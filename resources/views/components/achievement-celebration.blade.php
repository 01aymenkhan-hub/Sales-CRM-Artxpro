@props(['celebrations' => collect()])

@if($celebrations && $celebrations->isNotEmpty())
<div id="achievement-celebration-stack" role="status" aria-live="polite"
     class="fixed bottom-5 right-5 z-[92] flex flex-col gap-3 max-w-sm w-[calc(100vw-2.5rem)] pointer-events-none">
    @foreach($celebrations as $item)
        @php
            if (is_array($item)) {
                $kicker = $item['kicker'] ?? 'Milestone Unlocked!';
                $title = $item['title'] ?? 'Achievement Unlocked';
                $description = $item['description'] ?? '';
                $rewardLabel = $item['reward_label'] ?? null;
                $points = (int) ($item['points'] ?? 0);
                $icon = $item['icon'] ?? 'trophy';
            } else {
                $ach = $item->achievement ?? null;
                $kicker = 'Achievement Unlocked!';
                $title = $item->title_snapshot ?: ($ach?->title ?? 'Achievement');
                $description = $ach?->description ?? '';
                $rewardLabel = $item->reward_snapshot ?: ($ach?->reward_label ?? null);
                $points = (int) ($item->points_snapshot ?? $ach?->points ?? 0);
                $icon = $ach?->icon ?: 'trophy';
            }
        @endphp
        <div class="pointer-events-auto animate-trophy crm-card gam-celebration-card p-4 border-amber-400/60 bg-gradient-to-r from-[#172554] via-[#22326B] to-[#332770] text-white shadow-2xl">
            <div class="flex items-start gap-3">
                <div class="w-11 h-11 rounded-xl bg-amber-400/20 border border-amber-300/50 flex items-center justify-center text-amber-300 flex-shrink-0 gam-badge-art">
                    <i data-lucide="{{ $icon }}" class="w-6 h-6"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[10px] font-bold uppercase tracking-widest text-amber-300">{{ $kicker }}</span>
                        <button type="button" onclick="this.closest('.animate-trophy').remove()" aria-label="Dismiss celebration" class="text-slate-300 hover:text-white cursor-pointer">
                            <i data-lucide="x" class="w-4 h-4"></i>
                        </button>
                    </div>
                    <h4 class="font-display font-bold text-sm mt-0.5 text-white">{{ $title }}</h4>
                    @if($description)
                        <p class="text-xs text-slate-200/90 mt-0.5 leading-snug">{{ $description }}</p>
                    @endif
                    <div class="mt-2 flex flex-wrap items-center gap-1.5">
                        @if($points > 0)
                            <span class="inline-flex items-center gap-1 text-[11px] font-bold text-amber-300 bg-amber-400/15 px-2 py-0.5 rounded-full">
                                <i data-lucide="sparkles" class="w-3 h-3"></i> +{{ $points }} pts
                            </span>
                        @endif
                        @if($rewardLabel)
                            <span class="inline-flex items-center gap-1 text-[11px] font-bold text-teal-200 bg-teal-400/15 px-2 py-0.5 rounded-full">
                                <i data-lucide="gift" class="w-3 h-3"></i> {{ $rewardLabel }}
                            </span>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endforeach
</div>
@endif
