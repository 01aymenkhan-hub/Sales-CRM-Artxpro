<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string  ...$roles
     */
    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        if (!auth()->check()) {
            return redirect()->route('login');
        }

        $user = auth()->user();

        if ($user->status !== 'active') {
            auth()->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
            return redirect()->route('login')->withErrors(['email' => 'Your account has been deactivated. Please contact the administrator.']);
        }

        // If user is Admin, they have access to all routes
        if ($user->isAdmin()) {
            return $next($request);
        }

        // Check if user has any of the required roles
        if (!in_array($user->role?->name, $roles)) {
            abort(403, 'Unauthorized. Your role (' . ($user->role?->display_name ?? 'None') . ') does not have access to this section.');
        }

        return $next($request);
    }
}
