<?php

namespace App\Http\Controllers\AdminApi;

use App\Http\Controllers\AdminApi\Concerns\ScopesClinicianPatientAccess;
use App\Http\Controllers\Controller;
use App\Models\ClinicalNote;
use App\Models\Appointment;
use App\Models\Patient;
use Illuminate\Http\Request;
use Carbon\Carbon;

class ClinicalNoteController extends Controller
{
    use ScopesClinicianPatientAccess;
    public function showByAppointment(Request $request, $appointmentId)
    {
        $user = $request->user();
        $staff = $user ? \App\Models\Staff::where('user_id', $user->id)->orWhere('email', $user->email)->first() : null;
        $isClinician = ($staff && $staff->role === 'clinician') || ($user && $user->role === 'clinician');

        $aptQuery = Appointment::with(['patient', 'service', 'staff'])
            ->where(function($q) use ($appointmentId) {
                $q->where('id', $appointmentId)
                  ->orWhere('appointment_code', $appointmentId);
            });

        if ($isClinician) {
            if ($staff) {
                $aptQuery->where('staff_id', $staff->id);
            } else {
                $aptQuery->whereRaw('1 = 0');
            }
        }

        $appointment = $aptQuery->first();
        if (!$appointment) {
            return response()->json([
                'status' => 'error',
                'message' => 'Appointment not found or not allotted to your clinician account.'
            ], 403);
        }

        $note = ClinicalNote::where('appointment_id', $appointment->id)->first();
        $patient = $appointment->patient;

        $allergies = [];
        if ($patient && $patient->allergies) {
            $allergies = is_array($patient->allergies) ? $patient->allergies : json_decode($patient->allergies, true) ?? [];
        }
        if (empty($allergies) && $note && $note->allergies) {
            $allergies = is_array($note->allergies) ? $note->allergies : json_decode($note->allergies, true) ?? [];
        }

        $clinicianName = $note->clinician_name ?? null;
        if (empty($clinicianName) && $appointment->staff) {
            $clinicianName = trim($appointment->staff->first_name . ' ' . $appointment->staff->last_name);
        }
        if (empty($clinicianName)) {
            $clinicianName = 'Dr. Marcus Thorne';
        }

        $rawMedicalHistory = $patient ? $patient->medical_history : '';
        $medicalNotes = is_array($rawMedicalHistory)
            ? implode("\n", array_filter($rawMedicalHistory))
            : ($rawMedicalHistory ?? '');

        return response()->json([
            'status' => 'success',
            'patientContext' => [
                'id' => $patient ? ($patient->patient_code ?? ('PAT-' . str_pad($patient->id, 4, '0', STR_PAD_LEFT))) : '',
                'rawId' => $patient ? $patient->id : null,
                'name' => $patient ? trim($patient->first_name . ' ' . $patient->last_name) : 'Patient',
                'dob' => $patient && $patient->dob ? (is_string($patient->dob) ? $patient->dob : $patient->dob->format('Y-m-d')) : '',
                'service' => $appointment->service ? ($appointment->service->title ?? $appointment->service->service_name) : 'Ultrasound Scan',
                'time' => $appointment->start_time ? date('g:i A', strtotime($appointment->start_time)) : '',
                'clinician' => $clinicianName,
                'medicalNotes' => $medicalNotes,
                'internalStaffNote' => $note ? ($note->internal_notes ?? '') : ($appointment->internal_notes ?? ''),
                'patientNote' => $appointment->notes ?? '',
                'allergies' => $allergies,
                'hasPastRecords' => $this->hasPastRecordsForPatient($patient, (int) $appointment->id),
            ],
            'note' => $note ? [
                'subjective' => $note->subjective,
                'objective' => $note->objective,
                'assessment' => $note->assessment,
                'plan' => $note->plan,
                'internalNotes' => $note->internal_notes,
                'allergies' => $allergies,
                'status' => $note->status,
                'clinician_name' => $clinicianName,
                'signedAt' => $note->signed_at ? (is_string($note->signed_at) ? $note->signed_at : $note->signed_at->format('Y-m-d H:i')) : null,
            ] : [
                'subjective' => '',
                'objective' => '',
                'assessment' => '',
                'plan' => '',
                'internalNotes' => '',
                'allergies' => $allergies,
                'status' => 'Draft',
                'clinician_name' => $clinicianName,
                'signedAt' => null,
            ]
        ]);
    }

