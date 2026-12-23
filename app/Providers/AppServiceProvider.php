<?php

namespace App\Providers;

use App\Models\DailySalesReport;
use App\Models\Lead;
use App\Models\WhatsAppConversation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if (PHP_OS_FAMILY === 'Windows' && empty(getenv('OPENSSL_CONF'))) {
            foreach ([
                dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'extras' . DIRECTORY_SEPARATOR . 'ssl' . DIRECTORY_SEPARATOR . 'openssl.cnf',
                'C:\\xampp\\php\\extras\\ssl\\openssl.cnf',
                'C:\\xampp\\apache\\conf\\openssl.cnf',
            ] as $candidate) {
                if (is_file($candidate)) {
                    putenv('OPENSSL_CONF=' . $candidate);
                    $_ENV['OPENSSL_CONF'] = $candidate;
                    break;
                }
            }
        }

        $appUrl = (string) config('app.url', '');
        $forwardedProto = strtolower((string) request()->header('X-Forwarded-Proto', ''));

        if (str_starts_with($appUrl, 'https://') || $forwardedProto === 'https') {
            URL::forceScheme('https');
        }

        // Share live Day-Shift layout badges & Forgotten Draft Daily Report Reminder Banner across all authenticated pages
        View::composer('layouts.app', function ($view) {
            $pendingDraftReports = collect();
            $unassignedPoolCount = 0;
            $unreadWhatsAppCount = 0;

            if (Auth::check()) {
                $user = Auth::user();
                try {
                    if (Schema::hasTable('daily_sales_reports')) {
                        $pendingDraftReports = DailySalesReport::where('user_id', $user->id)
                            ->where('status', DailySalesReport::STATUS_DRAFT)
                            ->orderByDesc('report_date')
                            ->limit(3)
                            ->get();
                    }

                    if ($user->isAdmin() && Schema::hasColumn('leads', 'lead_pool_status')) {
                        $unassignedPoolCount = Lead::where('lead_pool_status', 'unassigned')
                            ->whereNull('assigned_sales_person_id')
                            ->whereNotIn('status', ['dnc', 'deal_won'])
                            ->count();
                    }

                    if (Schema::hasTable('whatsapp_conversations')) {
                        $unreadWhatsAppCount = (int) WhatsAppConversation::whereHas('account', fn($q) => $q->where('user_id', $user->id))
                            ->sum('unread_count');
                    }
                } catch (\Throwable $e) {
                    // Fail-safe during early migrations/tests
                }
            }

            $view->with([
                'layoutPendingDraftReports' => $pendingDraftReports,
                'layoutUnassignedPoolCount' => $unassignedPoolCount,
                'layoutUnreadWhatsAppCount' => $unreadWhatsAppCount,
            ]);
        });
    }
}
