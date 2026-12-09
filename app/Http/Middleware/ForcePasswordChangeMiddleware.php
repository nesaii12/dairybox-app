<?php

namespace App\Http\Middleware;

use App\Services\DefaultAdminService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ForcePasswordChangeMiddleware
{
    /**
     * Redirect administrators using an uninitialized default password
     * to the mandatory password change screen before accessing admin features.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth()->user();

        if ($user && DefaultAdminService::mustChangePassword($user)) {
            if ($request->routeIs('admin.password.forceChange', 'admin.password.forceChange.update', 'logout')) {
                return $next($request);
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'You must change your default password before accessing this resource.',
                    'redirect' => route('admin.password.forceChange'),
                ], 403);
            }

            return redirect()->route('admin.password.forceChange')
                ->with('warning', 'Security notice: Please change your default administrator password before continuing.');
        }

        return $next($request);
    }
}
