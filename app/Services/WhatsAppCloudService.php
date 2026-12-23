<?php

namespace App\Services;

use App\Models\AlreadyClient;
use App\Models\ContactActivity;
use App\Models\IntegrationLog;
use App\Models\Lead;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Official Meta WhatsApp Cloud API (v21+ with Business App Coexistence) + Local Sandbox Driver.
 * Ready to plug in Meta WABA / Phone Number ID / Token whenever Meta Business Portfolio is created,
 * while remaining 100% testable right now in Sandbox mode!
 */
class WhatsAppCloudService
{
    public function __construct(
        protected NotificationService $notificationService
    ) {}

    public function getOrCreateAccountForUser(User $user): WhatsAppAccount
    {
        return WhatsAppAccount::firstOrCreate(
            ['user_id' => $user->id],
            [
                'display_name' => 'ArtxPro — ' . $user->name,
                'phone_number' => $user->phone,
                'mode' => config('services.whatsapp.mode', 'sandbox'),
                'coexistence_enabled' => true,
                'status' => 'connected',
                'last_synced_at' => now(),
            ]
        );
    }

    /**
     * Find or create a conversation for a contact phone, automatically linking matching CRM Lead / AlreadyClient.
     */
    public function findOrCreateConversation(
        WhatsAppAccount $account,
        string $phone,
        ?string $contactName = null,
        ?Lead $lead = null
    ): WhatsAppConversation {
        $waId = preg_replace('/[^0-9]/', '', $phone) ?: trim($phone);
        $phoneVariants = NormalizationService::phoneMatchVariants($phone);

        if (!$lead && !empty($phoneVariants)) {
            $lead = Lead::whereIn('phone_normalized', $phoneVariants)
                ->orderByDesc('updated_at')
                ->first();
        }

        $alreadyClient = !empty($phoneVariants)
            ? AlreadyClient::whereIn('phone_normalized', $phoneVariants)->first()
            : null;

        $conversation = WhatsAppConversation::firstOrCreate(
            [
                'whatsapp_account_id' => $account->id,
                'wa_id' => $waId,
            ],
            [
                'lead_id' => $lead?->id,
                'already_client_id' => $alreadyClient?->id,
                'contact_name' => $contactName ?: ($lead?->client_name ?: ($lead?->business_name ?: $phone)),
                'contact_phone' => $phone,
                'last_message_at' => now(),
                'window_24h_expires_at' => now()->addHours(24),
            ]
        );

        // Keep Lead/Client linkages updated if newly created
        $dirty = [];
        if ($lead && !$conversation->lead_id) {
            $dirty['lead_id'] = $lead->id;
        }
        if ($alreadyClient && !$conversation->already_client_id) {
            $dirty['already_client_id'] = $alreadyClient->id;
        }
        if ($contactName && empty($conversation->contact_name)) {
            $dirty['contact_name'] = $contactName;
        }
        if (!empty($dirty)) {
            $conversation->update($dirty);
        }

        return $conversation;
    }