    public function indexByPatient(Request $request, $patientId)
    {
        $rawId = intval(preg_replace('/[^0-9]/', '', $patientId));

        $patient = Patient::with(['customer', 'appointments.service', 'appointments.staff', 'clinicalNotes'])
            ->where('id', $patientId)
            ->orWhere('id', $rawId)
            ->orWhere('patient_code', $patientId)
            ->firstOrFail();

        $this->authorizePatientAccess($request, $patient);

        $user = $request->user();
        $staff = $user ? \App\Models\Staff::where('user_id', $user->id)->orWhere('email', $user->email)->first() : null;
        $isClinician = ($staff && $staff->role === 'clinician') || ($user && ($user->role ?? '') === 'clinician');

        $allergies = [];
        if ($patient->allergies) {
            $allergies = is_array($patient->allergies) ? $patient->allergies : json_decode($patient->allergies, true) ?? [];
        }

        $requestedAptId = trim((string) $request->query('appointment_id', ''));
        $patientApts = $patient->appointments ?? collect();
        $latestAppointment = null;
        if ($requestedAptId !== '' && $requestedAptId !== 'NEW') {
            $aptRaw = intval(preg_replace('/[^0-9]/', '', $requestedAptId));
            $latestAppointment = $patientApts->first(function ($a) use ($requestedAptId, $aptRaw) {
                return (string) $a->appointment_code === $requestedAptId || ($aptRaw > 0 && (int) $a->id === $aptRaw);
            });
        }
        if (!$latestAppointment && $isClinician && $staff) {
            $latestAppointment = $patientApts->where('staff_id', $staff->id)->last();
        }
        if (!$latestAppointment) {
            $latestAppointment = $patientApts->last();
        }

        $notes = ClinicalNote::where('patient_id', $patient->id)
            ->with(['clinician', 'appointment.staff', 'appointment.service'])
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function($n) {
                $authorName = $n->clinician_name;
                if (empty($authorName) && $n->clinician) {
                    $authorName = trim($n->clinician->first_name . ' ' . $n->clinician->last_name);
                }
                if (empty($authorName) && $n->appointment && $n->appointment->staff) {
                    $authorName = trim($n->appointment->staff->first_name . ' ' . $n->appointment->staff->last_name);
                }
                if (empty($authorName)) {
                    $authorName = 'Dr. Marcus Thorne';
                }

                return [
                    'id' => $n->id,
                    'clinician_id' => $n->clinician_id,
                    'appointment_id' => $n->appointment_id,
                    'date' => $n->created_at ? $n->created_at->format('Y-m-d') : '',
                    'author' => $authorName,
                    'clinician_name' => $authorName,
                    'service' => $n->appointment && $n->appointment->service ? ($n->appointment->service->title ?? $n->appointment->service->service_name) : 'Consultation',
                    'subjective' => $n->subjective,
                    'objective' => $n->objective,
                    'assessment' => $n->assessment,
                    'plan' => $n->plan,
                    'internal_notes' => $n->internal_notes,
                    'allergies' => $n->allergies ?? [],
                    'status' => $n->status,
                    'signed_at' => $n->signed_at ? (is_string($n->signed_at) ? $n->signed_at : $n->signed_at->format('Y-m-d H:i')) : null,
                ];
            });

        $rawMedicalHistory = $patient->medical_history ?? ($patient->customer ? $patient->customer->medical_history : '');
        $medicalNotes = is_array($rawMedicalHistory)
            ? implode("\n", array_filter($rawMedicalHistory))
            : ($rawMedicalHistory ?? '');
        $internalStaffNote = $latestAppointment ? ($latestAppointment->internal_notes ?? '') : '';
        $patientNote = $latestAppointment ? ($latestAppointment->notes ?? '') : '';

        $contextClinician = 'Dr. Marcus Thorne';
        if ($isClinician && $staff) {
            $contextClinician = trim($staff->first_name . ' ' . $staff->last_name);
        } elseif ($latestAppointment && $latestAppointment->staff) {
            $contextClinician = trim($latestAppointment->staff->first_name . ' ' . $latestAppointment->staff->last_name);
        } elseif ($user && !empty($user->name)) {
            $contextClinician = trim((string) $user->name);
        }

