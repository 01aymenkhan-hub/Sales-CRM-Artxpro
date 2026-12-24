<?php

namespace App\Services;

use App\Models\IntegrationLog;
use App\Models\Meeting;
use App\Models\MeetingArtifact;
use App\Models\MeetingParticipant;
use App\Models\User;
use App\Models\UserCalendarConnection;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Google Meet REST API v2 Service + Future-Ready Recording/Transcript Architecture.
 *
 * Strictly factual:
 * - Retrieves genuine conference session times and participant join/leave logs when authorized & supported.
 * - NEVER fabricates attendance, recordings, or transcripts.
 * - NEVER auto-marks a meeting as attended solely because scheduled_end_utc has passed.
 * - Modularly prepared for Google Workspace recording & transcription when upgraded in the future.
 */
class GoogleMeetService
{
    public const MEET_API_BASE = 'https://meet.googleapis.com/v2';

    public function __construct(
        protected GoogleCalendarService $googleCalendarService
    ) {}

    /**
     * Synchronize verified Google Meet conference session details & participant join/leave logs
     * from the Google Meet REST API v2 (where authorized and supported by the organizer's Google account).
     *
     * @return array{ok: bool, message: string, participants_synced: int, workspace_artifacts_supported: bool}
     */
    public function syncMeetingSessionData(Meeting $meeting, ?User $actor = null): array
    {
        if (!$meeting->isGoogleMeet()) {
            return [
                'ok' => false,
                'message' => $meeting->isLegacyZoom()
                    ? 'Historical Zoom meetings are preserved read-only and do not use Google Meet API sync.'
                    : 'Physical meetings do not have Google Meet session metadata.',
                'participants_synced' => 0,
                'workspace_artifacts_supported' => false,
            ];
        }

        $meetingCode = $meeting->google_meet_code ?: Meeting::extractMeetCodeFromUrl($meeting->google_meet_url);
        if (empty($meetingCode) && empty($meeting->google_meet_space_name)) {
            return [
                'ok' => false,
                'message' => 'No Google Meet code found on this meeting yet. Sync the Google Calendar event first.',
                'participants_synced' => 0,
                'workspace_artifacts_supported' => false,
            ];
        }

        $resolved = $this->googleCalendarService->resolveOrganizerConnection($meeting);
        $conn = $resolved['connection'];

        if (!$conn) {
            return [
                'ok' => false,
                'message' => 'The meeting organizer must connect their Google Account to sync Google Meet participant details.',
                'participants_synced' => 0,
                'workspace_artifacts_supported' => false,
            ];
        }

        if (!$conn->hasMeetReadScope()) {
            $conn->update(['reauthorization_required' => true]);
            return [
                'ok' => false,
                'message' => 'Google Meet read permissions are not authorized on this account. Please click Reconnect Account in Integrations.',
                'participants_synced' => 0,
                'workspace_artifacts_supported' => false,
            ];
        }

        $token = $this->googleCalendarService->getValidAccessToken($conn);
        if (!$token) {
            return [
                'ok' => false,
                'message' => $conn->last_error ?: 'Unable to obtain a valid Google OAuth token.',
                'participants_synced' => 0,
                'workspace_artifacts_supported' => false,
            ];
        }

        try {
            // 1. Resolve canonical Meet space name (`spaces/{id}`) using meeting code if needed
            $spaceName = $meeting->google_meet_space_name;
            if (empty($spaceName) && !empty($meetingCode)) {
                $spaceRes = $this->meetGet($conn, $token, self::MEET_API_BASE . '/spaces/' . urlencode($meetingCode));
                if ($spaceRes->status() === 403) {
                    $conn->update([
                        'reauthorization_required' => true,
                        'last_sync_error_code' => 'meet_api_forbidden',
                    ]);
                    $msg = (string) ($spaceRes->json('error.message') ?? 'Google Meet REST API access was denied. Ensure the Google Meet REST API is enabled and reconnect your account.');
                    $meeting->update([
                        'meet_metadata_synced_at' => now(),
                        'meet_metadata_note' => $msg,
                    ]);
                    return [
                        'ok' => false,
                        'message' => $msg,
                        'participants_synced' => 0,
                        'workspace_artifacts_supported' => false,
                    ];
                }
                if ($spaceRes->successful() && !empty($spaceRes->json('name'))) {
                    $spaceName = (string) $spaceRes->json('name');
                    $meeting->google_meet_space_name = $spaceName;
                    $meeting->google_meet_code = $meetingCode;
                    $meeting->save();
                }
            }

            if (empty($spaceName)) {
                $meeting->update([
                    'meet_metadata_synced_at' => now(),
                    'meet_metadata_note' => 'Meet space has not started or is not yet indexed by Google Meet API.',
                ]);
                return [
                    'ok' => true,
                    'message' => 'No active or completed Google Meet session record was found yet for this meeting link.',
                    'participants_synced' => 0,
                    'workspace_artifacts_supported' => false,
                ];
            }

            // 2. Fetch genuine conferenceRecords for this Meet space
            $filter = 'space.name="' . str_replace('"', '', $spaceName) . '"';
            $recordsRes = $this->meetGet($conn, $token, self::MEET_API_BASE . '/conferenceRecords?' . http_build_query([
                'filter' => $filter,
                'pageSize' => 10,
            ]));

            if (!$recordsRes->successful()) {
                $err = (string) ($recordsRes->json('error.message') ?? ('Google Meet API error (HTTP ' . $recordsRes->status() . ')'));
                $meeting->update([
                    'meet_metadata_synced_at' => now(),
                    'meet_metadata_note' => $err,
                ]);
                IntegrationLog::create([
                    'service' => 'google_meet',
                    'event_name' => 'conference_records_sync',
                    'status' => 'failure',
                    'payload' => ['meeting_id' => $meeting->id, 'space' => $spaceName],
                    'error_message' => $err,
                ]);
                return [
                    'ok' => false,
                    'message' => $err,
                    'participants_synced' => 0,
                    'workspace_artifacts_supported' => false,
                ];
            }

            $records = $recordsRes->json('conferenceRecords', []);
            if (empty($records)) {
                $meeting->update([
                    'meet_metadata_synced_at' => now(),
                    'meet_metadata_note' => 'No Google Meet session has started yet. Attendance is only recorded when verified participants join.',
                    'recording_status' => 'unsupported_account',
                    'transcript_status' => 'unsupported_account',
                ]);
                return [
                    'ok' => true,
                    'message' => 'Synced with Google Meet: no live or completed session records exist yet for this link.',
                    'participants_synced' => 0,
                    'workspace_artifacts_supported' => false,
                ];
            }

            // Pick latest conference record
            $latest = $records[0];
            $conferenceRecordName = (string) ($latest['name'] ?? '');
            $actualStart = !empty($latest['startTime']) ? Carbon::parse($latest['startTime'])->utc() : null;
            $actualEnd = !empty($latest['endTime']) ? Carbon::parse($latest['endTime'])->utc() : null;
            $actualDuration = ($actualStart && $actualEnd)
                ? max(1, (int) round($actualStart->diffInSeconds($actualEnd) / 60))
                : null;

            // 3. Fetch genuine participants & participantSessions
            $participantsSynced = 0;
            if ($conferenceRecordName !== '') {
                $participantsSynced = $this->syncParticipantsForConferenceRecord($conn, $token, $meeting, $conferenceRecordName);
            }

            // 4. Modular future-ready Workspace Recording & Transcript retrieval (ONLY if explicitly enabled)
            $workspaceSupported = false;
            if (config('services.google.workspace_artifacts_enabled') && $conferenceRecordName !== '') {
                $workspaceSupported = $this->syncWorkspaceArtifactsIfAvailable($conn, $token, $meeting, $conferenceRecordName);
            } else {
                $meeting->recording_status = 'unsupported_account';
                $meeting->transcript_status = 'unsupported_account';
            }

            $meeting->fill([
                'google_meet_conference_id' => $conferenceRecordName ?: $meeting->google_meet_conference_id,
                'actual_started_at' => $actualStart,
                'actual_ended_at' => $actualEnd,
                'actual_duration_minutes' => $actualDuration,
                'meet_metadata_synced_at' => now(),
                'meet_metadata_note' => $workspaceSupported
                    ? "Verified Google Meet session synced ({$participantsSynced} participant session(s))."
                    : "Verified Google Meet session synced ({$participantsSynced} participant session(s)). " . MeetingArtifact::WORKSPACE_REQUIRED_MESSAGE,
            ])->save();

            IntegrationLog::create([
                'service' => 'google_meet',
                'event_name' => 'conference_records_sync',
                'status' => 'success',
                'payload' => [
                    'meeting_id' => $meeting->id,
                    'actor_id' => $actor?->id,
                    'participants_synced' => $participantsSynced,
                    'actual_duration_minutes' => $actualDuration,
                ],
            ]);

            return [
                'ok' => true,
                'message' => "Google Meet session synced ({$participantsSynced} verified participant record(s) found).",
                'participants_synced' => $participantsSynced,
                'workspace_artifacts_supported' => $workspaceSupported,
            ];
        } catch (Exception $e) {
            Log::warning('Google Meet API sync error: ' . $e->getMessage());
            $meeting->update([
                'meet_metadata_synced_at' => now(),
                'meet_metadata_note' => 'Sync error: ' . $e->getMessage(),
            ]);
            return [
                'ok' => false,
                'message' => 'Google Meet sync failed: ' . $e->getMessage(),
                'participants_synced' => 0,
                'workspace_artifacts_supported' => false,
            ];
        }
    }

