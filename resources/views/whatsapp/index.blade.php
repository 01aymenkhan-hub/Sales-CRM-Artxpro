@extends('layouts.app')

@section('title', 'WhatsApp Control Center')
@section('header_title', 'WhatsApp Control Center')
@section('header_subtitle', 'Official Meta Cloud API + Sandbox Mode — 2-way chats, voice notes, call recordings, labels & Coexistence phone sync')

@section('content')
<div class="space-y-4">
    <!-- Top Control Strip: Account Status, Sales Head Team Inbox Switcher, Settings & New Chat -->
    <div class="crm-card p-3.5 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
            <div class="flex items-center gap-2">
                <span class="w-9 h-9 rounded-xl bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                    <i data-lucide="message-circle" class="w-5 h-5"></i>
                </span>
                <div>
                    <div class="text-xs font-bold flex items-center gap-1.5" style="color: var(--text-primary);">
                        {{ $account->display_name ?: $viewingUser->name }}
                        <span class="crm-badge {{ $account->mode === 'official' ? 'badge-emerald' : 'badge-amber' }} text-[10px]">
                            {{ $account->mode === 'official' ? 'Official Meta Cloud API' : 'Sandbox Mode' }}
                        </span>
                    </div>
                    <div class="text-[11px]" style="color: var(--text-muted);">
                        {{ $account->phone_number ?: 'Set WhatsApp number in Settings' }} · Coexistence: {{ $account->coexistence_enabled ? 'ON' : 'OFF' }}
                    </div>
                </div>
            </div>

            @if(auth()->user()->isAdmin() && $teamUsers->count() > 1)
                <form method="GET" action="{{ route('whatsapp.index') }}" class="flex items-center gap-1.5 pl-3 border-l crm-border">
                    <label class="text-[11px] font-bold" style="color: var(--text-muted);">View Inbox:</label>
                    <select name="account_user_id" onchange="this.form.submit()" class="crm-select text-xs py-1.5 w-auto">
                        @foreach($teamUsers as $u)
                            <option value="{{ $u->id }}" {{ (int) $viewingUser->id === (int) $u->id ? 'selected' : '' }}>
                                {{ $u->name }} ({{ $u->isAdmin() ? 'Head' : 'Sales' }})
                            </option>
                        @endforeach
                    </select>
                </form>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" onclick="window.crmModal.open('wa-new-chat-modal')" class="btn-success text-xs py-2 px-3 cursor-pointer">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i> New Chat
            </button>
            <button type="button" onclick="window.crmModal.open('wa-labels-modal')" class="btn-secondary text-xs py-2 px-3 cursor-pointer">
                <i data-lucide="tags" class="w-3.5 h-3.5"></i> Labels &amp; Quick Replies
            </button>
            <button type="button" onclick="window.crmModal.open('wa-settings-modal')" class="btn-secondary text-xs py-2 px-3 cursor-pointer">
                <i data-lucide="settings" class="w-3.5 h-3.5"></i> WhatsApp Settings
            </button>
        </div>
    </div>

    <!-- Split-Pane WhatsApp Web Workspace -->
    <div class="crm-card overflow-hidden grid grid-cols-1 lg:grid-cols-12 min-h-[640px]">
        <!-- Left Conversations List -->
        <div class="lg:col-span-4 border-b lg:border-b-0 lg:border-r crm-border flex flex-col max-h-[680px]">
            <!-- Search & Label Filter Pills -->
            <div class="p-3 border-b crm-border space-y-2.5">
                <form method="GET" action="{{ route('whatsapp.index') }}" class="flex gap-2">
                    @if(request('account_user_id'))
                        <input type="hidden" name="account_user_id" value="{{ request('account_user_id') }}">
                    @endif
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Search contact or phone..." class="crm-input text-xs py-2 flex-1">
                    <button type="submit" class="btn-secondary text-xs py-1.5 px-2.5 cursor-pointer">
                        <i data-lucide="search" class="w-3.5 h-3.5"></i>
                    </button>
                </form>

                <div class="flex items-center gap-1.5 overflow-x-auto pb-1">
                    <a href="{{ route('whatsapp.index', array_filter(['account_user_id' => request('account_user_id')])) }}"
                       class="px-2.5 py-1 rounded-full text-[11px] font-bold whitespace-nowrap {{ !request('label_id') ? 'bg-[#365CF5] text-white' : 'bg-slate-100 dark:bg-slate-800' }}">
                        All Chats
                    </a>
                    @foreach($labels as $lbl)
                        <a href="{{ route('whatsapp.index', array_filter(['account_user_id' => request('account_user_id'), 'label_id' => $lbl->id])) }}"
                           class="px-2.5 py-1 rounded-full text-[11px] font-bold whitespace-nowrap border transition-all {{ (int) request('label_id') === (int) $lbl->id ? 'ring-2 ring-offset-1 ring-[#365CF5]' : '' }}"
                           style="background-color: {{ $lbl->color }}20; border-color: {{ $lbl->color }}60; color: {{ $lbl->color }};">
                            {{ $lbl->name }}
                        </a>
                    @endforeach
                </div>
            </div>

            <!-- Conversations Scroll List -->
            <div class="flex-1 overflow-y-auto divide-y crm-border">
                @forelse($conversations as $conv)
                    @php $isActive = $activeConversation && (int) $activeConversation->id === (int) $conv->id; @endphp
                    <a href="{{ route('whatsapp.index', array_filter(['account_user_id' => request('account_user_id'), 'label_id' => request('label_id'), 'conversation' => $conv->id])) }}"
                       class="block p-3.5 transition-colors {{ $isActive ? 'bg-[#365CF5]/10 border-l-4 border-l-[#365CF5]' : 'hover:bg-slate-50 dark:hover:bg-slate-900/50' }}">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-1.5">
                                    @if($conv->is_pinned)
                                        <i data-lucide="pin" class="w-3 h-3 text-amber-500 flex-shrink-0"></i>
                                    @endif
                                    <span class="font-bold text-sm truncate" style="color: var(--text-primary);">{{ $conv->contact_name ?: $conv->contact_phone }}</span>
                                </div>
                                <div class="text-[11px] truncate mt-0.5" style="color: var(--text-muted);">{{ $conv->contact_phone }}</div>
                            </div>
                            <div class="text-right flex-shrink-0">
                                @if($conv->last_message_at)
                                    <div class="text-[10px]" style="color: var(--text-muted);">{{ $conv->last_message_at->copy()->timezone('Asia/Karachi')->format('h:i A') }}</div>
                                @endif
                                @if($conv->unread_count > 0)
                                    <span class="inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full bg-emerald-500 text-white text-[10px] font-extrabold mt-1">
                                        {{ $conv->unread_count }}
                                    </span>
                                @endif
                            </div>
                        </div>
                        <p class="text-xs truncate mt-1.5" style="color: var(--text-secondary);">{{ $conv->last_message_preview ?: 'Start conversation...' }}</p>
                        @if($conv->labels->isNotEmpty())
                            <div class="flex flex-wrap gap-1 mt-1.5">
                                @foreach($conv->labels as $cl)
                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold" style="background-color: {{ $cl->color }}22; color: {{ $cl->color }};">
                                        {{ $cl->name }}
                                    </span>
                                @endforeach
                            </div>
                        @endif
                    </a>
                @empty
                    <div class="p-8 text-center">
                        <i data-lucide="message-square-dashed" class="w-10 h-10 mx-auto mb-2 opacity-35" style="color: var(--text-muted);"></i>
                        <p class="text-xs font-semibold" style="color: var(--text-primary);">No conversations yet</p>
                        <p class="text-[11px] mt-1" style="color: var(--text-muted);">Click "+ New Chat" or open WhatsApp from any Lead card.</p>
                    </div>
                @endforelse
            </div>
        </div>

        <!-- Right Active Chat Thread -->
        <div class="lg:col-span-8 flex flex-col max-h-[680px]">
            @if($activeConversation)
                <!-- Contact Header + CRM Links + Labels -->
                <div class="p-3.5 border-b crm-border space-y-2.5 bg-slate-50/70 dark:bg-slate-900/40">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="min-w-0">
                            <h2 class="font-display font-bold text-sm truncate" style="color: var(--text-primary);">
                                {{ $activeConversation->contact_name ?: $activeConversation->contact_phone }}
                            </h2>
                            <div class="text-xs flex flex-wrap items-center gap-2" style="color: var(--text-muted);">
                                <span>{{ $activeConversation->contact_phone }}</span>
                                @if($activeConversation->lead)
                                    <a href="{{ route('leads.show', $activeConversation->lead->id) }}" class="text-[#365CF5] font-semibold hover:underline">
                                        Lead: {{ $activeConversation->lead->business_name }}
                                    </a>
                                @endif
                                @if($activeConversation->alreadyClient)
                                    <a href="{{ route('already_clients.show', $activeConversation->alreadyClient->id) }}" class="text-emerald-600 font-semibold hover:underline">
                                        Client Profile
                                    </a>
                                @endif
                            </div>
                        </div>

                        <div class="flex items-center gap-1.5">
                            <form method="POST" action="{{ route('whatsapp.toggle_pin', $activeConversation->id) }}">
                                @csrf
                                <button type="submit" class="btn-secondary text-xs py-1.5 px-2.5 cursor-pointer" title="Pin/Unpin">
                                    <i data-lucide="pin" class="w-3.5 h-3.5 {{ $activeConversation->is_pinned ? 'text-amber-500' : '' }}"></i>
                                </button>
                            </form>
                            <button type="button" onclick="document.getElementById('wa-sandbox-simulator').classList.toggle('hidden')"
                                    class="btn-secondary text-xs py-1.5 px-2.5 cursor-pointer">
                                <i data-lucide="smartphone" class="w-3.5 h-3.5 text-emerald-500"></i> Simulate Incoming / Phone Sync
                            </button>
                        </div>
                    </div>

                    <!-- Interactive Color-Coded Label Chips -->
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="text-[10px] font-bold uppercase tracking-wider mr-1" style="color: var(--text-muted);">Labels:</span>
                        @php $assignedLabelIds = $activeConversation->labels->pluck('id')->all(); @endphp
                        @foreach($labels as $lbl)
                            @php $applied = in_array($lbl->id, $assignedLabelIds, true); @endphp
                            <form method="POST" action="{{ route('whatsapp.toggle_label', $activeConversation->id) }}" class="inline">
                                @csrf
                                <input type="hidden" name="label_id" value="{{ $lbl->id }}">
                                <button type="submit"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-bold border transition-all cursor-pointer {{ $applied ? 'shadow-xs' : 'opacity-50 hover:opacity-100' }}"
                                        style="background-color: {{ $applied ? $lbl->color : 'transparent' }}; border-color: {{ $lbl->color }}; color: {{ $applied ? '#ffffff' : $lbl->color }};">
                                    {{ $applied ? '✓ ' : '+ ' }}{{ $lbl->name }}
                                </button>
                            </form>
                        @endforeach
                    </div>

                    <!-- Collapsible Sandbox Simulator (Test Inbound Customer Reply OR Phone Coexistence Echo!) -->
                    <form id="wa-sandbox-simulator" method="POST" action="{{ route('whatsapp.simulate', $activeConversation->id) }}"
                          class="hidden pt-2.5 border-t crm-border grid grid-cols-1 sm:grid-cols-12 gap-2">
                        @csrf
                        <select name="direction" class="crm-select text-xs sm:col-span-4">
                            <option value="inbound">Customer Reply (Inbound)</option>
                            <option value="outbound_phone_echo">Sent From Mobile Phone (Coexistence Echo)</option>
                        </select>
                        <input type="text" name="body" required placeholder="Type simulated WhatsApp message..." class="crm-input text-xs sm:col-span-6">
                        <button type="submit" class="btn-primary text-xs py-1.5 sm:col-span-2 cursor-pointer">Simulate</button>
                    </form>
                </div>

                <!-- Messages Timeline -->
                <div id="wa-messages-scroll" class="flex-1 overflow-y-auto p-4 space-y-3 bg-slate-100/60 dark:bg-[#0B1221]">
                    @forelse($messages as $msg)
                        @php $isOut = $msg->direction === 'outbound'; @endphp
                        <div class="flex {{ $isOut ? 'justify-end' : 'justify-start' }}">
                            <div class="max-w-[80%] sm:max-w-[70%] rounded-2xl px-3.5 py-2.5 shadow-xs {{ $isOut ? 'bg-emerald-600 text-white rounded-br-sm' : 'bg-white dark:bg-[#16223B] border crm-border rounded-bl-sm' }}">
                                <!-- Origin & Type Badge -->
                                <div class="flex items-center justify-between gap-3 text-[10px] mb-1 {{ $isOut ? 'text-emerald-100' : 'text-slate-400' }}">
                                    <span class="font-bold">
                                        @if($msg->origin === 'phone_echo')
                                            📱 Phone Synced (Coexistence)
                                        @elseif($isOut)
                                            CRM · {{ $msg->sender?->name ?? 'Agent' }}
                                        @else
                                            {{ $activeConversation->contact_name ?: 'Customer' }}
                                        @endif
                                    </span>
                                    <span>{{ $msg->sent_at?->copy()->timezone('Asia/Karachi')->format('h:i A') }}</span>
                                </div>

                                <!-- Media Rendering: Voice Note / Call Recording / Image / Document -->
                                @if($msg->media_path)
                                    @php $mediaUrl = route('whatsapp.media', $msg->id); @endphp
                                    @if(in_array($msg->message_type, ['voice_note', 'audio', 'call_recording'], true))
                                        <div class="mb-1.5">
                                            <span class="inline-block text-[10px] font-bold uppercase px-1.5 py-0.5 rounded {{ $isOut ? 'bg-white/15 text-white' : 'bg-emerald-500/15 text-emerald-600' }} mb-1">
                                                {{ $msg->message_type === 'call_recording' ? '📞 Call Recording' : '🎙️ Voice Note' }}
                                                @if($msg->media_duration_sec) · {{ gmdate('i:s', $msg->media_duration_sec) }} @endif
                                            </span>
                                            <audio controls src="{{ $mediaUrl }}" class="w-full max-w-[280px] h-9"></audio>
                                        </div>
                                    @elseif($msg->message_type === 'image')
                                        <a href="{{ $mediaUrl }}" target="_blank" class="block mb-1.5">
                                            <img src="{{ $mediaUrl }}" alt="Attachment" class="rounded-xl max-h-56 object-cover">
                                        </a>
                                    @else
                                        <a href="{{ $mediaUrl }}" target="_blank"
                                           class="flex items-center gap-2 p-2 rounded-xl mb-1.5 text-xs font-semibold {{ $isOut ? 'bg-white/15 text-white' : 'bg-slate-100 dark:bg-slate-800' }}">
                                            <i data-lucide="file-text" class="w-4 h-4 flex-shrink-0"></i>
                                            <span class="truncate">{{ $msg->media_original_name ?: 'Download File' }}</span>
                                        </a>
                                    @endif
                                @endif

                                @if($msg->body)
                                    <p class="text-sm whitespace-pre-line leading-relaxed {{ $isOut ? 'text-white' : '' }}" @if(!$isOut) style="color: var(--text-primary);" @endif>{{ $msg->body }}</p>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="h-full flex flex-col items-center justify-center text-center py-12" style="color: var(--text-muted);">
                            <i data-lucide="messages-square" class="w-10 h-10 mb-2 opacity-35"></i>
                            <p class="text-sm font-semibold">No messages in this conversation yet.</p>
                            <p class="text-xs mt-1">Send a text, quick reply, voice note, file, or call recording below.</p>
                        </div>
                    @endforelse
                </div>

                <!-- Composer: Quick Replies + Text + File + Call Recording + Browser Voice Note Recorder -->
                <div class="p-3 border-t crm-border bg-white dark:bg-[#111A2E] space-y-2">
                    @if($quickReplies->isNotEmpty())
                        <div class="flex items-center gap-1.5 overflow-x-auto pb-1">
                            <span class="text-[10px] font-bold uppercase whitespace-nowrap" style="color: var(--text-muted);">Quick:</span>
                            @foreach($quickReplies as $qr)
                                <button type="button" onclick="insertQuickReply(@json($qr->body))"
                                        class="px-2 py-0.5 rounded-lg border crm-border text-[11px] font-semibold hover:border-[#365CF5] whitespace-nowrap cursor-pointer" style="color: var(--text-secondary);">
                                    {{ $qr->shortcut }} · {{ $qr->title }}
                                </button>
                            @endforeach
                        </div>
                    @endif

                    <form id="wa-composer-form" method="POST" action="{{ route('whatsapp.send', $activeConversation->id) }}" enctype="multipart/form-data" class="space-y-2">
                        @csrf
                        <input type="hidden" name="message_type" id="wa-message-type" value="text">
                        <input type="hidden" name="media_duration_sec" id="wa-media-duration" value="">
                        <input type="file" name="media_file" id="wa-media-file" class="hidden" onchange="onWaFilePicked(this)">

                        <div id="wa-attachment-pill" class="hidden items-center justify-between px-3 py-1.5 rounded-lg bg-emerald-500/10 border border-emerald-500/30 text-xs text-emerald-700 dark:text-emerald-300">
                            <span id="wa-attachment-label" class="font-semibold truncate"></span>
                            <button type="button" onclick="clearWaAttachment()" class="text-rose-500 font-bold ml-2 cursor-pointer">✕</button>
                        </div>

                        <div class="flex items-end gap-2">
                            <div class="flex items-center gap-1">
                                <button type="button" onclick="pickWaFile('document')" title="Attach Document / Image"
                                        class="p-2.5 rounded-xl border crm-border hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">
                                    <i data-lucide="paperclip" class="w-4 h-4" style="color: var(--text-secondary);"></i>
                                </button>
                                <button type="button" onclick="pickWaFile('call_recording')" title="Upload Call Recording Audio"
                                        class="p-2.5 rounded-xl border crm-border hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">
                                    <i data-lucide="phone-forwarded" class="w-4 h-4 text-[#365CF5]"></i>
                                </button>
                                <button type="button" id="wa-mic-btn" onclick="toggleVoiceRecording()" title="Record Voice Note"
                                        class="p-2.5 rounded-xl border crm-border hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">
                                    <i data-lucide="mic" class="w-4 h-4 text-rose-500"></i>
                                </button>
                            </div>

                            <textarea name="body" id="wa-body-input" rows="1" placeholder="Type a WhatsApp message..."
                                      class="crm-input text-sm flex-1 resize-none py-2.5"></textarea>

                            <button type="submit" class="btn-success py-2.5 px-4 text-xs cursor-pointer">
                                <i data-lucide="send" class="w-4 h-4"></i> Send
                            </button>
                        </div>
                    </form>
                </div>
            @else
                <div class="flex-1 flex flex-col items-center justify-center p-10 text-center">
                    <div class="w-16 h-16 rounded-2xl bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center mb-4">
                        <i data-lucide="message-circle" class="w-8 h-8"></i>
                    </div>
                    <h3 class="font-display font-bold text-lg" style="color: var(--text-primary);">SalesCRM ArtxPro WhatsApp Control Center</h3>
                    <p class="text-xs mt-1.5 max-w-md" style="color: var(--text-muted);">
                        Select a conversation on the left or start a new chat to manage leads, voice notes, call recordings, and labels right inside the CRM.
                    </p>
                    <button type="button" onclick="window.crmModal.open('wa-new-chat-modal')" class="btn-success text-xs py-2.5 px-4 mt-4 cursor-pointer">
                        <i data-lucide="plus" class="w-4 h-4"></i> Start New WhatsApp Chat
                    </button>
                </div>
            @endif
        </div>
    </div>
