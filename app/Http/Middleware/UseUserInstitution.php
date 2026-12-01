<?php

namespace App\Http\Middleware;

use App\Support\Institution;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A signed-in request works inside the user's own institution: every
 * query, new record and permission check is limited to it.
 *
 * Platform admins belong to no institution and may only use the platform
 * pages; a suspended institution's users are turned away.
 */
class UseUserInstitution
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user->institution_id) {
            Institution::set(null);
            if ($user->is_platform_admin && $request->is('api/platform/*', 'api/auth/*')) {
                return $next($request);
            }

            return response()->json(['success' => false, 'message' => 'You do not have permission.'], 403);
        }

        $institution = $user->institution()->first();
        $user->setRelation('institution', $institution);
        if (! $institution?->isActive()) {
            return response()->json([
                'success' => false,
                'code'    => 'institution_suspended',
                'message' => 'This institution\'s account is suspended. Please contact the platform team.',
            ], 403);
        }

        Institution::set($institution);
        $user->unsetRelation('roles')->unsetRelation('permissions');

        return $next($request);
    }
}