    protected function syncParticipantsForConferenceRecord(
        UserCalendarConnection $conn,
        string &$token,
        Meeting $meeting,
        string $conferenceRecordName
    ): int {
        $partRes = $this->meetGet($conn, $token, self::MEET_API_BASE . '/' . ltrim($conferenceRecordName, '/') . '/participants?pageSize=100');
        if (!$partRes->successful()) {
            return 0;
        }

        $participants = $partRes->json('participants', []);
        $synced = 0;

        foreach ($participants as $p) {
            $extId = (string) ($p['name'] ?? '');
            if ($extId === '') {
                continue;
            }

            $type = 'signed_in';
            $displayName = null;
            if (!empty($p['signedinUser'])) {
                $type = 'signed_in';
                $displayName = $p['signedinUser']['displayName'] ?? 'Signed-in Participant';
            } elseif (!empty($p['anonymousUser'])) {
                $type = 'anonymous';
                $displayName = $p['anonymousUser']['displayName'] ?? 'Guest Participant';
            } elseif (!empty($p['phoneUser'])) {
                $type = 'phone';
                $displayName = $p['phoneUser']['displayName'] ?? 'Phone Participant';
            }

            $joinedAt = !empty($p['earliestStartTime']) ? Carbon::parse($p['earliestStartTime'])->utc() : null;
            $leftAt = !empty($p['latestEndTime']) ? Carbon::parse($p['latestEndTime'])->utc() : null;
            $durationSec = ($joinedAt && $leftAt) ? max(0, (int) $joinedAt->diffInSeconds($leftAt)) : null;

            MeetingParticipant::updateOrCreate(
                [
                    'meeting_id' => $meeting->id,
                    'external_participant_id' => $extId,
                ],
                [
                    'display_name' => $displayName,
                    'participant_type' => $type,
                    'joined_at' => $joinedAt,
                    'left_at' => $leftAt,
                    'duration_seconds' => $durationSec,
                    'source' => 'google_meet_api',
                ]
            );
            $synced++;
        }

        return $synced;
    }