    /**
     * Send an outbound text message from CRM (official Meta Graph API OR instant sandbox delivery).
     */
    public function sendTextMessage(WhatsAppConversation $conversation, string $body, User $sender): WhatsAppMessage
    {
        $account = $conversation->account;
        $waMessageId = 'wamid.sandbox.' . Str::uuid();
        $status = 'sent';
        $errorMessage = null;

        if ($account->isOfficial()) {
            $apiVersion = config('services.whatsapp.api_version', 'v21.0');
            $url = "https://graph.facebook.com/{$apiVersion}/{$account->phone_number_id}/messages";

            try {
                $response = Http::timeout(15)
                    ->withToken($account->access_token)
                    ->post($url, [
                        'messaging_product' => 'whatsapp',
                        'recipient_type' => 'individual',
                        'to' => $conversation->wa_id,
                        'type' => 'text',
                        'text' => ['preview_url' => true, 'body' => $body],
                    ]);

                if ($response->successful()) {
                    $waMessageId = $response->json('messages.0.id') ?: $waMessageId;
                    $status = 'sent';
                } else {
                    $status = 'failed';
                    $errorMessage = (string) ($response->json('error.message') ?? $response->body());
                }
            } catch (\Throwable $e) {
                $status = 'failed';
                $errorMessage = $e->getMessage();
            }

            IntegrationLog::create([
                'service' => 'whatsapp',
                'event_name' => 'send_text',
                'status' => $status === 'failed' ? 'failure' : 'success',
                'payload' => ['conversation_id' => $conversation->id, 'to' => $conversation->wa_id],
                'error_message' => $errorMessage,
            ]);
        } else {
            $status = 'delivered';
        }

        return DB::transaction(function () use ($conversation, $body, $sender, $waMessageId, $status, $errorMessage) {
            $msg = WhatsAppMessage::create([
                'conversation_id' => $conversation->id,
                'wa_message_id' => $waMessageId,
                'direction' => 'outbound',
                'origin' => 'crm',
                'message_type' => 'text',
                'body' => $body,
                'status' => $status,
                'error_message' => $errorMessage,
                'sent_by_user_id' => $sender->id,
                'sent_at' => now(),
            ]);

            $conversation->update([
                'last_message_preview' => mb_substr($body, 0, 120),
                'last_message_at' => now(),
            ]);

            $this->logLeadActivityIfLinked($conversation, $sender, 'Outbound WhatsApp: ' . mb_substr($body, 0, 140));

            return $msg;
        });
    }

    /**
     * Send an attachment, recorded voice note, or call recording audio file from CRM.
     */
    public function sendMediaMessage(
        WhatsAppConversation $conversation,
        UploadedFile $file,
        string $messageType,
        User $sender,
        ?string $caption = null,
        ?int $durationSec = null
    ): WhatsAppMessage {
        $storedPath = $file->store('whatsapp_media/' . $conversation->whatsapp_account_id, 'local');
        $mime = $file->getMimeType() ?: 'application/octet-stream';
        $origName = $file->getClientOriginalName();
        $account = $conversation->account;
        $waMessageId = 'wamid.sandbox.media.' . Str::uuid();
        $status = $account->isOfficial() ? 'sent' : 'delivered';
        $errorMessage = null;

        if ($account->isOfficial()) {
            $apiVersion = config('services.whatsapp.api_version', 'v21.0');
            try {
                // Step 1: Upload media to Meta Graph API
                $uploadRes = Http::timeout(25)
                    ->withToken($account->access_token)
                    ->attach('file', file_get_contents($file->getRealPath()), $origName)
                    ->post("https://graph.facebook.com/{$apiVersion}/{$account->phone_number_id}/media", [
                        'messaging_product' => 'whatsapp',
                        'type' => $mime,
                    ]);

                $mediaId = $uploadRes->json('id');
                if ($uploadRes->successful() && $mediaId) {
                    $metaType = match ($messageType) {
                        'image' => 'image',
                        'video' => 'video',
                        'audio', 'voice_note', 'call_recording' => 'audio',
                        default => 'document',
                    };

                    $mediaObj = ['id' => $mediaId];
                    if ($caption && in_array($metaType, ['image', 'video', 'document'], true)) {
                        $mediaObj['caption'] = $caption;
                    }
                    if ($metaType === 'document') {
                        $mediaObj['filename'] = $origName;
                    }

                    $sendRes = Http::timeout(20)
                        ->withToken($account->access_token)
                        ->post("https://graph.facebook.com/{$apiVersion}/{$account->phone_number_id}/messages", [
                            'messaging_product' => 'whatsapp',
                            'to' => $conversation->wa_id,
                            'type' => $metaType,
                            $metaType => $mediaObj,
                        ]);

                    if ($sendRes->successful()) {
                        $waMessageId = $sendRes->json('messages.0.id') ?: $waMessageId;
                    } else {
                        $status = 'failed';
                        $errorMessage = (string) ($sendRes->json('error.message') ?? $sendRes->body());
                    }
                } else {
                    $status = 'failed';
                    $errorMessage = (string) ($uploadRes->json('error.message') ?? 'Media upload failed');
                }
            } catch (\Throwable $e) {
                $status = 'failed';
                $errorMessage = $e->getMessage();
            }
        }

        $previewLabel = match ($messageType) {
            'voice_note' => '🎤 Voice Note',
            'call_recording' => '🎙️ Call Recording: ' . $origName,
            'image' => '🖼️ Image' . ($caption ? ': ' . $caption : ''),
            'video' => '🎬 Video',
            default => '📎 ' . $origName,
        };

        return DB::transaction(function () use (
            $conversation,
            $waMessageId,
            $messageType,
            $caption,
            $storedPath,
            $origName,
            $mime,
            $durationSec,
            $status,
            $errorMessage,
            $sender,
            $previewLabel
        ) {
            $msg = WhatsAppMessage::create([
                'conversation_id' => $conversation->id,
                'wa_message_id' => $waMessageId,
                'direction' => 'outbound',
                'origin' => 'crm',
                'message_type' => $messageType,
                'body' => $caption,
                'media_path' => $storedPath,
                'media_original_name' => $origName,
                'media_mime' => $mime,
                'media_duration_sec' => $durationSec,
                'status' => $status,
                'error_message' => $errorMessage,
                'sent_by_user_id' => $sender->id,
                'sent_at' => now(),
            ]);

            $conversation->update([
                'last_message_preview' => mb_substr($previewLabel, 0, 120),
                'last_message_at' => now(),
            ]);

            $this->logLeadActivityIfLinked($conversation, $sender, $previewLabel);

            return $msg;
        });
    }

