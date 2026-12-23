<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiCheckRole
{
    /**
     * Enforce role-based authorization on API endpoints (Admin inherits full access).
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if ($user->status !== 'active') {
            return response()->json([
                'success' => false,
                'message' => 'Your account has been deactivated. Please contact your administrator.',
            ], 401);
        }

        if ($user->isAdmin()) {
            return $next($request);
        }

        if (!in_array($user->role?->name, $roles, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden. Your role (' . ($user->role?->display_name ?? 'None') . ') does not have access to this resource.',
            ], 403);
        }

        return $next($request);
    }
}
