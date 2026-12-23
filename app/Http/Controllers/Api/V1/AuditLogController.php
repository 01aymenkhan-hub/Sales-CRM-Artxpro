<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditService;
use App\Services\SpreadsheetImportService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $admin = $this->currentUser();
        $viewerTz = $admin->timezone ?: config('app.timezone', 'UTC');

        $query = $this->buildFilteredQuery($request, $admin, $viewerTz);
        $perPage = min(100, max(5, (int) $request->integer('per_page', 25)));
        $logs = $query->orderByDesc('created_at')->paginate($perPage);

        $todayStartUtc = now($viewerTz)->startOfDay()->setTimezone('UTC');
        $todayEndUtc = now($viewerTz)->endOfDay()->setTimezone('UTC');

        $stats = [
            'total' => AuditLog::count(),
            'today' => AuditLog::whereBetween('created_at', [$todayStartUtc, $todayEndUtc])->count(),
            'my_admin' => AuditLog::where('user_id', $admin->id)->count(),
            'admins' => AuditLog::whereHas('user.role', fn($q) => $q->where('name', 'admin'))->count(),
            'bookers' => AuditLog::whereHas('user.role', fn($q) => $q->where('name', 'booker'))->count(),
            'closers' => AuditLog::whereHas('user.role', fn($q) => $q->where('name', 'closer'))->count(),
            'system' => AuditLog::whereNull('user_id')->count(),
        ];

        $availableActions = AuditLog::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action');

        return $this->paginated(
            $logs,
            fn(AuditLog $log) => [
                'id' => $log->id,
                'user_id' => $log->user_id,
                'actor_name' => $log->user?->name ?? 'System / Scheduler',
                'actor_role' => $log->user?->role?->name ?? 'system',
                'action' => $log->action,
                'summary' => $log->summary,
                'entity_type' => $log->entity_type ? class_basename($log->entity_type) : null,
                'entity_id' => $log->entity_id,
                'old_values' => $log->old_values,
                'new_values' => $log->new_values,
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at?->toIso8601String(),
                'created_at_local' => $log->created_at?->copy()->setTimezone($viewerTz)->format('M d, Y g:i A T'),
            ],
            'Audit logs retrieved.',
            [
                'stats' => $stats,
                'available_actions' => $availableActions->values(),
                'users' => User::with('role')->orderBy('name')->get()->map(fn(User $u) => $this->serializeUser($u))->values(),
                'viewer_timezone' => $viewerTz,
            ]
        );
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $admin = $this->currentUser();
        $viewerTz = $admin->timezone ?: config('app.timezone', 'UTC');

        $rows = $this->buildFilteredQuery($request, $admin, $viewerTz)
            ->orderByDesc('created_at')
            ->limit(5000)
            ->get();

        AuditService::log('audit_logs_exported', null, null, [
            'role_filter' => $request->input('role', 'all'),
            'user_id' => $request->input('user_id'),
            'action_filter' => $request->input('action'),
            'rows_exported' => $rows->count(),
        ], $admin);

        $filename = 'crm_activity_logs_' . now($viewerTz)->format('Y-m-d_His') . '.csv';

        return response()->streamDownload(function () use ($rows, $viewerTz) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Timestamp (' . $viewerTz . ')',
                'Timestamp (UTC)',
                'Actor Name',
                'Actor Role',
                'Action',
                'Summary',
                'Entity Type',
                'Entity ID',
                'IP Address',
            ]);

            foreach ($rows as $log) {
                fputcsv($handle, [
                    $log->created_at?->copy()->setTimezone($viewerTz)->format('Y-m-d H:i:s'),
                    $log->created_at?->format('Y-m-d H:i:s'),
                    SpreadsheetImportService::escapeForCsvExport($log->user?->name ?? 'System / Scheduler'),
                    ucfirst($log->user?->role?->name ?? 'system'),
                    SpreadsheetImportService::escapeForCsvExport($log->action),
                    SpreadsheetImportService::escapeForCsvExport($log->summary),
                    $log->entity_type ? class_basename($log->entity_type) : '',
                    $log->entity_id ?? '',
                    $log->ip_address ?? '',
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    protected function buildFilteredQuery(Request $request, User $admin, string $viewerTz): Builder
    {
        $query = AuditLog::with('user.role');

        $role = $request->input('role', 'all');
        if ($role === 'my_activity') {
            $query->where('user_id', $admin->id);
        } elseif (in_array($role, ['admin', 'booker', 'closer'], true)) {
            $query->whereHas('user.role', fn($q) => $q->where('name', $role));
        } elseif ($role === 'system') {
            $query->whereNull('user_id');
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->input('user_id'));
        }

        if ($request->filled('action')) {
            $query->where('action', trim((string) $request->input('action')));
        }

        if ($request->filled('from_date')) {
            try {
                $fromUtc = Carbon::createFromFormat('Y-m-d', trim((string) $request->input('from_date')), $viewerTz)
                    ->startOfDay()
                    ->setTimezone('UTC');
                $query->where('created_at', '>=', $fromUtc);
            } catch (\Throwable $e) {
            }
        }

        if ($request->filled('to_date')) {
            try {
                $toUtc = Carbon::createFromFormat('Y-m-d', trim((string) $request->input('to_date')), $viewerTz)
                    ->endOfDay()
                    ->setTimezone('UTC');
                $query->where('created_at', '<=', $toUtc);
            } catch (\Throwable $e) {
            }
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('action', 'LIKE', "%{$search}%")
                    ->orWhere('entity_type', 'LIKE', "%{$search}%")
                    ->orWhere('ip_address', 'LIKE', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'LIKE', "%{$search}%")
                            ->orWhere('email', 'LIKE', "%{$search}%");
                    });
            });
        }

        return $query;
    }
}
