<?php

namespace App\Http\Controllers\AdminApi;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Staff;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * Staff / Admin Login
     */
    public function login(Request $request)
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        // Attempt login via email or username
        $user = User::where('email', $request->username)
                    ->orWhere('name', $request->username)
                    ->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'Invalid credentials'
            ], 401);
        }

        // Fetch associated Staff profile — never auto-provision or trust client-supplied roles
        $staff = Staff::where('user_id', $user->id)->orWhere('email', $user->email)->first();
        if (!$staff) {
            return response()->json([
                'message' => 'No staff profile is associated with this account. Please contact an administrator.'
            ], 403);
        }

        if ($staff->status === 'inactive') {
            return response()->json([
                'message' => 'Your account access has been revoked by an administrator.'
            ], 403);
        }

        $token = $user->createToken('admin_auth_token')->plainTextToken;

        return response()->json([
            'status' => 'success',
            'message' => 'Login successful',
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $staff->role,
                'staff_id' => $staff->id,
                'clinic_id' => $staff->clinic_id,
            ]
        ]);
    }

    /**
     * Get authenticated staff details
     */
    public function me(Request $request)
    {
        $user = $request->user();
        $staff = Staff::where('user_id', $user->id)->orWhere('email', $user->email)->first();

        if (!$staff || $staff->status === 'inactive') {
            $user->tokens()->delete();
            return response()->json([
                'message' => 'Your account access has been revoked or has no active staff profile.'
            ], 403);
        }

        return response()->json([
            'user' => $user,
            'staff' => $staff,
            'role' => $staff->role,
        ]);
    }

    /**
     * Logout staff user
     */
    public function logout(Request $request)
    {
        $token = $request->user()?->currentAccessToken();
        if ($token && !($token instanceof \Laravel\Sanctum\TransientToken)) {
            $token->delete();
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Logged out successfully'
        ]);
    }

    /**
     * Change authenticated admin password
     */
    public function changePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:6',
        ]);

        $user = $request->user();

        if (!Hash::check($request->current_password, $user->password)) {
            return response()->json([
                'message' => 'Current password provided is incorrect'
            ], 422);
        }

        $user->password = Hash::make($request->new_password);
        $user->save();

        return response()->json([
            'status' => 'success',
            'message' => 'Password updated successfully'
        ]);
    }
}
