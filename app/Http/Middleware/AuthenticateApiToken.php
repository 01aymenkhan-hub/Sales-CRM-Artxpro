<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiToken
{
    /**
     * Authenticate stateless Bearer API requests and enforce active account status.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $plainToken = $request->bearerToken();

        // Allow optional ?token= query parameter strictly on binary file/CSV download routes
        if (!$plainToken && $this->allowsQueryToken($request)) {
            $queryToken = $request->query('token');
            $plainToken = is_string($queryToken) ? $queryToken : null;
        }

        $tokenRecord = ApiToken::findValidToken($plainToken);
        if (!$tokenRecord) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated. Valid Bearer API token is required.',
            ], 401);
        }

        $user = $tokenRecord->user;
        if (!$user || $user->status !== 'active') {
            if ($user) {
                $tokenRecord->delete();
            }
            return response()->json([
                'success' => false,
                'message' => 'Your account has been deactivated. Please contact your administrator.',
            ], 401);
        }

        // Throttle last_used_at updates to minimize DB writes under heavy mobile polling
        if ($tokenRecord->last_used_at === null || $tokenRecord->last_used_at->lt(now()->subSeconds(60))) {
            $tokenRecord->forceFill(['last_used_at' => now()])->save();
        }

        try {
            Auth::setUser($user);
            $request->setUserResolver(fn() => $user);
            $request->attributes->set('current_api_token', $tokenRecord);

            return $next($request);
        } finally {
            // Ensure stateless API requests never leave a cached user on session/web guards.
            Auth::forgetGuards();
        }
    }

    protected function allowsQueryToken(Request $request): bool
    {
        return $request->is(
            'api/v1/documents/*/download',
            'api/v1/users/*/avatar',
            'api/v1/lead-import/batches/*/errors',
            'api/v1/lead-import/sample-excel',
            'api/v1/reports/export',
            'api/v1/audit-logs/export'
        );
    }
}
