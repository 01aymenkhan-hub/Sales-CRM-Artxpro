<?php

namespace App\Http\Controllers;

use App\Models\AlreadyClient;
use App\Models\ClientProject;
use App\Models\DealClosureRequest;
use App\Models\Lead;
use App\Models\Meeting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Lightweight, permission-aware Global Search across Leads, Clients, Projects, Meetings & Deals.
 * Strictly enforces backend RBAC so Sales Persons never see other reps' private records.
 */
class GlobalSearchController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $user = Auth::user();
        $q = trim((string) $request->input('q', ''));

        if (mb_strlen($q) < 2) {
            return response()->json(['groups' => []]);
        }

        $like = "%{$q}%";
        $groups = [];

        // 1. Leads
        $leadQuery = Lead::query();
        if ($user->isSalesPerson()) {
            $leadQuery->where(function ($sub) use ($user) {
                $sub->where('assigned_sales_person_id', $user->id)
                    ->orWhere('assigned_booker_id', $user->id)
                    ->orWhere('assigned_closer_id', $user->id);
            });
        }
        $leads = $leadQuery->where(function ($sub) use ($like) {
            $sub->where('business_name', 'LIKE', $like)
                ->orWhere('client_name', 'LIKE', $like)
                ->orWhere('phone', 'LIKE', $like)
                ->orWhere('email', 'LIKE', $like);
        })->orderByDesc('updated_at')->limit(5)->get();

        if ($leads->isNotEmpty()) {
            $groups[] = [
                'label' => 'Leads',
                'items' => $leads->map(fn(Lead $l) => [
                    'title' => $l->business_name,
                    'subtitle' => trim(($l->client_name ?: '') . ($l->phone ? ' · ' . $l->phone : '')),
                    'badge' => ucwords(str_replace('_', ' ', (string) $l->status)),
                    'url' => route('leads.show', $l->id),
                ])->all(),
            ];
        }

        // 2. Client Projects
        $projQuery = ClientProject::with(['alreadyClient', 'service']);
        if ($user->isSalesPerson()) {
            $projQuery->where('owner_sales_person_id', $user->id);
        }
        $projects = $projQuery->where(function ($sub) use ($like) {
            $sub->where('project_title', 'LIKE', $like)
                ->orWhere('assigned_team_member', 'LIKE', $like)
                ->orWhereHas('alreadyClient', fn($cq) => $cq->where('business_name', 'LIKE', $like));
        })->orderByDesc('updated_at')->limit(5)->get();

        if ($projects->isNotEmpty()) {
            $groups[] = [
                'label' => 'Client Projects',
                'items' => $projects->map(fn(ClientProject $p) => [
                    'title' => $p->project_title,
                    'subtitle' => ($p->alreadyClient?->business_name ?? 'Client') . ' · ' . $p->progress_percent . '%',
                    'badge' => $p->health['label'],
                    'url' => route('projects.show', $p->id),
                ])->all(),
            ];
        }

        // 3. Already Clients
        $clientQuery = AlreadyClient::query();
        if ($user->isSalesPerson()) {
            $clientQuery->where('owner_sales_person_id', $user->id);
        }
        $clients = $clientQuery->where(function ($sub) use ($like) {
            $sub->where('business_name', 'LIKE', $like)
                ->orWhere('client_name', 'LIKE', $like)
                ->orWhere('phone', 'LIKE', $like)
                ->orWhere('email', 'LIKE', $like);
        })->orderByDesc('approved_at')->limit(4)->get();

        if ($clients->isNotEmpty()) {
            $groups[] = [
                'label' => 'Already Clients',
                'items' => $clients->map(fn(AlreadyClient $c) => [
                    'title' => $c->business_name,
                    'subtitle' => trim(($c->client_name ?: '') . ($c->phone ? ' · ' . $c->phone : '')),
                    'badge' => 'Client',
                    'url' => route('already_clients.show', $c->id),
                ])->all(),
            ];
        }

        // 4. Meetings
        $meetingQuery = Meeting::with('lead');
        if ($user->isSalesPerson()) {
            $meetingQuery->where(function ($sub) use ($user) {
                $sub->where('sales_person_id', $user->id)
                    ->orWhere('closer_id', $user->id)
                    ->orWhere('booked_by_id', $user->id);
            });
        }
        $meetings = $meetingQuery->where(function ($sub) use ($like) {
            $sub->where('title', 'LIKE', $like)
                ->orWhereHas('lead', fn($lq) => $lq->where('business_name', 'LIKE', $like)->orWhere('client_name', 'LIKE', $like));
        })->orderByDesc('scheduled_start_utc')->limit(4)->get();

        if ($meetings->isNotEmpty()) {
            $groups[] = [
                'label' => 'Meetings',
                'items' => $meetings->map(fn(Meeting $m) => [
                    'title' => $m->title ?: ($m->lead?->business_name ?? 'Meeting'),
                    'subtitle' => $m->scheduled_start_utc?->copy()->timezone('Asia/Karachi')->format('M d, Y · h:i A') . ' PKT',
                    'badge' => $m->isPhysical() ? 'Physical' : 'Online',
                    'url' => route('meetings.show', $m->id),
                ])->all(),
            ];
        }

        // 5. Deals & Receipts
        $dealQuery = DealClosureRequest::with('lead');
        if ($user->isSalesPerson()) {
            $dealQuery->where(function ($sub) use ($user) {
                $sub->where('sales_person_id', $user->id)
                    ->orWhere('closer_id', $user->id);
            });
        }
        $deals = $dealQuery->where(function ($sub) use ($like) {
            $sub->where('deal_title', 'LIKE', $like)
                ->orWhere('payment_reference', 'LIKE', $like)
                ->orWhereHas('lead', fn($lq) => $lq->where('business_name', 'LIKE', $like));
        })->orderByDesc('updated_at')->limit(4)->get();

        if ($deals->isNotEmpty()) {
            $groups[] = [
                'label' => 'Deals & Receipts',
                'items' => $deals->map(fn(DealClosureRequest $d) => [
                    'title' => $d->deal_title,
                    'subtitle' => ($d->lead?->business_name ?? 'Client') . ' · ' . $d->currency . ' ' . number_format((float) $d->deal_amount, 0),
                    'badge' => ucwords(str_replace('_', ' ', (string) $d->status)),
                    'url' => route('deals.show', $d->id),
                ])->all(),
            ];
        }

        return response()->json(['groups' => $groups]);
    }
}
