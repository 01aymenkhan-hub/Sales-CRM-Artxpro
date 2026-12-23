@extends('layouts.app')

@section('title', 'Global DNC Registry')
@section('header_title', 'Global Do Not Contact (DNC) Registry')
@section('header_subtitle', 'Company-wide contact suppression — overrides all prospecting & imports; Admin-only removal with mandatory reason')

@section('content')
<div class="space-y-6 animate-fade-up">
    <!-- Search & Add DNC Bar -->
    <div class="crm-card p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <form method="GET" action="{{ route('dnc.index') }}" class="flex flex-wrap items-center gap-2 flex-1">
            <div class="relative w-full sm:w-auto sm:flex-1 sm:min-w-[220px]">
                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                    <i data-lucide="search" class="w-4 h-4"></i>
                </span>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Search business name, phone, or email..." class="crm-input !pl-9 text-xs py-2">
            </div>
            <button type="submit" class="btn-primary text-xs py-2">Search</button>
            @if(request()->filled('search'))
                <a href="{{ route('dnc.index') }}" class="btn-secondary text-xs py-2">Reset</a>
            @endif
        </form>

        <button type="button" onclick="window.crmModal.open('add-dnc-modal')" class="btn-danger text-xs py-2">
            <i data-lucide="shield-ban" class="w-4 h-4"></i> Add Record to Global DNC
        </button>
    </div>

    <!-- Active DNC Table -->
    <div class="crm-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="crm-table">
                <thead>
                    <tr>
                        <th>Business & Contact</th>
                        <th>Phone & Email</th>
                        <th>Suppression Reason</th>
                        <th>Added By & Timestamp</th>
                        @if(auth()->user()->isAdmin())<th class="text-right">Admin Control</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @forelse($records as $rec)
                        <tr>
                            <td>
                                <span class="font-display font-bold text-sm block">{{ $rec->business_name ?: 'Unnamed Business' }}</span>
                                @if($rec->website)<span class="text-xs" style="color: var(--text-muted);">{{ $rec->website }}</span>@endif
                            </td>
                            <td>
                                <span class="font-mono text-xs font-semibold text-rose-600 dark:text-rose-400 block">{{ $rec->phone }}</span>
                                @if($rec->email)<span class="text-xs" style="color: var(--text-muted);">{{ $rec->email }}</span>@endif
                            </td>
                            <td class="text-xs max-w-md" style="color: var(--text-secondary);">{{ $rec->reason }}</td>
                            <td class="text-xs">
                                <div class="font-semibold"><x-user-name :user="$rec->addedByUser" size="xs" fallback="System" /></div>
                                <div class="text-[11px]" style="color: var(--text-muted);">{{ $rec->added_at?->format('M d, Y · g:i A') }}</div>
                            </td>
                            @if(auth()->user()->isAdmin())
                                <td class="text-right">
                                    <button type="button"
                                            onclick="openRemoveDncModal({{ $rec->id }}, @js($rec->business_name ?: $rec->phone))"
                                            class="btn-secondary text-xs py-1 px-2.5 text-amber-600 dark:text-amber-400">
                                        Remove DNC
                                    </button>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ auth()->user()->isAdmin() ? 5 : 4 }}" class="text-center py-12 text-sm" style="color: var(--text-muted);">No active records in the Global DNC Registry.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($records->hasPages())
            <div class="p-4 border-t crm-border">{{ $records->links() }}</div>
        @endif
    </div>
</div>

<!-- Add to DNC Modal -->
<div id="add-dnc-modal" data-crm-modal class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
    <div class="crm-card w-full max-w-lg p-6 animate-fade-up">
        <div class="flex items-center justify-between pb-3 border-b crm-border">
            <h3 class="font-display font-bold text-base text-rose-600 dark:text-rose-400">Add Number / Business to Global DNC</h3>
            <button type="button" onclick="window.crmModal.close('add-dnc-modal')" class="p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <form action="{{ route('dnc.store') }}" method="POST" class="space-y-4 mt-4">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="crm-label">Business Name</label>
                    <input type="text" name="business_name" placeholder="Company LLC" class="crm-input text-xs">
                </div>
                <div>
                    <label class="crm-label">Phone Number <span class="text-rose-500">*</span></label>
                    <input type="text" name="phone" required placeholder="+1 555-000-1111" class="crm-input text-xs font-mono">
                </div>
                <div>
                    <label class="crm-label">Email (Optional)</label>
                    <input type="email" name="email" placeholder="contact@domain.com" class="crm-input text-xs">
                </div>
                <div>
                    <label class="crm-label">Website (Optional)</label>
                    <input type="text" name="website" placeholder="https://domain.com" class="crm-input text-xs">
                </div>
            </div>
            <div>
                <label class="crm-label">Mandatory Reason <span class="text-rose-500">*</span></label>
                <textarea name="reason" rows="3" required placeholder="State clearly why this contact must never be approached..." class="crm-input text-xs"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="window.crmModal.close('add-dnc-modal')" class="btn-secondary text-xs">Cancel</button>
                <button type="submit" class="btn-danger text-xs">Add to Global DNC</button>
            </div>
        </form>
    </div>
</div>

@if(auth()->user()->isAdmin())
<!-- Admin Remove DNC Modal (Mandatory Reason) -->
<div id="remove-dnc-modal" data-crm-modal class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
    <div class="crm-card w-full max-w-md p-6 animate-fade-up">
        <div class="flex items-center justify-between pb-3 border-b crm-border">
            <h3 class="font-display font-bold text-base">Admin: Remove DNC Suppression</h3>
            <button type="button" onclick="window.crmModal.close('remove-dnc-modal')" class="p-1 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <p class="text-xs mt-3" style="color: var(--text-secondary);">Removing <strong id="remove-dnc-label"></strong> from DNC is permanently logged in the Audit Trail.</p>
        <form id="remove-dnc-form" method="POST" class="space-y-4 mt-4">
            @csrf
            <div>
                <label class="crm-label">Mandatory Audit Reason <span class="text-rose-500">*</span></label>
                <textarea name="removal_reason" rows="3" required placeholder="Provide verified justification for lifting DNC..." class="crm-input text-xs"></textarea>
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="window.crmModal.close('remove-dnc-modal')" class="btn-secondary text-xs">Cancel</button>
                <button type="submit" class="btn-primary text-xs">Confirm Removal</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
function openRemoveDncModal(id, label) {
    document.getElementById('remove-dnc-form').action = `/dnc/${id}/remove`;
    document.getElementById('remove-dnc-label').textContent = label;
    window.crmModal.open('remove-dnc-modal');
}
</script>
@endpush
