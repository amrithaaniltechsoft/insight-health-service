<?php

namespace App\Http\Controllers\AdminApi;

use App\Http\Controllers\Controller;
use App\Models\Clinic;
use Illuminate\Http\Request;

class ClinicController extends Controller
{
    public function index()
    {
        $clinics = Clinic::all();
        if ($clinics->isEmpty()) {
            // Seed default main clinic if none exists
            $clinics = collect([
                Clinic::create([
                    'name' => 'Insight Main Clinic',
                    'code' => 'CLN-LON',
                    'address' => '123 Healthcare Way, London',
                    'phone' => '+44 20 7946 0912',
                    'email' => 'info@insighthealth.co.uk',
                    'total_rooms' => 5,
                    'status' => 'active'
                ])
            ]);
        }

        return response()->json([
            'status' => 'success',
            'data' => $clinics
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:50|unique:clinics,code',
            'address' => 'nullable|string',
            'phone' => 'nullable|string',
            'email' => 'nullable|email',
            'total_rooms' => 'nullable|integer|min:1',
            'status' => 'nullable|string|in:active,inactive',
        ]);

        $clinic = Clinic::create([
            ...$validated,
            'status' => $validated['status'] ?? 'active',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Clinic created successfully',
            'data' => $clinic
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $clinic = Clinic::findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'code' => 'sometimes|required|string|max:50|unique:clinics,code,' . $clinic->id,
            'address' => 'nullable|string',
            'phone' => 'nullable|string',
            'email' => 'nullable|email',
            'total_rooms' => 'nullable|integer|min:1',
            'status' => 'nullable|string|in:active,inactive',
        ]);

        $clinic->update($validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Clinic updated successfully',
            'data' => $clinic->fresh(),
        ]);
    }
}