</div>

<!-- Modal 1: Start New Chat -->
<div id="wa-new-chat-modal" data-crm-modal class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
    <div class="crm-card max-w-md w-full p-5">
        <div class="flex items-center justify-between mb-4">
            <h3 class="font-display font-bold text-base" style="color: var(--text-primary);">Start New WhatsApp Chat</h3>
            <button type="button" onclick="window.crmModal.close('wa-new-chat-modal')" class="text-slate-400 hover:text-slate-600 cursor-pointer">✕</button>
        </div>
        <form method="POST" action="{{ route('whatsapp.start') }}" class="space-y-3.5">
            @csrf
            <div>
                <label class="crm-label">Pick Existing CRM Lead</label>
                <select name="lead_id" class="crm-select text-xs">
                    <option value="">-- Or enter phone manually below --</option>
                    @foreach($recentLeads as $rl)
                        <option value="{{ $rl->id }}">{{ $rl->business_name }} ({{ $rl->client_name }} · {{ $rl->phone }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="crm-label">Or Phone Number (with country code)</label>
                <input type="text" name="phone" placeholder="+923001234567" class="crm-input text-xs">
            </div>
            <div>
                <label class="crm-label">Contact Name (Optional)</label>
                <input type="text" name="contact_name" placeholder="Client Name" class="crm-input text-xs">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="window.crmModal.close('wa-new-chat-modal')" class="btn-secondary text-xs py-2 px-3 cursor-pointer">Cancel</button>
                <button type="submit" class="btn-success text-xs py-2 px-4 cursor-pointer">Open Chat</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 2: Manage Labels & Quick Replies -->
<div id="wa-labels-modal" data-crm-modal class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
    <div class="crm-card max-w-lg w-full p-5 max-h-[85vh] overflow-y-auto space-y-5">
        <div class="flex items-center justify-between">
            <h3 class="font-display font-bold text-base" style="color: var(--text-primary);">WhatsApp Labels &amp; Quick Replies</h3>
            <button type="button" onclick="window.crmModal.close('wa-labels-modal')" class="text-slate-400 hover:text-slate-600 cursor-pointer">✕</button>
        </div>

        <form method="POST" action="{{ route('whatsapp.labels.store') }}" class="space-y-3 pb-4 border-b crm-border">
            @csrf
            <h4 class="text-xs font-bold uppercase" style="color: var(--text-muted);">Create New Label</h4>
            <div class="grid grid-cols-12 gap-2">
                <input type="text" name="name" required placeholder="Label name (e.g. VIP Client)" class="crm-input text-xs col-span-7">
                <input type="color" name="color" value="#10B981" class="crm-input h-9 p-1 col-span-2">
                <button type="submit" class="btn-primary text-xs col-span-3 cursor-pointer">Add Label</button>
            </div>
            @if(auth()->user()->isAdmin())
                <label class="inline-flex items-center gap-1.5 text-xs cursor-pointer" style="color: var(--text-secondary);">
                    <input type="checkbox" name="is_global" value="1" checked class="rounded border-slate-300 text-[#365CF5]">
                    Make shared across entire sales team
                </label>
            @endif
        </form>

        <form method="POST" action="{{ route('whatsapp.quick_replies.store') }}" class="space-y-3">
            @csrf
            <h4 class="text-xs font-bold uppercase" style="color: var(--text-muted);">Create Quick Reply Template</h4>
            <div class="grid grid-cols-2 gap-2">
                <input type="text" name="shortcut" required placeholder="/intro" class="crm-input text-xs">
                <input type="text" name="title" required placeholder="Company Intro" class="crm-input text-xs">
            </div>
            <textarea name="body" rows="3" required placeholder="Assalam o Alaikum! Sharing our portfolio & services..." class="crm-input text-xs"></textarea>
            <button type="submit" class="btn-primary text-xs py-2 px-4 cursor-pointer">Save Quick Reply</button>
        </form>
    </div>
</div>

<!-- Modal 3: WhatsApp Account, Away Message & Official Meta Cloud API Setup -->
<div id="wa-settings-modal" data-crm-modal class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
    <div class="crm-card max-w-lg w-full p-5 max-h-[85vh] overflow-y-auto">
        <div class="flex items-center justify-between mb-4">
            <h3 class="font-display font-bold text-base" style="color: var(--text-primary);">WhatsApp Account &amp; Cloud API Settings</h3>
            <button type="button" onclick="window.crmModal.close('wa-settings-modal')" class="text-slate-400 hover:text-slate-600 cursor-pointer">✕</button>
        </div>

        <form method="POST" action="{{ route('whatsapp.settings.update') }}" class="space-y-3.5">
            @csrf
            <input type="hidden" name="account_user_id" value="{{ $viewingUser->id }}">

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="crm-label">Display Name *</label>
                    <input type="text" name="display_name" value="{{ $account->display_name }}" required class="crm-input text-xs">
                </div>
                <div>
                    <label class="crm-label">WhatsApp Phone Number</label>
                    <input type="text" name="phone_number" value="{{ $account->phone_number }}" placeholder="+923001234567" class="crm-input text-xs">
                </div>
            </div>

            <div>
                <label class="crm-label">Connection Mode</label>
                <select name="mode" class="crm-select text-xs">
                    <option value="sandbox" {{ $account->mode === 'sandbox' ? 'selected' : '' }}>Sandbox Mode (Local Testing — No Meta Portfolio Needed)</option>
                    <option value="official" {{ $account->mode === 'official' ? 'selected' : '' }}>Official Meta WhatsApp Cloud API (Live v21+)</option>
                </select>
            </div>

            <div class="p-3 rounded-xl border crm-border bg-slate-50/60 dark:bg-slate-900/40 space-y-2.5">
                <div class="text-[11px] font-bold uppercase" style="color: var(--text-muted);">Official Meta Cloud API Credentials (Add Later When Ready)</div>
                <div class="grid grid-cols-2 gap-2.5">
                    <div>
                        <label class="crm-label">Phone Number ID</label>
                        <input type="text" name="phone_number_id" value="{{ $account->phone_number_id }}" placeholder="e.g. 10891234567890" class="crm-input text-xs">
                    </div>
                    <div>
                        <label class="crm-label">WABA ID</label>
                        <input type="text" name="waba_id" value="{{ $account->waba_id }}" placeholder="WhatsApp Business Account ID" class="crm-input text-xs">
                    </div>
                </div>
                <div>
                    <label class="crm-label">Permanent Access Token (Leave blank to keep existing)</label>
                    <input type="password" name="access_token" placeholder="EAA..." class="crm-input text-xs">
                </div>
                <div class="text-[11px]" style="color: var(--text-muted);">
                    Webhook URL: <code class="font-mono">{{ url('/webhooks/whatsapp') }}</code>
                </div>
            </div>

            <div>
                <label class="crm-label">Business Profile About</label>
                <input type="text" name="business_about" value="{{ $account->business_profile['about'] ?? '' }}" placeholder="Digital Agency · Day Shift 09:30–18:30 PKT" class="crm-input text-xs">
            </div>

            <div class="space-y-2">
                <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer" style="color: var(--text-primary);">
                    <input type="checkbox" name="coexistence_enabled" value="1" {{ $account->coexistence_enabled ? 'checked' : '' }} class="rounded border-slate-300 text-emerald-600">
                    Enable Mobile Phone Coexistence Sync (smb_message_echoes)
                </label>
                <br>
                <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer" style="color: var(--text-primary);">
                    <input type="checkbox" name="away_enabled" value="1" {{ ($account->away_settings['enabled'] ?? false) ? 'checked' : '' }} class="rounded border-slate-300 text-[#365CF5]">
                    Enable Auto-Away Message Outside Day Shift
                </label>
                <input type="text" name="away_message" value="{{ $account->away_settings['message'] ?? '' }}" placeholder="Thanks for contacting us! We'll reply during 9:30 AM – 6:30 PM PKT." class="crm-input text-xs">
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="window.crmModal.close('wa-settings-modal')" class="btn-secondary text-xs py-2 px-3 cursor-pointer">Cancel</button>
                <button type="submit" class="btn-primary text-xs py-2 px-4 cursor-pointer">Save Settings</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const scrollBox = document.getElementById('wa-messages-scroll');
    if (scrollBox) scrollBox.scrollTop = scrollBox.scrollHeight;
});

