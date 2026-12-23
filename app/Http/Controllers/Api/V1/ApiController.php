<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DealClosureRequest;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\User;
use App\Support\TimezoneHelper;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

abstract class ApiController extends Controller
{
    protected function ok(mixed $data = null, string $message = 'OK', int $status = 200, array $meta = []): JsonResponse
    {
        $payload = [
            'success' => true,
            'message' => $message,
            'data' => $data,
        ];

        if (!empty($meta)) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload, $status);
    }

    protected function created(mixed $data = null, string $message = 'Created successfully.', array $meta = []): JsonResponse
    {
        return $this->ok($data, $message, 201, $meta);
    }

    protected function fail(string $message, int $status = 422, array $errors = [], array $extra = []): JsonResponse
    {
        $payload = array_merge([
            'success' => false,
            'message' => $message,
        ], $extra);

        if (!empty($errors)) {
            $payload['errors'] = $errors;
        }

        return response()->json($payload, $status);
    }

    protected function paginated(
        LengthAwarePaginator $paginator,
        ?callable $mapper = null,
        string $message = 'OK',
        array $extraMeta = []
    ): JsonResponse {
        $collection = $paginator->getCollection();
        $items = $mapper ? $collection->map($mapper)->values()->all() : $collection->values()->all();

        $meta = array_merge($extraMeta, [
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'has_more_pages' => $paginator->hasMorePages(),
            ],
        ]);

        return $this->ok($items, $message, 200, $meta);
    }

    protected function currentUser(): User
    {
        /** @var User $user */
        $user = Auth::user();
        return $user;
    }

    protected function serializeUser(User $user): array
    {
        $user->loadMissing('role');

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'status' => $user->status,
            'country' => $user->country,
            'timezone' => $user->timezone ?: 'UTC',
            'theme_preference' => $user->effectiveTheme(),
            'role' => $user->role?->name,
            'role_id' => $user->role_id,
            'role_display_name' => $user->role?->display_name,
            'initials' => $user->initials,
            'avatar_url' => $user->avatar_path ? route('api.v1.users.avatar', $user->id) . '?v=' . ($user->updated_at?->timestamp ?? 1) : null,
            'active_profile_title' => $user->activeProfileTitle(),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }

    protected function serializeLead(Lead $lead, ?User $viewer = null): array
    {
        $viewerTz = $viewer?->timezone ?: config('app.timezone', 'UTC');
        $lead->loadMissing(['assignedBooker:id,name,email', 'assignedCloser:id,name,email', 'callingColumn:id,name,slug,system_key,color', 'additionalPhones']);

        return [
            'id' => $lead->id,
            'business_name' => $lead->business_name,
            'client_name' => $lead->client_name,
            'phone' => $lead->phone,
            'phone_normalized' => $lead->phone_normalized,
            'additional_phones' => $lead->additionalPhones->map(fn($p) => [
                'id' => $p->id,
                'phone' => $p->phone,
                'label' => $p->label,
            ])->values()->all(),
            'email' => $lead->email,
            'website' => $lead->website,
            'website_domain' => $lead->website_domain,
            'country' => $lead->country,
            'city' => $lead->city,
            'area' => $lead->location,
            'location' => $lead->location,
            'industry' => $lead->industry,
            'lead_source' => $lead->lead_source,
            'source_of_lead' => $lead->source_of_lead,
            'source_of_person' => $lead->source_of_person,
            'notes' => $lead->notes,
            'customer_response' => $lead->customer_response,
            'document_link' => $lead->document_link,
            'status' => $lead->status,
            'status_label' => ucwords(str_replace('_', ' ', (string) $lead->status)),
            'calling_column' => $lead->callingColumn ? [
                'id' => $lead->callingColumn->id,
                'name' => $lead->callingColumn->name,
                'slug' => $lead->callingColumn->slug,
                'system_key' => $lead->callingColumn->system_key,
                'color' => $lead->callingColumn->color,
            ] : null,
            'is_locked_book_meeting' => $lead->callingColumn?->isBookMeeting() ?? false,
            'calling_status_updated_at' => $lead->calling_status_updated_at?->toIso8601String(),
            'assigned_booker_id' => $lead->assigned_booker_id,
            'assigned_booker' => $lead->assignedBooker ? [
                'id' => $lead->assignedBooker->id,
                'name' => $lead->assignedBooker->name,
                'email' => $lead->assignedBooker->email,
            ] : null,
            'assigned_closer_id' => $lead->assigned_closer_id,
            'assigned_closer' => $lead->assignedCloser ? [
                'id' => $lead->assignedCloser->id,
                'name' => $lead->assignedCloser->name,
                'email' => $lead->assignedCloser->email,
            ] : null,
            'ownership_started_at' => $lead->ownership_started_at?->toIso8601String(),
            'ownership_expires_at' => $lead->ownership_expires_at?->toIso8601String(),
            'not_interested_at' => $lead->not_interested_at?->toIso8601String(),
            'not_interested_expires_at' => $lead->not_interested_expires_at?->toIso8601String(),
            'is_not_interested_restricted' => $lead->isUnderNotInterestedRestriction(),
            'last_contact_date' => $lead->last_contact_date?->toIso8601String(),
            'next_follow_up_date' => $lead->next_follow_up_date?->toIso8601String(),
            'next_follow_up_local' => $lead->next_follow_up_date?->copy()->setTimezone($viewerTz)->format('M d, Y g:i A T'),
            'is_archived' => (bool) $lead->is_archived,
            'created_at' => $lead->created_at?->toIso8601String(),
            'updated_at' => $lead->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Serialize a meeting strictly enforcing join-link visibility rules (Bookers & unassigned Closers never receive join links).
     */
    protected function serializeMeeting(Meeting $meeting, User $viewer): array
    {
        $viewerTz = $viewer->timezone ?: 'UTC';
        $meeting->loadMissing(['lead:id,business_name,client_name,phone,email,status', 'bookedBy:id,name,email', 'closer:id,name,email,timezone', 'salesHead:id,name,email,timezone', 'attendance', 'outcome']);

        $canJoin = $viewer->canJoinMeeting($meeting);
        $hasZoomLink = !empty($meeting->zoom_join_url);

        $data = [
            'id' => $meeting->id,
            'lead_id' => $meeting->lead_id,
            'lead' => $meeting->lead ? [
                'id' => $meeting->lead->id,
                'business_name' => $meeting->lead->business_name,
                'client_name' => $meeting->lead->client_name,
                'phone' => $meeting->lead->phone,
                'email' => $meeting->lead->email,
                'status' => $meeting->lead->status,
            ] : null,
            'booked_by_id' => $meeting->booked_by_id,
            'booked_by' => $meeting->bookedBy ? [
                'id' => $meeting->bookedBy->id,
                'name' => $meeting->bookedBy->name,
                'email' => $meeting->bookedBy->email,
            ] : null,
            'closer_id' => $meeting->closer_id,
            'closer' => $meeting->closer ? [
                'id' => $meeting->closer->id,
                'name' => $meeting->closer->name,
                'email' => $meeting->closer->email,
                'timezone' => $meeting->closer->timezone ?: 'UTC',
            ] : null,
            'sales_head_id' => $meeting->sales_head_id,
            'sales_head' => $meeting->salesHead ? [
                'id' => $meeting->salesHead->id,
                'name' => $meeting->salesHead->name,
                'timezone' => $meeting->salesHead->timezone ?: 'UTC',
            ] : null,
            'assigned_to_sales_head' => (bool) $meeting->assigned_to_sales_head,
            'assignee_display_name' => $meeting->assignee_display_name,
            'title' => $meeting->title,
            'agenda' => $meeting->agenda,
            'notes' => $meeting->notes,
            'scheduled_start_utc' => $meeting->scheduled_start_utc?->toIso8601String(),
            'scheduled_end_utc' => $meeting->scheduled_end_utc?->toIso8601String(),
            'duration_minutes' => (int) $meeting->duration_minutes,
            'client_timezone' => $meeting->client_timezone ?: 'UTC',
            'closer_timezone' => $meeting->closer_timezone ?: 'UTC',
            'viewer_slot_label' => $meeting->scheduled_start_utc ? TimezoneHelper::formatRange($meeting->scheduled_start_utc, $meeting->scheduled_end_utc, $viewerTz, true) : null,
            'client_slot_label' => $meeting->scheduled_start_utc ? TimezoneHelper::formatRange($meeting->scheduled_start_utc, $meeting->scheduled_end_utc, $meeting->client_timezone ?: 'UTC', true) : null,
            'status' => $meeting->status,
            'qualification_status' => $meeting->qualification_status,
            'qualification_label' => $meeting->qualification_label,
            'disqualification_reason' => $meeting->disqualification_reason,
            'disqualification_requested_at' => $meeting->disqualification_requested_at?->toIso8601String(),
            'qualification_admin_decision' => $meeting->qualification_admin_decision,
            'qualification_admin_notes' => $meeting->qualification_admin_notes,
            'qualification_admin_at' => $meeting->qualification_admin_at?->toIso8601String(),
            'call_recording_url' => $meeting->call_recording_url,
            'call_transcript' => $meeting->call_transcript,
            'is_first_meeting' => (bool) $meeting->is_first_meeting,
            'zoom_status' => $meeting->zoom_status,
            'google_sync_status' => $meeting->google_sync_status,
            'cancellation_reason' => $meeting->cancellation_reason,
            'can_join' => $canJoin,
            'has_zoom_link' => $hasZoomLink,
            'zoom_join_url' => ($canJoin && $hasZoomLink) ? $meeting->zoom_join_url : null,
            'join_endpoint' => ($canJoin && $hasZoomLink) ? route('api.v1.meetings.join_info', $meeting->id) : null,
            'attendance' => $meeting->attendance ? [
                'overall_status' => $meeting->attendance->overall_status,
                'closer_attended' => (bool) $meeting->attendance->closer_attended,
                'sales_head_attended' => (bool) $meeting->attendance->sales_head_attended,
                'client_attended' => (bool) $meeting->attendance->client_attended,
                'notes' => $meeting->attendance->notes,
            ] : null,
            'outcome' => $meeting->outcome ? [
                'outcome' => $meeting->outcome->outcome,
                'outcome_notes' => $meeting->outcome->outcome_notes,
                'client_feedback' => $meeting->outcome->client_feedback,
                'next_action' => $meeting->outcome->next_action,
                'next_follow_up_at' => $meeting->outcome->next_follow_up_at?->toIso8601String(),
                'recorded_at' => $meeting->outcome->recorded_at?->toIso8601String(),
            ] : null,
            'created_at' => $meeting->created_at?->toIso8601String(),
            'updated_at' => $meeting->updated_at?->toIso8601String(),
        ];

        return $data;
    }

    protected function serializeDeal(DealClosureRequest $deal): array
    {
        $deal->loadMissing(['lead:id,business_name,client_name,phone,email,status', 'closer:id,name,email', 'adminReviewedByUser:id,name,email']);

        return [
            'id' => $deal->id,
            'lead_id' => $deal->lead_id,
            'lead' => $deal->lead ? [
                'id' => $deal->lead->id,
                'business_name' => $deal->lead->business_name,
                'client_name' => $deal->lead->client_name,
                'phone' => $deal->lead->phone,
                'email' => $deal->lead->email,
                'status' => $deal->lead->status,
            ] : null,
            'closer_id' => $deal->closer_id,
            'closer' => $deal->closer ? [
                'id' => $deal->closer->id,
                'name' => $deal->closer->name,
                'email' => $deal->closer->email,
            ] : null,
            'deal_title' => $deal->deal_title,
            'description' => $deal->description,
            'services_sold' => $deal->services_sold,
            'deal_amount' => (float) $deal->deal_amount,
            'currency' => $deal->currency,
            'pricing_breakdown' => $deal->pricing_breakdown ?? [],
            'payment_terms' => $deal->payment_terms,
            'expected_start_date' => $deal->expected_start_date?->toDateString(),
            'project_timeline' => $deal->project_timeline,
            'additional_notes' => $deal->additional_notes,
            'status' => $deal->status,
            'current_version' => (int) $deal->current_version,
            'admin_reviewed_by' => $deal->admin_reviewed_by,
            'admin_reviewer' => $deal->adminReviewedByUser ? [
                'id' => $deal->adminReviewedByUser->id,
                'name' => $deal->adminReviewedByUser->name,
            ] : null,
            'admin_review_notes' => $deal->admin_review_notes,
            'admin_reviewed_at' => $deal->admin_reviewed_at?->toIso8601String(),
            'created_at' => $deal->created_at?->toIso8601String(),
            'updated_at' => $deal->updated_at?->toIso8601String(),
        ];
    }
}
