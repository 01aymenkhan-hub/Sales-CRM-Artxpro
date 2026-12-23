<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppLabel;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppQuickReply;
use App\Services\AuditService;
use App\Services\WhatsAppCloudService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Official Meta WhatsApp Cloud API + Sandbox Mode Control Center.
 * Each Sales Person has their own connected WhatsApp account/inbox; Sales Head can view all team inboxes.
 */
class WhatsAppController extends Controller
{
    public function __construct(
        protected WhatsAppCloudService $waService
    ) {}

    public function index(Request $request): View
    {
        $user = Auth::user();

        // Sales Head can switch between any team member's WhatsApp inbox
        $viewingUser = $user;
        if ($user->isAdmin() && $request->filled('account_user_id')) {
            $candidate = User::find((int) $request->input('account_user_id'));
            if ($candidate) {
                $viewingUser = $candidate;
            }
        }

        $account = $this->waService->getOrCreateAccountForUser($viewingUser);

        $convQuery = WhatsAppConversation::with(['labels', 'lead', 'alreadyClient'])
            ->where('whatsapp_account_id', $account->id)
            ->where('is_archived', $request->boolean('archived'));

        if ($request->filled('label_id')) {
            $labelId = (int) $request->input('label_id');
            $convQuery->whereHas('labels', fn($q) => $q->where('whatsapp_labels.id', $labelId));
        }

        if ($request->filled('search')) {
            $s = trim((string) $request->input('search'));
            $convQuery->where(function ($q) use ($s) {
                $q->where('contact_name', 'LIKE', "%{$s}%")
                  ->orWhere('contact_phone', 'LIKE', "%{$s}%")
                  ->orWhere('last_message_preview', 'LIKE', "%{$s}%");
            });
        }

        $conversations = $convQuery
            ->orderByDesc('is_pinned')
            ->orderByDesc('last_message_at')
            ->limit(100)
            ->get();

        $activeConversation = null;
        if ($request->filled('conversation')) {
            $activeConversation = WhatsAppConversation::with(['labels', 'lead', 'alreadyClient', 'account.user'])
                ->where('whatsapp_account_id', $account->id)
                ->find((int) $request->input('conversation'));
        }
        if (!$activeConversation && $conversations->isNotEmpty()) {
            $activeConversation = $conversations->first();
        }

        $messages = collect();
        if ($activeConversation) {
            if ($activeConversation->unread_count > 0 && (int) $viewingUser->id === (int) $user->id) {
                $activeConversation->update(['unread_count' => 0]);
            }
            $messages = $activeConversation->messages()->with('sender')->get();
        }

        $labels = WhatsAppLabel::whereNull('user_id')
            ->orWhere('user_id', $viewingUser->id)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $quickReplies = WhatsAppQuickReply::whereNull('user_id')
            ->orWhere('user_id', $viewingUser->id)
            ->orderBy('shortcut')
            ->get();

        $teamUsers = $user->isAdmin()
            ? User::with('role')->where('status', 'active')->orderBy('name')->get()
            : collect();

        $recentLeads = Lead::query()
            ->when($user->isSalesPerson(), fn($q) => $q->where('assigned_sales_person_id', $user->id)->orWhere('assigned_booker_id', $user->id))
            ->whereNotIn('status', ['dnc'])
            ->orderByDesc('updated_at')
            ->limit(40)
            ->get(['id', 'business_name', 'client_name', 'phone']);

        return view('whatsapp.index', compact(
            'account',
            'viewingUser',
            'conversations',
            'activeConversation',
            'messages',
            'labels',
            'quickReplies',
            'teamUsers',
            'recentLeads'
        ));
    }

    /**
     * Quick-open WhatsApp chat directly from a Lead or Calling Board card!
     */
    public function openLeadChat(Lead $lead): RedirectResponse
    {
        $user = Auth::user();
        if (!$user->canAccessLead($lead)) {
            abort(403);
        }

        $account = $this->waService->getOrCreateAccountForUser($user);
        $conv = $this->waService->findOrCreateConversation(
            $account,
            $lead->phone,
            $lead->client_name ?: $lead->business_name,
            $lead
        );

        return redirect()->route('whatsapp.index', ['conversation' => $conv->id]);
    }

    /**
     * Start a new WhatsApp chat by phone number or lead selection.
     */
    public function startChat(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $validated = $request->validate([
            'phone' => ['required_without:lead_id', 'nullable', 'string', 'max:40'],
            'contact_name' => ['nullable', 'string', 'max:150'],
            'lead_id' => ['nullable', 'integer', 'exists:leads,id'],
        ]);

        $account = $this->waService->getOrCreateAccountForUser($user);
        $lead = !empty($validated['lead_id']) ? Lead::findOrFail($validated['lead_id']) : null;
        $phone = $lead ? $lead->phone : trim((string) $validated['phone']);
        $name = $lead ? ($lead->client_name ?: $lead->business_name) : ($validated['contact_name'] ?? null);

        $conv = $this->waService->findOrCreateConversation($account, $phone, $name, $lead);

        return redirect()->route('whatsapp.index', ['conversation' => $conv->id]);
    }

