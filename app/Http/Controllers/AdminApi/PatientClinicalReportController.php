<?php

namespace App\Http\Controllers\AdminApi;

use App\Http\Controllers\AdminApi\Concerns\ScopesClinicianPatientAccess;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\PatientClinicalReport;
use App\Models\PatientMedicalFile;
use App\Models\ReportValue;
use App\Models\Service;
use App\Services\ClinicalReportPdfService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class PatientClinicalReportController extends Controller
{
    use ScopesClinicianPatientAccess;

    private function resolvePatient($patientId, array $with = []): Patient
    {
        $rawId = intval(preg_replace('/[^0-9]/', '', (string) $patientId));

        $patient = Patient::with($with)
            ->where(function ($q) use ($patientId, $rawId) {
                $q->where('id', $patientId)
                    ->orWhere('id', $rawId)
                    ->orWhere('patient_code', $patientId);
            })
            ->firstOrFail();

        $this->authorizePatientAccess(request(), $patient);

        return $patient;
    }

    private function resolvePatientReport($patientId, $reportId, array $with = []): PatientClinicalReport
    {
        $patient = $this->resolvePatient($patientId);

        return PatientClinicalReport::with($with)
            ->where('patient_id', $patient->id)
            ->where(function ($q) use ($reportId) {
                $q->where('id', $reportId)
                    ->orWhere('report_code', $reportId);
            })
            ->firstOrFail();
    }

    public function index($patientId)
    {
        $patient = $this->resolvePatient($patientId);

        $reports = PatientClinicalReport::where('patient_id', $patient->id)
            ->with(['clinician', 'appointment'])
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($r) {
                return [
                    'id' => $r->id,
                    'report_code' => $r->report_code,
                    'patient_id' => $r->patient_id,
                    'appointment_id' => $r->appointment_id,
                    'report_type' => $r->report_type,
                    'display_title' => $r->display_title,
                    'report_data' => $r->report_data,
                    'summary_findings' => $r->summary_findings,
                    'recommendations' => $r->recommendations,
                    'status' => $r->status,
                    'clinician' => $r->clinician ? trim($r->clinician->first_name . ' ' . $r->clinician->last_name) : 'Clinician',
                    'signed_at' => $r->signed_at ? $r->signed_at->format('Y-m-d H:i') : null,
                    'created_at' => $r->created_at ? $r->created_at->format('Y-m-d H:i') : '',
                    'pdf_url' => Storage::disk('public')->url('reports/' . $r->report_code . '.pdf'),
                ];
            });

        return response()->json([
            'status' => 'success',
            'data' => $reports
        ]);
    }

    /**
     * Report-type options for the "Create Clinical Report" page.
     *
     * Tracks reports per booking (1 clinician report per booking) so repeat
     * bookings for the same patient/service each get their own report.
     */
    public function reportOptions(Request $request, $patientId)
    {
        $patient = $this->resolvePatient($patientId, ['appointments']);

        // Determine if the current user is a clinician and restrict to their assigned bookings.
        $user = $request->user();
        $staff = null;
        if ($user) {
            $staff = \App\Models\Staff::where('user_id', $user->id)
                ->orWhere('email', $user->email)
                ->first();
        }
        $isClinician = ($staff && $staff->role === 'clinician') || ($user && isset($user->role) && $user->role === 'clinician');
        $clinicianStaffId = $staff ? $staff->id : null;

        $existingReports = PatientClinicalReport::where('patient_id', $patient->id)->get();
        $reportsByAptId = $existingReports
            ->filter(fn ($r) => !empty($r->appointment_id))
            ->groupBy(fn ($r) => (int) $r->appointment_id);

        $reportedServices = $existingReports
            ->pluck('report_type')
            ->filter()
            ->map(fn ($name) => trim($name))
            ->unique()
            ->values();

        // Filter eligible appointments and gather all referenced service IDs in one batch.
        $eligibleAppointments = collect($patient->appointments ?? [])
            ->filter(function ($apt) use ($isClinician, $clinicianStaffId) {
                if ($isClinician && $clinicianStaffId) {
                    return (int) $apt->staff_id === (int) $clinicianStaffId;
                }
                return true;
            })
            ->sortByDesc('id')
            ->values();

        $allServiceIds = [];
        foreach ($eligibleAppointments as $apt) {
            if (is_array($apt->service_ids)) {
                foreach ($apt->service_ids as $sid) {
                    $sid = intval($sid);
                    if ($sid > 0) {
                        $allServiceIds[$sid] = true;
                    }
                }
            }
            if (!empty($apt->service_id)) {
                $allServiceIds[intval($apt->service_id)] = true;
            }
        }

        $servicesById = !empty($allServiceIds)
            ? Service::whereIn('id', array_keys($allServiceIds))->get()->keyBy('id')
            : collect();

        $bookedBookings = [];
        $reportedAppointmentIds = [];
        $pendingServiceIds = [];

        foreach ($eligibleAppointments as $apt) {
            $aptServiceIds = $this->extractAppointmentServiceIds($apt);
            $aptReports = $reportsByAptId->get((int) $apt->id, collect());
            $aptReportedNames = $aptReports
                ->pluck('report_type')
                ->filter()
                ->map(fn ($name) => trim((string) $name))
                ->unique()
                ->values()
                ->all();

            $hasReport = $this->areAllAppointmentServicesReported($apt, $aptReports, $servicesById);
            if ($hasReport) {
                $reportedAppointmentIds[] = (int) $apt->id;
            }

            $aptServices = [];
            foreach ($aptServiceIds as $sid) {
                $svc = $servicesById->get($sid);
                if ($svc) {
                    $svcItem = [
                        'id' => $svc->id,
                        'service_name' => $svc->service_name ?: $svc->title,
                        'title' => $svc->title ?: $svc->service_name,
                    ];
                    $aptServices[] = $svcItem;
                    if (!$this->isServiceReportedForAppointment($svc, $aptReports)) {
                        $pendingServiceIds[$sid] = true;
                    }
                }
            }

            $bookedBookings[] = [
                'appointment_id' => (int) $apt->id,
                'appointment_code' => $apt->appointment_code ?: ('APT-' . $apt->id),
                'appointment_date' => $apt->appointment_date ? (is_string($apt->appointment_date) ? $apt->appointment_date : $apt->appointment_date->format('Y-m-d')) : '',
                'start_time' => $apt->start_time ? date('g:i A', strtotime($apt->start_time)) : '',
                'services' => $aptServices,
                'reported_services' => $aptReportedNames,
                'has_report' => $hasReport,
            ];
        }

        $bookedServices = collect(array_keys($pendingServiceIds))
            ->map(function ($sid) use ($servicesById) {
                $s = $servicesById->get($sid);
                return $s ? [
                    'id' => $s->id,
                    'service_name' => $s->service_name ?: $s->title,
                    'title' => $s->title ?: $s->service_name,
                ] : null;
            })
            ->filter()
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => [
                'booked_bookings' => $bookedBookings,
                'booked_services' => $bookedServices,
                'reported_appointment_ids' => $reportedAppointmentIds,
                'reported_services' => $reportedServices,
            ],
        ]);
    }

    public function store(Request $request, $patientId, ClinicalReportPdfService $pdfService)
    {
        $patient = $this->resolvePatient($patientId);

        $validated = $request->validate([
            'report_type' => 'required|string|max:255',
            'display_title' => 'required|string|max:255',
            'report_data' => 'nullable|array',
            'summary_findings' => 'nullable|string',
            'recommendations' => 'nullable|string',
            'appointment_id' => 'nullable',
            'status' => 'nullable|string',
        ]);

        $appointmentId = null;
        $aptObj = null;
        if (!empty($validated['appointment_id'])) {
            $aptRaw = intval(preg_replace('/[^0-9]/', '', (string) $validated['appointment_id']));
            $aptObj = Appointment::where('patient_id', $patient->id)
                ->where(function ($q) use ($validated, $aptRaw) {
                    $q->where('appointment_code', $validated['appointment_id']);
                    if ($aptRaw > 0) {
                        $q->orWhere('id', $aptRaw);
                    }
                })
                ->first();

            if ($aptObj) {
                $appointmentId = $aptObj->id;
                $targetType = strtolower(trim((string) $validated['report_type']));
                $alreadyReported = PatientClinicalReport::where('patient_id', $patient->id)
                    ->where('appointment_id', $appointmentId)
                    ->get()
                    ->contains(fn ($r) => strtolower(trim((string) $r->report_type)) === $targetType);
                if ($alreadyReported) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'A clinician report for this scan/service already exists on this booking.',
                    ], 422);
                }
            }
        }

        $staffId = null;
        if (auth()->check()) {
            $user = auth()->user();
            if (isset($user->staff_id) && $user->staff_id) {
                $staffId = $user->staff_id;
            } else {
                $staff = \App\Models\Staff::where('user_id', $user->id)->orWhere('email', $user->email)->first();
                if ($staff) {
                    $staffId = $staff->id;
                }
            }
        }

        $report = PatientClinicalReport::create([
            'patient_id' => $patient->id,
            'appointment_id' => $appointmentId,
            'clinician_id' => $staffId,
            'report_type' => $validated['report_type'],
            'display_title' => $validated['display_title'],
            'report_data' => $validated['report_data'] ?? [],
            'summary_findings' => $validated['summary_findings'] ?? null,
            'recommendations' => $validated['recommendations'] ?? null,
            'status' => $validated['status'] ?? 'Finalized',
            'signed_at' => Carbon::now(),
        ]);

        // Also register an entry in patient_medical_files under category 'report'
        $medicalFile = PatientMedicalFile::create([
            'patient_id' => $patient->id,
            'appointment_id' => $report->appointment_id,
            'uploaded_by_staff_id' => $staffId,
            'title' => $report->display_title,
            'file_name' => $report->report_code . '.pdf',
            'file_path' => 'reports/' . $report->report_code . '.pdf',
            'file_type' => 'report',
            'mime_type' => 'application/pdf',
            'file_size' => 1024 * 45, // placeholder until the PDF is rendered below
            'notes' => 'Clinical report generated via Ultrasound Template Engine',
        ]);

        // Render the PDF now so it is ready to stream later ("call pdf").
        // A failure here must never lose the saved report.
        $allServicesReported = false;
        try {
            $relative = $pdfService->generate($report);
            $medicalFile->update([
                'file_size' => Storage::disk('public')->size($relative),
            ]);
            if ($aptObj) {
                $aptReports = PatientClinicalReport::where('appointment_id', $aptObj->id)->get();
                $allServicesReported = $this->areAllAppointmentServicesReported($aptObj, $aptReports);
                if ($allServicesReported && $aptObj->status !== 'Completed') {
                    $aptObj->update(['status' => 'Completed']);
                }
            }
        } catch (\Throwable $e) {
            Log::error('Clinical report PDF generation failed', [
                'report_id' => $report->id,
                'error' => $e->getMessage(),
            ]);
        }


        // Store the raw form field values in `report_values` as JSON.
        ReportValue::create([
            'clinical_report_id' => $report->id,
            'patient_id' => $patient->id,
            'report_type' => $report->report_type,
            'values' => $report->report_data ?? [],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Clinical ultrasound report generated and saved successfully',
            'data' => $report,
            'all_services_reported' => $allServicesReported,
            'appointment_status' => $aptObj ? $aptObj->fresh()->status : null,
        ], 201);
    }

    private function extractAppointmentServiceIds(Appointment $apt): array
    {
        $ids = [];
        if (is_array($apt->service_ids)) {
            foreach ($apt->service_ids as $sid) {
                $sid = intval($sid);
                if ($sid > 0 && !in_array($sid, $ids, true)) {
                    $ids[] = $sid;
                }
            }
        }
        if (!empty($apt->service_id) && !in_array(intval($apt->service_id), $ids, true)) {
            array_unshift($ids, intval($apt->service_id));
        }
        return $ids;
    }

    private function isServiceReportedForAppointment(Service $svc, $aptReports): bool
    {
        $candidates = array_filter([
            strtolower(trim((string) ($svc->service_name ?? ''))),
            strtolower(trim((string) ($svc->title ?? ''))),
        ]);
        if (empty($candidates)) {
            return false;
        }
        foreach ($aptReports as $rep) {
            $repType = strtolower(trim((string) ($rep->report_type ?? '')));
            if ($repType !== '' && in_array($repType, $candidates, true)) {
                return true;
            }
        }
        return false;
    }

    private function areAllAppointmentServicesReported(Appointment $apt, $aptReports, $servicesById = null): bool
    {
        $aptServiceIds = $this->extractAppointmentServiceIds($apt);
        if (empty($aptServiceIds)) {
            return $aptReports->isNotEmpty();
        }
        if ($servicesById === null) {
            $servicesById = Service::whereIn('id', $aptServiceIds)->get()->keyBy('id');
        }
        $resolvedServices = [];
        foreach ($aptServiceIds as $sid) {
            $svc = $servicesById->get($sid);
            if ($svc) {
                $resolvedServices[] = $svc;
            }
        }
        if (empty($resolvedServices)) {
            return $aptReports->isNotEmpty();
        }
        foreach ($resolvedServices as $svc) {
            if (!$this->isServiceReportedForAppointment($svc, $aptReports)) {
                return false;
            }
        }
        return true;
    }

    public function show($patientId, $reportId)
    {
        $report = $this->resolvePatientReport($patientId, $reportId, ['clinician', 'patient', 'appointment']);

        return response()->json([
            'status' => 'success',
            'data' => $report
        ]);
    }

    public function pdf($patientId, $reportId, ClinicalReportPdfService $pdfService)
    {
        $report = $this->resolvePatientReport($patientId, $reportId, ['patient', 'appointment']);

        $path = $pdfService->path($report);
        if (!$path || !file_exists($path)) {
            $relative = $pdfService->generate($report);
            $path = Storage::disk('public')->path($relative);
            if ($report->appointment && $report->appointment->status !== 'Completed') {
                $report->appointment->update(['status' => 'Completed']);
            }
        }

        return response()->file($path, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $report->report_code . '.pdf"',
        ]);
    }

    /**
     * Delete a clinical report and everything derived from it: the raw values
     * in `report_values`, the vault entry in `patient_medical_files` and the
     * generated PDF on disk. Without this, removing the report values would
     * leave the PDF (and the report) behind.
     */
    public function destroy($patientId, $reportId)
    {
        $report = $this->resolvePatientReport($patientId, $reportId);

        $reportCode = $report->report_code;

        // 1. Raw form values.
        ReportValue::where('clinical_report_id', $report->id)->delete();

        // 2. Vault entry + stored PDF linked to this report.
        $files = PatientMedicalFile::where('patient_id', $report->patient_id)
            ->where('file_name', $reportCode . '.pdf')
            ->get();

        foreach ($files as $file) {
            if ($file->file_path && Storage::disk('public')->exists($file->file_path)) {
                Storage::disk('public')->delete($file->file_path);
            }
            $file->delete();
        }

        // 3. Safety net: a stray PDF with no matching vault row.
        $pdfPath = 'reports/' . $reportCode . '.pdf';
        if (Storage::disk('public')->exists($pdfPath)) {
            Storage::disk('public')->delete($pdfPath);
        }

        $report->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Clinical report deleted successfully'
        ]);
    }

    /**
     * The Early Pregnancy template is the only form currently persisted to
     * `report_values`. Additional templates can be added here later.
     */
    private function isEarlyPregnancyReport(PatientClinicalReport $report): bool
    {
        $haystack = strtolower(($report->report_type ?? '') . ' ' . ($report->display_title ?? ''));

        return str_contains($haystack, 'early pregnancy');
    }
}