    /**
     * Modular Google Workspace Recordings & Transcripts retrieval (only executes when GOOGLE_WORKSPACE_ARTIFACTS_ENABLED=true).
     * Never invents data; gracefully falls back to `unsupported_account` on 403/404 for standard Gmail accounts.
     */
    protected function syncWorkspaceArtifactsIfAvailable(
        UserCalendarConnection $conn,
        string &$token,
        Meeting $meeting,
        string $conferenceRecordName
    ): bool {
        $supported = false;

        // Recordings
        $recRes = $this->meetGet($conn, $token, self::MEET_API_BASE . '/' . ltrim($conferenceRecordName, '/') . '/recordings');
        if ($recRes->successful()) {
            $supported = true;
            $recordings = $recRes->json('recordings', []);
            if (!empty($recordings)) {
                foreach ($recordings as $rec) {
                    $driveDest = $rec['driveDestination'] ?? [];
                    MeetingArtifact::updateOrCreate(
                        [
                            'meeting_id' => $meeting->id,
                            'artifact_type' => MeetingArtifact::TYPE_RECORDING,
                            'external_id' => (string) ($rec['name'] ?? ''),
                        ],
                        [
                            'provider' => 'google_drive',
                            'drive_file_id' => $driveDest['file'] ?? null,
                            'title' => $meeting->title . ' — Recording',
                            'playback_url' => $driveDest['exportUri'] ?? null,
                            'download_url' => $driveDest['exportUri'] ?? null,
                            'status' => strtolower((string) ($rec['state'] ?? 'ready')),
                            'started_at' => !empty($rec['startTime']) ? Carbon::parse($rec['startTime'])->utc() : null,
                            'ended_at' => !empty($rec['endTime']) ? Carbon::parse($rec['endTime'])->utc() : null,
                        ]
                    );
                }
                $meeting->recording_status = 'ready';
            } else {
                $meeting->recording_status = 'not_available';
            }
        } else {
            $meeting->recording_status = 'unsupported_account';
        }

        // Transcripts
        $trRes = $this->meetGet($conn, $token, self::MEET_API_BASE . '/' . ltrim($conferenceRecordName, '/') . '/transcripts');
        if ($trRes->successful()) {
            $supported = true;
            $transcripts = $trRes->json('transcripts', []);
            if (!empty($transcripts)) {
                foreach ($transcripts as $tr) {
                    $docsDest = $tr['docsDestination'] ?? [];
                    $trName = (string) ($tr['name'] ?? '');
                    $entries = [];
                    if ($trName !== '') {
                        $entriesRes = $this->meetGet($conn, $token, self::MEET_API_BASE . '/' . ltrim($trName, '/') . '/entries?pageSize=200');
                        if ($entriesRes->successful()) {
                            foreach ($entriesRes->json('transcriptEntries', []) as $entry) {
                                $entries[] = [
                                    'speaker' => $entry['participant'] ?? 'Speaker',
                                    'text' => $entry['text'] ?? '',
                                    'start_time' => $entry['startTime'] ?? null,
                                    'end_time' => $entry['endTime'] ?? null,
                                    'language_code' => $entry['languageCode'] ?? null,
                                ];
                            }
                        }
                    }

                    MeetingArtifact::updateOrCreate(
                        [
                            'meeting_id' => $meeting->id,
                            'artifact_type' => MeetingArtifact::TYPE_TRANSCRIPT,
                            'external_id' => $trName,
                        ],
                        [
                            'provider' => 'google_drive',
                            'drive_file_id' => $docsDest['document'] ?? null,
                            'title' => $meeting->title . ' — Transcript',
                            'playback_url' => $docsDest['exportUri'] ?? null,
                            'download_url' => $docsDest['exportUri'] ?? null,
                            'status' => strtolower((string) ($tr['state'] ?? 'ready')),
                            'entries_json' => $entries,
                            'started_at' => !empty($tr['startTime']) ? Carbon::parse($tr['startTime'])->utc() : null,
                            'ended_at' => !empty($tr['endTime']) ? Carbon::parse($tr['endTime'])->utc() : null,
                        ]
                    );
                }
                $meeting->transcript_status = 'ready';
            } else {
                $meeting->transcript_status = 'not_available';
            }
        } else {
            $meeting->transcript_status = 'unsupported_account';
        }

        return $supported;
    }