function insertQuickReply(body) {
    const input = document.getElementById('wa-body-input');
    if (input) {
        input.value = body;
        input.focus();
    }
}

function pickWaFile(type) {
    const fileInput = document.getElementById('wa-media-file');
    document.getElementById('wa-message-type').value = type;
    fileInput.accept = type === 'call_recording' ? 'audio/*' : '*/*';
    fileInput.click();
}

function onWaFilePicked(input) {
    if (input.files && input.files[0]) {
        const type = document.getElementById('wa-message-type').value;
        const pill = document.getElementById('wa-attachment-pill');
        const label = document.getElementById('wa-attachment-label');
        label.textContent = (type === 'call_recording' ? '📞 Call Recording: ' : '📎 Attached: ') + input.files[0].name;
        pill.classList.remove('hidden');
        pill.classList.add('flex');
    }
}

function clearWaAttachment() {
    document.getElementById('wa-media-file').value = '';
    document.getElementById('wa-message-type').value = 'text';
    document.getElementById('wa-media-duration').value = '';
    const pill = document.getElementById('wa-attachment-pill');
    pill.classList.add('hidden');
    pill.classList.remove('flex');
}

// Browser MediaRecorder API for Live Voice Notes
let waMediaRecorder = null;
let waAudioChunks = [];
let waRecStartTime = 0;