        return response()->json([
            'status' => 'success',
            'patientContext' => [
                'id' => $patient->patient_code ?? ('PAT-' . str_pad($patient->id, 4, '0', STR_PAD_LEFT)),
                'rawId' => $patient->id,
                'name' => trim(($patient->first_name ?? '') . ' ' . ($patient->last_name ?? '')),
                'dob' => $patient->dob ? (is_string($patient->dob) ? $patient->dob : $patient->dob->format('Y-m-d')) : '',
                'gender' => $patient->gender ?? 'Other',
                'service' => $latestAppointment && $latestAppointment->service ? ($latestAppointment->service->title ?? $latestAppointment->service->service_name) : 'Clinical Consultation',
                'time' => $latestAppointment ? ($latestAppointment->start_time ? date('g:i A', strtotime($latestAppointment->start_time)) : '') : '',
                'clinician' => $contextClinician,
                'medicalNotes' => $medicalNotes,
                'internalStaffNote' => $internalStaffNote,
                'patientNote' => $patientNote,
                'allergies' => $allergies,
                'hasPastRecords' => $this->hasPastRecordsForPatient($patient, $latestAppointment ? (int) $latestAppointment->id : null),
            ],
            'notes' => $notes
        ]);
    }

    private function hasPastRecordsForPatient(?Patient $patient, ?int $currentAppointmentId = null): bool
    {
        if (!$patient) {
            return false;
        }

        $todayStr = date('Y-m-d');

        $appointments = $patient->relationLoaded('appointments')
            ? $patient->appointments
            : Appointment::where('patient_id', $patient->id)->get();

        $pastAptIds = [];
        foreach ($appointments as $apt) {
            $aptId = (int) $apt->id;
            if ($currentAppointmentId && $aptId === $currentAppointmentId) {
                continue;
            }
            $aptDate = $apt->appointment_date
                ? (is_string($apt->appointment_date) ? substr($apt->appointment_date, 0, 10) : $apt->appointment_date->format('Y-m-d'))
                : '';
            $isPastDate = $aptDate !== '' && $aptDate < $todayStr;
            $isFinalized = in_array($apt->status, ['Completed', 'Cancelled', 'No-Show'], true);
            if ($isPastDate || $isFinalized) {
                $pastAptIds[$aptId] = true;
            }
        }

        if (!empty($pastAptIds)) {
            return true;
        }

        $notes = $patient->relationLoaded('clinicalNotes')
            ? $patient->clinicalNotes
            : ClinicalNote::where('patient_id', $patient->id)->get();

        foreach ($notes as $note) {
            $noteAptId = $note->appointment_id ? (int) $note->appointment_id : null;
            if ($currentAppointmentId && $noteAptId === $currentAppointmentId) {
                continue;
            }
            $noteDate = $note->created_at ? $note->created_at->format('Y-m-d') : '';
            if (($noteAptId && isset($pastAptIds[$noteAptId])) || ($noteDate !== '' && $noteDate < $todayStr)) {
                return true;
            }
        }

        return false;
    }

    private function findPatientByIdentifier($patientId): Patient
    {
        $rawId = intval(preg_replace('/[^0-9]/', '', (string) $patientId));

        $patient = Patient::where('id', $patientId)
            ->orWhere('id', $rawId)
            ->orWhere('patient_code', $patientId)
            ->firstOrFail();

        $this->authorizePatientAccess(request(), $patient);

        return $patient;
    }

    private function validatePatientNotePayload(Request $request): array
    {
        return $request->validate([
            'subjective' => 'nullable|string',
            'objective' => 'nullable|string',
            'assessment' => 'nullable|string',
            'plan' => 'nullable|string',
            'internalNotes' => 'nullable|string',
            'medicalNotes' => 'nullable|string',
            'allergies' => 'nullable|array',
            'status' => 'nullable|string',
            'appointment_id' => 'nullable',
            'clinician_name' => 'nullable|string',
        ]);
    }

    private function syncPatientClinicalMeta(Patient $patient, array $validated): void
    {
        $updateData = [];
        if (array_key_exists('allergies', $validated)) {
            $updateData['allergies'] = $validated['allergies'] ?? [];
        }
        if (array_key_exists('medicalNotes', $validated)) {
            $mh = trim((string) ($validated['medicalNotes'] ?? ''));
            $updateData['medical_history'] = $mh !== '' ? [$mh] : [];
        }
        if (!empty($updateData)) {
            $patient->update($updateData);
        }
    }

    public function storeForPatient(Request $request, $patientId)
    {
        $patient = $this->findPatientByIdentifier($patientId);
        $validated = $this->validatePatientNotePayload($request);

        $staffId = null;
        $loggedInStaff = null;
        $isLoggedClinician = false;
        if (auth()->check()) {
            $user = auth()->user();
            if (isset($user->staff_id) && $user->staff_id) {
                $staffId = $user->staff_id;
                $loggedInStaff = \App\Models\Staff::find($staffId);
            } else {
                $loggedInStaff = \App\Models\Staff::where('user_id', $user->id)->orWhere('email', $user->email)->first();
                if ($loggedInStaff) {
                    $staffId = $loggedInStaff->id;
                }
            }
            $isLoggedClinician = ($loggedInStaff && $loggedInStaff->role === 'clinician') || (($user->role ?? '') === 'clinician');
        }

        if (!$staffId) {
            $clinicianStaff = \App\Models\Staff::where('role', 'clinician')->first();
            if ($clinicianStaff) {
                $staffId = $clinicianStaff->id;
            }
        }

        $clinicianNameInput = null;
        if ($isLoggedClinician && $loggedInStaff) {
            $clinicianNameInput = trim($loggedInStaff->first_name . ' ' . $loggedInStaff->last_name);
        } else {
            $clinicianNameInput = $validated['clinician_name'] ?? $request->input('author') ?? null;
        }
        if (empty($clinicianNameInput) && $staffId) {
            $stf = \App\Models\Staff::find($staffId);
            if ($stf) {
                $clinicianNameInput = trim($stf->first_name . ' ' . $stf->last_name);
            }
        }
        if (empty($clinicianNameInput)) {
            $clinicianNameInput = 'Dr. Marcus Thorne';
        }

        $aptId = null;
        if (!empty($validated['appointment_id']) && $validated['appointment_id'] !== 'NEW') {
            $aptRaw = intval(preg_replace('/[^0-9]/', '', $validated['appointment_id']));
            $aptObj = Appointment::where('id', $validated['appointment_id'])->orWhere('id', $aptRaw)->orWhere('appointment_code', $validated['appointment_id'])->first();
            if ($aptObj) {
                $aptId = $aptObj->id;
                $existingForBooking = ClinicalNote::where('patient_id', $patient->id)
                    ->where('appointment_id', $aptId)
                    ->exists();
                if ($existingForBooking) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'A clinical note already exists for this booking. Please update the existing note instead.',
                    ], 422);
                }
            }
        }

        $isFinalizing = ($validated['status'] ?? 'Finalized') === 'Finalized';

        $note = ClinicalNote::create([
            'patient_id' => $patient->id,
            'appointment_id' => $aptId,
            'clinician_id' => $staffId,
            'clinician_name' => $clinicianNameInput,
            'subjective' => $validated['subjective'] ?? null,
            'objective' => $validated['objective'] ?? null,
            'assessment' => $validated['assessment'] ?? null,
            'plan' => $validated['plan'] ?? null,
            'internal_notes' => $validated['internalNotes'] ?? null,
            'allergies' => $validated['allergies'] ?? [],
            'status' => $isFinalizing ? 'Finalized' : 'Draft',
            'signed_at' => $isFinalizing ? Carbon::now() : null,
        ]);

        $this->syncPatientClinicalMeta($patient, $validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Clinical note signed and locked successfully',
            'data' => $note
        ], 201);
    }

    public function updateForPatient(Request $request, $patientId, $noteId)
    {
        $patient = $this->findPatientByIdentifier($patientId);
        $rawNoteId = intval(preg_replace('/[^0-9]/', '', (string) $noteId));

        $note = ClinicalNote::where('patient_id', $patient->id)
            ->where(function ($q) use ($noteId, $rawNoteId) {
                $q->where('id', $noteId);
                if ($rawNoteId > 0) {
                    $q->orWhere('id', $rawNoteId);
                }
            })
            ->firstOrFail();

        $validated = $this->validatePatientNotePayload($request);
        $isFinalizing = ($validated['status'] ?? 'Finalized') === 'Finalized';

        $note->update([
            'clinician_name' => $validated['clinician_name'] ?? $note->clinician_name,
            'subjective' => $validated['subjective'] ?? null,
            'objective' => $validated['objective'] ?? null,
            'assessment' => $validated['assessment'] ?? null,
            'plan' => $validated['plan'] ?? null,
            'internal_notes' => $validated['internalNotes'] ?? null,
            'allergies' => $validated['allergies'] ?? $note->allergies ?? [],
            'status' => $isFinalizing ? 'Finalized' : 'Draft',
            'signed_at' => $isFinalizing ? Carbon::now() : $note->signed_at,
        ]);

        $this->syncPatientClinicalMeta($patient, $validated);

        return response()->json([
            'status' => 'success',
            'message' => 'Clinical note updated successfully',
            'data' => $note->fresh()
        ]);
    }

    public function storeOrUpdate(Request $request, $appointmentId)
    {
        if ($appointmentId === 'NEW' || !is_numeric($appointmentId)) {
            $patientId = $request->input('patient_id') ?: $request->input('patientId');
            if ($patientId) {
                return $this->storeForPatient($request, $patientId);
            }
            if ($appointmentId === 'NEW') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Patient ID is required to create a clinical note.'
                ], 422);
            }
        }

        $user = $request->user();
        $staff = $user ? \App\Models\Staff::where('user_id', $user->id)->orWhere('email', $user->email)->first() : null;
        $isClinician = ($staff && $staff->role === 'clinician') || ($user && $user->role === 'clinician');

        $aptQuery = Appointment::where(function($q) use ($appointmentId) {
            $q->where('id', $appointmentId)
              ->orWhere('appointment_code', $appointmentId);
        });

        if ($isClinician) {
            if ($staff) {
                $aptQuery->where('staff_id', $staff->id);
            } else {
                $aptQuery->whereRaw('1 = 0');
            }
        }

        $appointment = $aptQuery->first();
        if (!$appointment) {
            return response()->json([
                'status' => 'error',
                'message' => 'Appointment not found or not allotted to your clinician account.'
            ], 403);
        }

        $validated = $request->validate([
            'subjective' => 'nullable|string',
            'objective' => 'nullable|string',
            'assessment' => 'nullable|string',
            'plan' => 'nullable|string',
            'internalNotes' => 'nullable|string',
            'allergies' => 'nullable|array',
            'status' => 'nullable|string',
            'clinician_name' => 'nullable|string',
        ]);

        $clinicianNameInput = $validated['clinician_name'] ?? $request->input('author') ?? null;
        if (empty($clinicianNameInput) && $appointment->staff_id) {
            $stf = \App\Models\Staff::find($appointment->staff_id);
            if ($stf) {
                $clinicianNameInput = trim($stf->first_name . ' ' . $stf->last_name);
            }
        }
        if (empty($clinicianNameInput)) {
            $clinicianNameInput = 'Dr. Marcus Thorne';
        }

        $isFinalizing = ($validated['status'] ?? '') === 'Finalized';

        $note = ClinicalNote::updateOrCreate(
            ['appointment_id' => $appointment->id],
            [
                'patient_id' => $appointment->patient_id,
                'clinician_id' => $appointment->staff_id,
                'clinician_name' => $clinicianNameInput,
                'subjective' => $validated['subjective'] ?? null,
                'objective' => $validated['objective'] ?? null,
                'assessment' => $validated['assessment'] ?? null,
                'plan' => $validated['plan'] ?? null,
                'internal_notes' => $validated['internalNotes'] ?? null,
                'allergies' => $validated['allergies'] ?? [],
                'status' => $isFinalizing ? 'Finalized' : 'Draft',
                'signed_at' => $isFinalizing ? Carbon::now() : null,
            ]
        );

        if (isset($validated['allergies']) && $appointment->patient) {
            $appointment->patient->update(['allergies' => $validated['allergies']]);
        }

        if ($isFinalizing) {
            $appointment->update(['status' => 'Completed']);
        }

        return response()->json([
            'status' => 'success',
            'message' => $isFinalizing ? 'Clinical note finalized and signed' : 'Draft saved successfully',
            'data' => $note
        ]);
    }
}