    /**
     * Record an inbound customer message OR a mobile phone Coexistence echo (`smb_message_echoes`).
     */
    public function recordWebhookMessage(
        WhatsAppAccount $account,
        string $contactPhone,
        ?string $contactName,
        string $direction,
        string $origin,
        string $messageType,
        ?string $body,
        ?string $waMessageId = null
    ): WhatsAppMessage {
        $conversation = $this->findOrCreateConversation($account, $contactPhone, $contactName);

        if ($waMessageId && WhatsAppMessage::where('wa_message_id', $waMessageId)->exists()) {
            return WhatsAppMessage::where('wa_message_id', $waMessageId)->first();
        }

        $msg = DB::transaction(function () use ($conversation, $account, $direction, $origin, $messageType, $body, $waMessageId) {
            $msg = WhatsAppMessage::create([
                'conversation_id' => $conversation->id,
                'wa_message_id' => $waMessageId ?: ('wamid.' . $origin . '.' . Str::uuid()),
                'direction' => $direction,
                'origin' => $origin,
                'message_type' => $messageType,
                'body' => $body,
                'status' => $direction === 'inbound' ? 'delivered' : 'sent',
                'sent_by_user_id' => $direction === 'outbound' ? $account->user_id : null,
                'sent_at' => now(),
            ]);

            $updates = [
                'last_message_preview' => mb_substr($body ?: '[' . ucfirst($messageType) . ']', 0, 120),
                'last_message_at' => now(),
            ];

            if ($direction === 'inbound') {
                $updates['unread_count'] = $conversation->unread_count + 1;
                $updates['window_24h_expires_at'] = now()->addHours(24);
            }

            $conversation->update($updates);
            $account->update(['last_synced_at' => now()]);

            if ($direction === 'outbound' && $account->user) {
                $this->logLeadActivityIfLinked($conversation, $account->user, 'Phone Synced WhatsApp: ' . mb_substr((string) $body, 0, 140));
            }

            return $msg;
        });

        if ($direction === 'inbound') {
            $this->notificationService->notifyWhatsAppInbound($conversation->fresh(['account.user']), $body ?: ('New ' . $messageType));
        }

        return $msg;
    }