async function toggleVoiceRecording() {
    const btn = document.getElementById('wa-mic-btn');
    if (waMediaRecorder && waMediaRecorder.state === 'recording') {
        waMediaRecorder.stop();
        btn.classList.remove('bg-rose-500/20', 'border-rose-500');
        return;
    }

    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        alert('Voice recording requires microphone permission in a supported browser.');
        return;
    }

    try {
        const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        waAudioChunks = [];
        waRecStartTime = Date.now();
        waMediaRecorder = new MediaRecorder(stream);

        waMediaRecorder.ondataavailable = (e) => {
            if (e.data.size > 0) waAudioChunks.push(e.data);
        };
        waMediaRecorder.onstop = () => {
            stream.getTracks().forEach(t => t.stop());
            const duration = Math.max(1, Math.round((Date.now() - waRecStartTime) / 1000));
            const blob = new Blob(waAudioChunks, { type: 'audio/webm' });
            const file = new File([blob], `voice_note_${Date.now()}.webm`, { type: 'audio/webm' });
            const dt = new DataTransfer();
            dt.items.add(file);
            document.getElementById('wa-media-file').files = dt.files;
            document.getElementById('wa-message-type').value = 'voice_note';
            document.getElementById('wa-media-duration').value = duration;

            const pill = document.getElementById('wa-attachment-pill');
            document.getElementById('wa-attachment-label').textContent = `🎙️ Voice Note Ready (${duration}s) — click Send`;
            pill.classList.remove('hidden');
            pill.classList.add('flex');
        };

        waMediaRecorder.start();
        btn.classList.add('bg-rose-500/20', 'border-rose-500');
    } catch (err) {
        alert('Could not access microphone: ' + err.message);
    }
}
</script>
@endpush
