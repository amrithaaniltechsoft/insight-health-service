<?php

namespace App\Http\Controllers\AdminApi\Concerns;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Staff;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

trait ScopesClinicianPatientAccess
{
    /**
     * If the authenticated user is a clinician, ensure the target patient has at
     * least one appointment allotted to that clinician.
     */
    protected function authorizePatientAccess(Request $request, Patient $patient): void
    {
        $user = $request->user();
        if (!$user) {
            return;
        }

        $staff = Staff::where('user_id', $user->id)
            ->orWhere('email', $user->email)
            ->first();

        $isClinician = ($staff && $staff->role === 'clinician')
            || (($user->role ?? null) === 'clinician');

        if (!$isClinician) {
            return;
        }

        $hasAllottedAppointment = $staff
            ? Appointment::where('patient_id', $patient->id)
                ->where('staff_id', $staff->id)
                ->exists()
            : false;

        if (!$hasAllottedAppointment) {
            throw new HttpResponseException(response()->json([
                'status' => 'error',
                'message' => 'Forbidden: this patient is not allotted to your clinician account.',
            ], 403));
        }
    }
}