    /**
     * Send text, document, image, recorded browser voice note, or call recording audio!
     */
    public function sendMessage(Request $request, WhatsAppConversation $conversation): RedirectResponse|JsonResponse
    {
        $user = Auth::user();
        $this->authorizeConversation($conversation, $user);

        $validated = $request->validate([
            'body' => ['nullable', 'string', 'max:4000'],
            'message_type' => ['nullable', 'in:text,image,document,audio,voice_note,video,call_recording'],
            'media_file' => ['nullable', 'file', 'max:25600'],
            'media_duration_sec' => ['nullable', 'integer', 'min:0', 'max:7200'],
        ]);

        if ($request->hasFile('media_file')) {
            $file = $request->file('media_file');
            $type = $validated['message_type'] ?? $this->inferMediaType($file->getMimeType() ?: '');
            $msg = $this->waService->sendMediaMessage(
                $conversation,
                $file,
                $type,
                $user,
                !empty($validated['body']) ? trim($validated['body']) : null,
                isset($validated['media_duration_sec']) ? (int) $validated['media_duration_sec'] : null
            );
        } else {
            $body = trim((string) ($validated['body'] ?? ''));
            if ($body === '') {
                return $request->wantsJson()
                    ? response()->json(['ok' => false, 'message' => 'Message body or media file is required.'], 422)
                    : back()->withErrors(['body' => 'Please enter a message or attach a file/voice note.']);
            }
            $msg = $this->waService->sendTextMessage($conversation, $body, $user);
        }

        if ($request->wantsJson()) {
            return response()->json(['ok' => true, 'message' => $msg]);
        }

        return redirect()->route('whatsapp.index', ['conversation' => $conversation->id]);
    }

    /**
     * Sandbox Simulator: Simulate customer reply OR mobile phone Coexistence echo!
     */
    public function simulateWebhookMessage(Request $request, WhatsAppConversation $conversation): RedirectResponse
    {
        $user = Auth::user();
        $this->authorizeConversation($conversation, $user);

        $validated = $request->validate([
            'direction' => ['required', 'in:inbound,outbound_phone_echo'],
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $direction = $validated['direction'] === 'inbound' ? 'inbound' : 'outbound';
        $origin = $validated['direction'] === 'inbound' ? 'customer' : 'phone_echo';

        $this->waService->recordWebhookMessage(
            $conversation->account,
            $conversation->contact_phone,
            $conversation->contact_name,
            $direction,
            $origin,
            'text',
            trim($validated['body'])
        );

        return redirect()->route('whatsapp.index', ['conversation' => $conversation->id])
            ->with('success', $origin === 'phone_echo' ? 'Simulated mobile WhatsApp phone echo synced into CRM!' : 'Simulated inbound customer reply received!');
    }

    public function toggleLabel(Request $request, WhatsAppConversation $conversation): RedirectResponse
    {
        $user = Auth::user();
        $this->authorizeConversation($conversation, $user);

        $validated = $request->validate([
            'label_id' => ['required', 'integer', 'exists:whatsapp_labels,id'],
        ]);

        $conversation->labels()->toggle([$validated['label_id']]);

        return redirect()->route('whatsapp.index', ['conversation' => $conversation->id]);
    }

    public function togglePin(WhatsAppConversation $conversation): RedirectResponse
    {
        $this->authorizeConversation($conversation, Auth::user());
        $conversation->update(['is_pinned' => !$conversation->is_pinned]);

        return redirect()->route('whatsapp.index', ['conversation' => $conversation->id]);
    }

    public function storeLabel(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'color' => ['required', 'string', 'max:25'],
            'is_global' => ['nullable', 'boolean'],
        ]);

        WhatsAppLabel::create([
            'user_id' => ($user->isAdmin() && $request->boolean('is_global')) ? null : $user->id,
            'name' => trim($validated['name']),
            'color' => trim($validated['color']),
        ]);

        return back()->with('success', 'WhatsApp label created.');
    }