    /**
     * Process an Official Meta WhatsApp Cloud API webhook payload (messages, statuses, and smb_message_echoes).
     */
    public function processMetaWebhookPayload(array $payload): int
    {
        $processed = 0;

        foreach (($payload['entry'] ?? []) as $entry) {
            foreach (($entry['changes'] ?? []) as $change) {
                $field = $change['field'] ?? '';
                $value = $change['value'] ?? [];
                $phoneNumberId = $value['metadata']['phone_number_id'] ?? null;

                $account = $phoneNumberId
                    ? WhatsAppAccount::where('phone_number_id', $phoneNumberId)->first()
                    : WhatsAppAccount::first();

                if (!$account) {
                    continue;
                }

                // 1. Inbound customer messages
                if ($field === 'messages' && !empty($value['messages'])) {
                    $contactsMap = collect($value['contacts'] ?? [])->keyBy('wa_id');

                    foreach ($value['messages'] as $m) {
                        $from = (string) ($m['from'] ?? '');
                        $type = (string) ($m['type'] ?? 'text');
                        $text = $m['text']['body'] ?? $m['image']['caption'] ?? $m['document']['caption'] ?? ('[' . ucfirst($type) . ']');
                        $name = $contactsMap->get($from)['profile']['name'] ?? null;

                        $this->recordWebhookMessage($account, $from, $name, 'inbound', 'customer', $type, $text, $m['id'] ?? null);
                        $processed++;
                    }
                }

                // 2. Coexistence Phone Echoes (messages sent directly from Sales Person's mobile WhatsApp Business App!)
                if ($field === 'smb_message_echoes' && !empty($value['message_echoes'])) {
                    foreach ($value['message_echoes'] as $echo) {
                        $to = (string) ($echo['to'] ?? '');
                        $type = (string) ($echo['type'] ?? 'text');
                        $text = $echo['text']['body'] ?? $echo['image']['caption'] ?? ('[' . ucfirst($type) . ' from Phone]');
                        $this->recordWebhookMessage($account, $to, null, 'outbound', 'phone_echo', $type, $text, $echo['id'] ?? null);
                        $processed++;
                    }
                }

                // 3. Delivery & Read status updates
                if (!empty($value['statuses'])) {
                    foreach ($value['statuses'] as $st) {
                        $wamid = $st['id'] ?? null;
                        $newStatus = $st['status'] ?? null;
                        if ($wamid && in_array($newStatus, ['sent', 'delivered', 'read', 'failed'], true)) {
                            WhatsAppMessage::where('wa_message_id', $wamid)->update(['status' => $newStatus]);
                            $processed++;
                        }
                    }
                }
            }
        }

        return $processed;
    }

    public function verifyWebhookSignature(string $rawBody, ?string $signatureHeader): bool
    {
        $appSecret = trim((string) config('services.whatsapp.app_secret', ''));
        if ($appSecret === '') {
            return true; // Sandbox / unconfigured secret
        }
        if (!$signatureHeader || !str_starts_with($signatureHeader, 'sha256=')) {
            return false;
        }

        $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $appSecret);
        return hash_equals($expected, $signatureHeader);
    }

    protected function logLeadActivityIfLinked(WhatsAppConversation $conversation, User $user, string $notes): void
    {
        if (!$conversation->lead_id) {
            return;
        }

        ContactActivity::create([
            'lead_id' => $conversation->lead_id,
            'user_id' => $user->id,
            'activity_type' => 'whatsapp',
            'contact_date' => now(),
            'outcome' => 'whatsapp_message',
            'notes' => $notes,
        ]);

        Lead::where('id', $conversation->lead_id)->update(['last_contact_date' => now()]);
    }
}