    /**
     * Build structured, truthful view model for the future-ready Recording & Transcription UI section.
     */
    public function getArtifactsViewModel(Meeting $meeting): array
    {
        $meeting->loadMissing(['artifacts', 'participants']);
        $recordings = $meeting->artifacts->where('artifact_type', MeetingArtifact::TYPE_RECORDING)->values();
        $transcripts = $meeting->artifacts->where('artifact_type', MeetingArtifact::TYPE_TRANSCRIPT)->values();
        $workspaceEnabled = (bool) config('services.google.workspace_artifacts_enabled', false);

        return [
            'workspace_enabled' => $workspaceEnabled,
            'unsupported_message' => MeetingArtifact::WORKSPACE_REQUIRED_MESSAGE,
            'recordings' => $recordings,
            'transcripts' => $transcripts,
            'has_recordings' => $recordings->isNotEmpty(),
            'has_transcripts' => $transcripts->isNotEmpty(),
            'recording_status' => $meeting->recording_status ?: 'unsupported_account',
            'transcript_status' => $meeting->transcript_status ?: 'unsupported_account',
            'consent_required' => (bool) ($meeting->recording_consent_required ?? true),
        ];
    }

    protected function meetGet(UserCalendarConnection $conn, string &$token, string $url)
    {
        $res = Http::timeout(15)->withToken($token)->get($url);
        if ($res->status() === 401) {
            $refreshed = $this->googleCalendarService->refreshAccessToken($conn);
            if ($refreshed) {
                $token = $refreshed;
                $res = Http::timeout(15)->withToken($token)->get($url);
            }
        }
        if (in_array($res->status(), [429, 503], true)) {
            usleep(350000);
            $res = Http::timeout(15)->withToken($token)->get($url);
        }
        return $res;
    }
}
