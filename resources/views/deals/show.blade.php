@extends('layouts.app')

@section('title', $deal->deal_title)
@section('header_title', $deal->deal_title)
@section('header_subtitle', ($deal->lead?->business_name ?? 'Client') . ' · ' . $deal->currency . ' ' . number_format($deal->deal_amount, 0))

@section('content')
<div class="space-y-6">
    <!-- Primary Payment Receipt Upload CTA (When NOT YET WON!) -->
    @if(!$deal->isWon())
        <div class="crm-card p-6 border-2 border-emerald-400/60 bg-emerald-50/50 dark:bg-emerald-950/20">
            <div class="flex flex-wrap items-start justify-between gap-4 mb-4">
                <div>
                    <span class="crm-badge badge-amber mb-2">Step 2: Finalize Closure</span>
                    <h2 class="font-display font-extrabold text-lg" style="color: var(--text-primary);">
                        Attach Client Payment Receipt to Close Deal as WON
                    </h2>
                    <p class="text-xs mt-1" style="color: var(--text-secondary);">
                        Lead remains open until the payment receipt is uploaded. Uploading immediately marks this deal <strong>Won</strong>, registers the client in Already Clients, creates the Client Project workspace, notifies Sales Head &amp; Slack!
                    </p>
                </div>
            </div>

            <form method="POST" action="{{ route('deals.payment_receipt', $deal->id) }}" enctype="multipart/form-data"
                  class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                @csrf
                <div class="md:col-span-5">
                    <label class="crm-label">Client Payment Receipt (PDF / Image) <span class="text-rose-500">*</span></label>
                    <input type="file" name="payment_receipt" required accept=".pdf,.jpg,.jpeg,.png,.webp" class="crm-input py-1.5 text-xs bg-white dark:bg-[#111A2E]">
                </div>
                <div class="md:col-span-3">
                    <label class="crm-label">Transaction / Bank Ref (Optional)</label>
                    <input type="text" name="payment_reference" placeholder="e.g. IBFT-983412" class="crm-input text-xs bg-white dark:bg-[#111A2E]">
                </div>
                <div class="md:col-span-2">
                    <label class="crm-label">Payment Date</label>
                    <input type="date" name="payment_received_at" value="{{ now('Asia/Karachi')->format('Y-m-d') }}" class="crm-input text-xs bg-white dark:bg-[#111A2E]">
                </div>
                <div class="md:col-span-2">
                    <button type="submit" class="btn-success w-full py-2.5 text-xs justify-center cursor-pointer">
                        <i data-lucide="check-circle-2" class="w-4 h-4"></i> Mark Deal WON
                    </button>
                </div>
            </form>
        </div>
    @else
        <!-- Deal Won Verified Banner -->
        <div class="crm-card p-5 border-2 border-emerald-500/50 bg-emerald-50/50 dark:bg-emerald-950/20 flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <div class="w-11 h-11 rounded-2xl bg-emerald-500 text-white flex items-center justify-center flex-shrink-0">
                    <i data-lucide="trophy" class="w-6 h-6"></i>
                </div>
                <div>
                    <div class="font-display font-extrabold text-base text-emerald-800 dark:text-emerald-200">
                        Deal Officially WON — Payment Receipt Verified
                    </div>
                    <div class="text-xs text-emerald-700 dark:text-emerald-300">
                        Won on {{ $deal->won_at?->copy()->timezone('Asia/Karachi')->format('M d, Y h:i A') }} PKT
                        @if($deal->payment_reference) · Ref: <strong>{{ $deal->payment_reference }}</strong> @endif
                        · {{ $deal->client_type === 'existing_client' ? 'Existing Client Upsell' : 'New Client Win' }}
                    </div>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                @if($deal->paymentReceiptDocument)
                    <a href="{{ route('documents.download', $deal->paymentReceiptDocument->id) }}" class="btn-secondary text-xs py-2 px-3">
                        <i data-lucide="receipt" class="w-3.5 h-3.5 text-emerald-600"></i> Download Receipt
                    </a>
                @endif
                @if($deal->clientProject)
                    <a href="{{ route('projects.show', $deal->clientProject->id) }}" class="btn-primary text-xs py-2 px-4">
                        <i data-lucide="briefcase" class="w-3.5 h-3.5"></i> Open Client Project
                    </a>
                @endif
                @if($deal->alreadyClient)
                    <a href="{{ route('already_clients.show', $deal->alreadyClient->id) }}" class="btn-secondary text-xs py-2 px-3">
                        Client Profile
                    </a>
                @endif
            </div>
        </div>
    @endif

    <!-- Deal Details Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-8 crm-card p-6 space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-4 border-b crm-border">
                <div>
                    <span class="crm-badge {{ $deal->client_type === 'existing_client' ? 'badge-emerald' : 'badge-blue' }}">
                        {{ $deal->client_type === 'existing_client' ? 'Existing Client Upsell' : 'New Client Deal' }}
                    </span>
                    <span class="crm-badge badge-slate ml-1">
                        {{ $deal->delivery_type === 'recurring_retainer' ? 'Retainer (' . ucfirst($deal->retainer_cadence ?: 'monthly') . ')' : 'Milestone Project' }}
                    </span>
                </div>
                <div class="font-display font-extrabold text-2xl text-emerald-600 dark:text-emerald-400">
                    {{ $deal->currency }} {{ number_format($deal->deal_amount, 0) }}
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                <div><span style="color: var(--text-muted);">Company / Client</span><div class="font-bold text-sm mt-0.5"><a href="{{ route('leads.show', $deal->lead_id) }}" class="text-[#365CF5] hover:underline">{{ $deal->lead?->business_name }}</a></div></div>
                <div><span style="color: var(--text-muted);">Sales Person</span><div class="font-bold text-sm mt-0.5">{{ $deal->salesPerson?->name ?? $deal->closer?->name }}</div></div>
                <div><span style="color: var(--text-muted);">Service / Package</span><div class="font-bold mt-0.5">{{ $deal->service?->name ?? $deal->services_sold }}</div></div>
                <div><span style="color: var(--text-muted);">Payment Terms</span><div class="font-bold mt-0.5">{{ $deal->payment_terms }}</div></div>
                <div><span style="color: var(--text-muted);">Timeline</span><div class="font-bold mt-0.5">{{ $deal->project_timeline ?: '—' }}</div></div>
                <div><span style="color: var(--text-muted);">Expected Start</span><div class="font-bold mt-0.5">{{ $deal->expected_start_date?->format('M d, Y') ?: '—' }}</div></div>
            </div>

            @if($deal->description)
                <div class="pt-4 border-t crm-border">
                    <div class="text-xs font-bold uppercase mb-1" style="color: var(--text-muted);">Scope Summary</div>
                    <p class="text-sm whitespace-pre-line" style="color: var(--text-secondary);">{{ $deal->description }}</p>
                </div>
            @endif

            @if($deal->documents->isNotEmpty())
                <div class="pt-4 border-t crm-border">
                    <div class="text-xs font-bold uppercase mb-2" style="color: var(--text-muted);">Attached Documents ({{ $deal->documents->count() }})</div>
                    <div class="space-y-2">
                        @foreach($deal->documents as $doc)
                            <div class="flex items-center justify-between p-2.5 rounded-xl border crm-border text-xs">
                                <a href="{{ route('documents.download', $doc->id) }}" class="font-semibold text-[#365CF5] hover:underline">{{ $doc->original_name }}</a>
                                <span class="crm-badge {{ $doc->category === 'payment_receipt' ? 'badge-emerald' : 'badge-slate' }} text-[10px]">{{ ucwords(str_replace('_', ' ', $doc->category)) }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <!-- Right: Revision Notes / Sales Head Optional Feedback -->
        <div class="lg:col-span-4 space-y-5">
            @if($deal->status === 'admin_returned' && $deal->admin_review_notes)
                <div class="crm-card p-5 border border-rose-400/60 bg-rose-50/50 dark:bg-rose-950/20">
                    <h3 class="font-display font-bold text-sm text-rose-700 dark:text-rose-300">Revision Notes from Sales Head</h3>
                    <p class="text-xs mt-1.5">{{ $deal->admin_review_notes }}</p>
                </div>
            @endif

            @if(auth()->user()->isAdmin() && !$deal->isWon())
                <div class="crm-card p-5">
                    <h3 class="font-display font-bold text-sm mb-2" style="color: var(--text-primary);">Sales Head Note / Return for Edit</h3>
                    <form method="POST" action="{{ route('deals.review', $deal->id) }}" class="space-y-3">
                        @csrf
                        <input type="hidden" name="action" value="return">
                        <textarea name="admin_notes" rows="3" required placeholder="Specify any price/scope adjustment needed..." class="crm-input text-xs"></textarea>
                        <button type="submit" class="btn-secondary w-full text-xs py-2 cursor-pointer">Send Revision Note</button>
                    </form>
                </div>
            @endif

            @if($deal->status === 'admin_returned')
                <div class="crm-card p-5">
                    <h3 class="font-display font-bold text-sm mb-3" style="color: var(--text-primary);">Update &amp; Resubmit Deal</h3>
                    <form method="POST" action="{{ route('deals.resubmit', $deal->id) }}" class="space-y-3">
                        @csrf
                        <input type="number" step="0.01" name="deal_amount" value="{{ $deal->deal_amount }}" required class="crm-input text-xs">
                        <input type="text" name="services_sold" value="{{ $deal->services_sold }}" required class="crm-input text-xs">
                        <input type="text" name="payment_terms" value="{{ $deal->payment_terms }}" required class="crm-input text-xs">
                        <textarea name="closer_response" rows="2" required placeholder="Response / changes made..." class="crm-input text-xs"></textarea>
                        <button type="submit" class="btn-primary w-full text-xs py-2 cursor-pointer">Resubmit Deal</button>
                    </form>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
