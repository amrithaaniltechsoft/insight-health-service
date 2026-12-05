<?php

namespace App\Http\Middleware;

use App\Models\Staff;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireRole
{
    /**
     * Enforce that the authenticated admin/staff user holds one of the allowed roles.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        if (!$user || !($user instanceof User)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $staff = Staff::where('user_id', $user->id)
            ->orWhere('email', $user->email)
            ->first();

        if (!$staff || $staff->status === 'inactive') {
            return response()->json([
                'status' => 'error',
                'message' => 'Your staff account is inactive or missing.',
            ], 403);
        }

        if (!empty($roles) && !in_array($staff->role, $roles, true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden: insufficient role permissions.',
            ], 403);
        }

        return $next($request);
    }
}
