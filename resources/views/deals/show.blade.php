@extends('layouts.app')

@section('title', 'Deal: ' . $deal->deal_title)
@section('header_title', 'Deal Closure Package')
@section('header_subtitle', $deal->deal_title . ' · Version ' . $deal->current_version)

@section('content')
<div class="max-w-5xl mx-auto space-y-6 animate-fade-up">
    <!-- Top Deal Summary Card -->
    <div class="crm-card p-6">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 pb-5 border-b crm-border">
            <div>
                <div class="flex items-center gap-2.5 flex-wrap">
                    <h2 class="font-display font-extrabold text-2xl">{{ $deal->deal_title }}</h2>
                    <span class="crm-badge {{ $deal->status === 'admin_approved' ? 'badge-emerald' : ($deal->status === 'admin_returned' ? 'badge-rose' : 'badge-amber') }}">
                        {{ ucwords(str_replace('_', ' ', $deal->status)) }}
                    </span>
                    <span class="crm-badge badge-slate">Version {{ $deal->current_version }}</span>
                </div>
                <p class="text-xs mt-1.5" style="color: var(--text-secondary);">
                    Client: <a href="{{ route('leads.show', $deal->lead_id) }}" class="text-[#365CF5] font-bold hover:underline">{{ $deal->lead?->business_name }}</a>
                    · <x-user-name prefix="Closer: " :user="$deal->closer" role="closer" size="xs" />
                </p>
            </div>
            <div class="text-left sm:text-right">
                <span class="text-[11px] font-bold uppercase tracking-wider block" style="color: var(--text-muted);">Total Contract Value</span>
                <span class="font-display font-extrabold text-3xl text-emerald-600 dark:text-emerald-400">{{ $deal->currency }} {{ number_format($deal->deal_amount, 2) }}</span>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-5 text-xs">
            <div class="p-3.5 rounded-xl crm-subtle border crm-border">
                <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Payment Terms</span>
                <span class="font-semibold mt-1 block">{{ $deal->payment_terms }}</span>
            </div>
            <div class="p-3.5 rounded-xl crm-subtle border crm-border">
                <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Expected Start</span>
                <span class="font-semibold mt-1 block">{{ $deal->expected_start_date ? \Carbon\Carbon::parse($deal->expected_start_date)->format('M d, Y') : 'TBD' }}</span>
            </div>
            <div class="p-3.5 rounded-xl crm-subtle border crm-border">
                <span class="text-[10px] font-bold uppercase block" style="color: var(--text-muted);">Timeline</span>
                <span class="font-semibold mt-1 block">{{ $deal->project_timeline ?: 'Standard' }}</span>
            </div>
        </div>

        <div class="mt-4 p-4 rounded-xl crm-subtle border crm-border text-xs">
            <strong class="block mb-1">Services & Deliverables Sold:</strong>
            <p class="whitespace-pre-line" style="color: var(--text-secondary);">{{ $deal->services_sold }}</p>
            @if($deal->description)
                <strong class="block mt-3 mb-1">Executive Notes:</strong>
                <p class="whitespace-pre-line" style="color: var(--text-secondary);">{{ $deal->description }}</p>
            @endif
        </div>

        @if(!empty($deal->pricing_breakdown))
            <div class="mt-4 overflow-x-auto rounded-xl border crm-border">
                <table class="crm-table">
                    <thead>
                        <tr>
                            <th>Line Item</th>
                            <th>Qty</th>
                            <th>Unit Price</th>
                            <th class="text-right">Line Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($deal->pricing_breakdown as $row)
                            <tr>
                                <td class="font-medium">{{ $row['item'] ?? 'Item' }}</td>
                                <td>{{ $row['quantity'] ?? 1 }}</td>
                                <td>{{ $deal->currency }} {{ number_format((float)($row['unit_price'] ?? 0), 2) }}</td>
                                <td class="text-right font-bold">{{ $deal->currency }} {{ number_format((float)($row['total'] ?? 0), 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if($deal->admin_review_notes)
            <div class="mt-4 p-4 rounded-xl {{ $deal->status === 'admin_approved' ? 'bg-emerald-50 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-800' : 'bg-rose-50 dark:bg-rose-950/30 border-rose-200 dark:border-rose-800' }} border text-xs">
                <strong class="block mb-1">Admin Review Feedback (<x-user-name :user="$deal->adminReviewedByUser" role="admin" size="xs" fallback="Sales Head" />):</strong>
                <p>{{ $deal->admin_review_notes }}</p>
            </div>
        @endif
    </div>

    <!-- Admin Review Controls (Approve or Return with Questions) -->
    @if(auth()->user()->isAdmin() && in_array($deal->status, ['pending_admin', 'resubmitted']))
        <div class="crm-card p-6 border-[#365CF5]/30">
            <h3 class="font-display font-bold text-base mb-1">Admin / Sales Head Decision</h3>
            <p class="text-xs mb-4" style="color: var(--text-muted);">Approving officially converts this prospect into the Global Already Clients Registry and updates verified Closer performance.</p>

            <form action="{{ route('deals.review', $deal->id) }}" method="POST" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <label class="p-4 rounded-xl border crm-border flex items-center gap-3 cursor-pointer hover:border-emerald-500">
                        <input type="radio" name="action" value="approve" checked>
                        <div>
                            <span class="font-bold text-sm text-emerald-600 dark:text-emerald-400 block">Approve Deal Closure</span>
                            <span class="text-[11px]" style="color: var(--text-muted);">Moves client to Already Clients & awards revenue</span>
                        </div>
                    </label>
                    <label class="p-4 rounded-xl border crm-border flex items-center gap-3 cursor-pointer hover:border-rose-500">
                        <input type="radio" name="action" value="return">
                        <div>
                            <span class="font-bold text-sm text-rose-600 dark:text-rose-400 block">Return with Questions</span>
                            <span class="text-[11px]" style="color: var(--text-muted);">Closer must respond & resubmit updated version</span>
                        </div>
                    </label>
                </div>

                <div>
                    <label for="admin_notes" class="crm-label">Mandatory Review Notes / Questions <span class="text-rose-500">*</span></label>
                    <textarea id="admin_notes" name="admin_notes" rows="3" required placeholder="Confirmation details or specific clarifications needed from Closer..." class="crm-input text-xs"></textarea>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="btn-primary">Submit Admin Decision</button>
                </div>
            </form>
        </div>
    @endif

    <!-- Closer Resubmit Form (When Returned by Admin) -->
    @if(($deal->closer_id === auth()->id() || auth()->user()->isAdmin()) && $deal->status === 'admin_returned')
        <div class="crm-card p-6 border-amber-400/50">
            <h3 class="font-display font-bold text-base text-amber-600 dark:text-amber-400 mb-1">Respond to Admin Questions & Resubmit (v{{ $deal->current_version + 1 }})</h3>
            <p class="text-xs mb-4" style="color: var(--text-muted);">Previous version snapshot is preserved automatically in version history.</p>

            <form action="{{ route('deals.resubmit', $deal->id) }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="crm-label">Your Response to Admin Questions <span class="text-rose-500">*</span></label>
                    <textarea name="closer_response" rows="2" required placeholder="Answer Admin's questions clearly..." class="crm-input text-xs"></textarea>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="crm-label">Updated Deal Amount ({{ $deal->currency }}) <span class="text-rose-500">*</span></label>
                        <input type="number" step="0.01" min="1" name="deal_amount" value="{{ $deal->deal_amount }}" required class="crm-input text-xs">
                    </div>
                    <div>
                        <label class="crm-label">Payment Terms <span class="text-rose-500">*</span></label>
                        <input type="text" name="payment_terms" value="{{ $deal->payment_terms }}" required class="crm-input text-xs">
                    </div>
                </div>
                <div>
                    <label class="crm-label">Services Sold <span class="text-rose-500">*</span></label>
                    <textarea name="services_sold" rows="2" required class="crm-input text-xs">{{ $deal->services_sold }}</textarea>
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="btn-purple">Resubmit as Version {{ $deal->current_version + 1 }}</button>
                </div>
            </form>
        </div>
    @endif

    <!-- Supporting Documents & Version History -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div class="crm-card p-5">
            <h3 class="font-display font-bold text-sm mb-3">Supporting Documents ({{ $deal->documents->count() }})</h3>
            <div class="space-y-2">
                @forelse($deal->documents as $doc)
                    <div class="flex items-center justify-between p-3 rounded-xl crm-subtle border crm-border text-xs">
                        <div class="min-w-0">
                            <div class="font-semibold truncate">{{ $doc->original_name }}</div>
                            <div class="text-[10px]" style="color: var(--text-muted);">{{ $doc->formatted_size }} · Uploaded by {{ $doc->uploadedByUser?->clean_name }}</div>
                        </div>
                        <a href="{{ route('documents.download', $doc->id) }}" class="btn-secondary text-xs py-1 px-2.5">Download</a>
                    </div>
                @empty
                    <p class="text-xs text-center py-5" style="color: var(--text-muted);">No documents attached to this deal.</p>
                @endforelse
            </div>
        </div>

        <div class="crm-card p-5">
            <h3 class="font-display font-bold text-sm mb-3">Immutable Revision History ({{ $deal->versions->count() }})</h3>
            <div class="space-y-2.5">
                @forelse($deal->versions as $ver)
                    <div class="p-3 rounded-xl crm-subtle border crm-border text-xs">
                        <div class="flex items-center justify-between">
                            <span class="font-bold">Version {{ $ver->version_number }} · {{ $ver->currency }} {{ number_format($ver->deal_amount, 2) }}</span>
                            <span class="crm-badge badge-slate text-[10px]">{{ ucwords(str_replace('_', ' ', $ver->status_at_version)) }}</span>
                        </div>
                        <div class="text-[11px] mt-1" style="color: var(--text-muted);">By {{ $ver->submittedByUser?->clean_name }} · {{ $ver->created_at->format('M d, Y g:i A') }}</div>
                        @if($ver->admin_question)
                            <div class="mt-1.5 text-rose-600 dark:text-rose-400"><strong>Admin Q:</strong> {{ $ver->admin_question }}</div>
                        @endif
                        @if($ver->closer_response)
                            <div class="mt-1 text-emerald-600 dark:text-emerald-400"><strong>Closer Reply:</strong> {{ $ver->closer_response }}</div>
                        @endif
                    </div>
                @empty
                    <p class="text-xs text-center py-5" style="color: var(--text-muted);">No revision records.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