    public function storeQuickReply(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $validated = $request->validate([
            'shortcut' => ['required', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $shortcut = str_starts_with($validated['shortcut'], '/') ? $validated['shortcut'] : '/' . $validated['shortcut'];
        WhatsAppQuickReply::create([
            'user_id' => $user->id,
            'shortcut' => $shortcut,
            'title' => trim($validated['title']),
            'body' => trim($validated['body']),
        ]);

        return back()->with('success', 'Quick reply saved.');
    }

    /**
     * Save per-Sales-Person Official Meta Cloud API credentials, Sandbox/Official mode, and Away/Business Profile settings.
     */
    public function updateAccountSettings(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $targetUser = ($user->isAdmin() && $request->filled('account_user_id'))
            ? User::findOrFail((int) $request->input('account_user_id'))
            : $user;

        $account = $this->waService->getOrCreateAccountForUser($targetUser);

        $validated = $request->validate([
            'display_name' => ['required', 'string', 'max:120'],
            'phone_number' => ['nullable', 'string', 'max:40'],
            'mode' => ['required', 'in:sandbox,official'],
            'phone_number_id' => ['nullable', 'string', 'max:120'],
            'waba_id' => ['nullable', 'string', 'max:120'],
            'access_token' => ['nullable', 'string', 'max:1000'],
            'away_enabled' => ['nullable', 'boolean'],
            'away_message' => ['nullable', 'string', 'max:500'],
            'business_about' => ['nullable', 'string', 'max:255'],
        ]);

        $updates = [
            'display_name' => trim($validated['display_name']),
            'phone_number' => $validated['phone_number'] ?? $account->phone_number,
            'mode' => $validated['mode'],
            'phone_number_id' => $validated['phone_number_id'] ?? $account->phone_number_id,
            'waba_id' => $validated['waba_id'] ?? $account->waba_id,
            'coexistence_enabled' => $request->boolean('coexistence_enabled', true),
            'business_profile' => array_merge($account->business_profile ?? [], [
                'about' => $validated['business_about'] ?? '',
            ]),
            'away_settings' => [
                'enabled' => $request->boolean('away_enabled'),
                'message' => trim((string) ($validated['away_message'] ?? '')),
            ],
            'status' => 'connected',
            'last_synced_at' => now(),
        ];

        if (!empty($validated['access_token'])) {
            $updates['access_token'] = trim($validated['access_token']);
        }

        $account->update($updates);
        AuditService::log('whatsapp_account_updated', $account, null, ['mode' => $account->mode], $user);

        return back()->with('success', 'WhatsApp account & settings updated.');
    }

    /**
     * Securely stream stored WhatsApp media (voice notes, call recordings, attachments).
     */
    public function streamMedia(WhatsAppMessage $message): StreamedResponse
    {
        $conversation = $message->conversation()->with('account')->firstOrFail();
        $this->authorizeConversation($conversation, Auth::user());

        if (!$message->media_path || !Storage::exists($message->media_path)) {
            abort(404);
        }

        return Storage::response($message->media_path, $message->media_original_name ?: 'media');
    }

    /**
     * Public Meta WhatsApp Cloud API Webhook Verification (GET /webhooks/whatsapp).
     */
    public function webhookVerify(Request $request)
    {
        $verifyToken = trim((string) config('services.whatsapp.verify_token', 'artxpro_wa_verify'));
        $mode = $request->query('hub_mode', $request->query('hub.mode'));
        $token = $request->query('hub_verify_token', $request->query('hub.verify_token'));
        $challenge = $request->query('hub_challenge', $request->query('hub.challenge'));

        if ($mode === 'subscribe' && hash_equals($verifyToken, (string) $token)) {
            return response((string) $challenge, 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    /**
     * Public Meta WhatsApp Cloud API Webhook Receiver (POST /webhooks/whatsapp).
     * Processes inbound customer messages, delivery receipts, and Coexistence `smb_message_echoes`.
     */
    public function webhookReceive(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = $request->header('X-Hub-Signature-256');

        if (!$this->waService->verifyWebhookSignature($rawBody, $signature)) {
            return response()->json(['ok' => false, 'message' => 'Invalid webhook signature.'], 403);
        }

        $count = $this->waService->processMetaWebhookPayload($request->all());

        return response()->json(['ok' => true, 'processed' => $count]);
    }

    protected function authorizeConversation(WhatsAppConversation $conversation, User $user): void
    {
        $conversation->loadMissing('account');
        if (!$user->isAdmin() && (int) ($conversation->account?->user_id ?? 0) !== (int) $user->id) {
            abort(403, 'Unauthorized access to this WhatsApp conversation.');
        }
    }

    protected function inferMediaType(string $mime): string
    {
        if (str_starts_with($mime, 'image/')) {
            return 'image';
        }
        if (str_starts_with($mime, 'audio/')) {
            return 'voice_note';
        }
        if (str_starts_with($mime, 'video/')) {
            return 'video';
        }
        return 'document';
    }
}
