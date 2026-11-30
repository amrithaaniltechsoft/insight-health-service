<?php

namespace App\Http\Controllers\AdminApi;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\ClinicalNote;
use App\Models\AdminNotification;
use App\Models\Staff;
use App\Models\Service;
use Illuminate\Http\Request;
use Carbon\Carbon;

class OverviewController extends Controller
{
    public function stats(Request $request)
    {
        $today = Carbon::today();
        $todayStr = $today->toDateString();
        $startOfWeek = Carbon::now()->startOfWeek();
        $startOfMonth = Carbon::now()->startOfMonth();
        $startOfToday = Carbon::today()->startOfDay();
        $endOfToday = Carbon::today()->endOfDay();

        $user = $request->user();
        $staff = $user ? Staff::where('user_id', $user->id)->orWhere('email', $user->email)->first() : null;
        $role = $staff ? $staff->role : ($user->role ?? 'super_admin');
        $isClinician = ($role === 'clinician');

        $baseAptQuery = Appointment::query();
        if ($isClinician) {
            if ($staff) {
                $baseAptQuery->where('staff_id', $staff->id);
            } else {
                $baseAptQuery->whereRaw('1 = 0');
            }
        }

        // 1. Appointment Counts (strictly isolated to clinician when applicable - uses index on appointment_date)
        $todayAppointmentsCount = (clone $baseAptQuery)->where('appointment_date', $todayStr)->count();
        $checkedInTodayCount = (clone $baseAptQuery)->where('appointment_date', $todayStr)
            ->where('status', 'Checked-In')
            ->count();
        $completedTodayCount = (clone $baseAptQuery)->where('appointment_date', $todayStr)
            ->where('status', 'Completed')
            ->count();
        $pendingAppointmentsCount = (clone $baseAptQuery)->whereIn('status', ['Pending', 'Scheduled'])
            ->where('appointment_date', '>=', $todayStr)
            ->count();

        // 2. Patient Counts
        $totalPatientsCount = Customer::count();
        $newPatientsThisWeek = Customer::where('created_at', '>=', $startOfWeek)->count();

        // 3. Clinical Notes
        $notesQuery = ClinicalNote::where('status', 'Draft');
        if ($isClinician && $staff) {
            $notesQuery->whereHas('appointment', function ($q) use ($staff) {
                $q->where('staff_id', $staff->id);
            });
        }
        $pendingNotesCount = $notesQuery->count();

        // 4. Financial Totals (uses index range scan on created_at instead of whereDate)
        $totalRevenue = Payment::where('status', 'Paid')->sum('amount_paid');
        $todayRevenue = Payment::where('status', 'Paid')
            ->whereBetween('created_at', [$startOfToday, $endOfToday])
            ->sum('amount_paid');
        $monthRevenue = Payment::where('status', 'Paid')
            ->where('created_at', '>=', $startOfMonth)
            ->sum('amount_paid');

        // Helper mapper for appointments
        $mapAppointment = function ($apt) {
            $patientName = 'N/A';
            $patientEmail = '';
            $patientPhone = '';

            if ($apt->patient) {
                $p = $apt->patient;
                $name = trim(($p->first_name ?? '') . ' ' . ($p->last_name ?? ''));
                if (empty($name) && !empty($p->name)) $name = $p->name;
                if (empty($name) && $p->customer) {
                    $name = trim(($p->customer->first_name ?? '') . ' ' . ($p->customer->last_name ?? ''));
                    if (empty($name) && !empty($p->customer->name)) $name = $p->customer->name;
                }
                $patientName = !empty($name) ? $name : ('Patient #' . $p->id);
                $patientEmail = $p->email ?? ($p->customer ? $p->customer->email : '');
                $patientPhone = $p->phone ?? ($p->customer ? $p->customer->phone : '');
            } else if ($apt->patient_id) {
                $c = Customer::find($apt->patient_id);
                if ($c) {
                    $name = trim(($c->first_name ?? '') . ' ' . ($c->last_name ?? ''));
                    if (empty($name) && !empty($c->name)) $name = $c->name;
                    $patientName = !empty($name) ? $name : ('Customer #' . $c->id);
                    $patientEmail = $c->email ?? '';
                    $patientPhone = $c->phone ?? '';
                }
            }

            $serviceDisplay = 'Health Scan';
            if ($apt->service) {
                $serviceDisplay = $apt->service->title ?? $apt->service->service_name;
            }

            return [
                'id' => $apt->appointment_code,
                'rawId' => $apt->id,
                'patientName' => trim($patientName),
                'patientEmail' => $patientEmail,
                'patientPhone' => $patientPhone,
                'service' => $serviceDisplay,
                'time' => $apt->start_time ? date('g:i A', strtotime($apt->start_time)) : '',
                'rawTime' => $apt->start_time,
                'date' => $apt->appointment_date ? (is_string($apt->appointment_date) ? $apt->appointment_date : $apt->appointment_date->format('Y-m-d')) : '',
                'status' => $apt->status,
                'paymentStatus' => $apt->payment_status,
                'clinician' => $apt->staff ? trim($apt->staff->first_name . ' ' . $apt->staff->last_name) : 'Unassigned',
                'staffId' => $apt->staff_id,
            ];
        };

        // 5. Today's Appointments (strictly scoped for clinicians, eager-loads patient.customer)
        $todayQuery = Appointment::with(['patient.customer', 'service', 'staff'])
            ->where('appointment_date', $todayStr)
            ->orderBy('start_time', 'asc');

        if ($isClinician) {
            if ($staff) {
                $todayQuery->where('staff_id', $staff->id);
            } else {
                $todayQuery->whereRaw('1 = 0');
            }
        }

        $todayAppointments = $todayQuery->get()->map($mapAppointment);

        // 6. Upcoming Appointments (Scheduled/Confirmed appointments from today onwards)
        $upcomingQuery = Appointment::with(['patient.customer', 'service', 'staff'])
            ->where('appointment_date', '>=', $todayStr)
            ->whereNotIn('status', ['Cancelled', 'No-Show', 'Completed'])
            ->orderBy('appointment_date', 'asc')
            ->orderBy('start_time', 'asc')
            ->limit(20);

        if ($isClinician) {
            if ($staff) {
                $upcomingQuery->where('staff_id', $staff->id);
            } else {
                $upcomingQuery->whereRaw('1 = 0');
            }
        }

        $upcomingAppointments = $upcomingQuery->get()->map($mapAppointment);

        // 7. Recent Appointments (Fallback or activity log - scoped for clinicians, eager-loads patient.customer)
        $recentQuery = Appointment::with(['patient.customer', 'service', 'staff'])
            ->orderBy('appointment_date', 'desc')
            ->orderBy('start_time', 'desc')
            ->limit(10);

        if ($isClinician) {
            if ($staff) {
                $recentQuery->where('staff_id', $staff->id);
            } else {
                $recentQuery->whereRaw('1 = 0');
            }
        }

        $recentAppointments = $recentQuery->get()->map($mapAppointment);

        // 7. Recent Notifications (Role-scoped to avoid overload)
        $notifQuery = AdminNotification::orderBy('created_at', 'desc');
        if ($user) {
            $staff = Staff::where('user_id', $user->id)->orWhere('email', $user->email)->first();
            $role = $staff ? $staff->role : ($user->role ?? 'super_admin');
            if ($role === 'clinician') {
                $notifQuery->where('user_id', $user->id)
                    ->where(function ($q) {
                        $q->where('event_type', '!=', 'appointment.reassigned_reception')
                          ->orWhereNull('event_type');
                    });
            } else if ($role === 'reception') {
                $notifQuery->where(function ($q) use ($user, $staff) {
                    $q->where('user_id', $user->id)
                      ->orWhere(function ($sub) use ($staff) {
                          $sub->whereNull('user_id');
                          if ($staff && $staff->clinic_id) {
                              $sub->where('clinic_id', $staff->clinic_id)->orWhereNull('clinic_id');
                          }
                      });
                })
                ->where('message', 'not like', 'You have been assigned to%')
                ->where('message', 'not like', '%Your schedule slot is cleared%')
                ->where(function ($q) {
                    $q->whereNotIn('event_type', ['appointment.assigned', 'appointment.reassigned_clinician', 'appointment.reassigned'])
                      ->orWhereNull('event_type');
                });
            } else {
                // Admin & Super Admin: see system/clinic alerts, but never personal clinician allotment alerts or reassignment notices
                $notifQuery->where(function ($q) use ($user) {
                    $q->where('user_id', $user->id)
                      ->orWhereNull('user_id');
                })
                ->where('message', 'not like', 'You have been assigned to%')
                ->where('message', 'not like', '%Your schedule slot is cleared%')
                ->where(function ($q) {
                    $q->whereNotIn('event_type', [
                        'appointment.assigned',
                        'appointment.reassigned_clinician',
                        'appointment.reassigned_reception',
                        'appointment.reassigned'
                    ])
                    ->orWhereNull('event_type');
                });
            }
        }


        $notifications = $notifQuery
            ->limit(5)
            ->get()
            ->map(function ($notif) {
                return [
                    'id' => $notif->id,
                    'type' => $notif->type ?? 'System',
                    'title' => $notif->title,
                    'message' => $notif->message,
                    'priority' => $notif->priority ?? 'normal',
                    'isRead' => (bool)$notif->is_read,
                    'time' => $notif->created_at ? $notif->created_at->diffForHumans() : 'Recently',
                ];
            });


        // 8. Staff on duty today (Only clinicians and receptionists - no admins)
        // Pre-aggregate today's appointments by staff_id to eliminate N+1 queries in the loop
        $staffAptCounts = Appointment::where('appointment_date', $todayStr)
            ->whereNotNull('staff_id')
            ->groupBy('staff_id')
            ->selectRaw('staff_id, count(*) as total')
            ->pluck('total', 'staff_id');

        $clinicians = Staff::where('status', 'active')
            ->whereIn('role', ['clinician', 'reception'])
            ->get()
            ->map(function ($staffMember) use ($staffAptCounts) {
                $appointmentsCount = (int) ($staffAptCounts[$staffMember->id] ?? 0);

                $specialization = $staffMember->specialization;
                if (empty($specialization)) {
                    $specialization = $staffMember->role === 'reception' ? 'Receptionist' : 'Clinical Specialist';
                }

                return [
                    'id' => $staffMember->id,
                    'name' => trim($staffMember->first_name . ' ' . $staffMember->last_name),
                    'role' => $staffMember->role,
                    'specialization' => $specialization,
                    'availability' => $staffMember->availability ?? 'available',
                    'todayAppointmentsCount' => $appointmentsCount,
                ];
            });

        return response()->json([
            'status' => 'success',
            'stats' => [
                'todayAppointments' => $todayAppointmentsCount,
                'checkedInToday' => $checkedInTodayCount,
                'completedToday' => $completedTodayCount,
                'pendingConfirmations' => $pendingAppointmentsCount,
                'totalPatients' => $totalPatientsCount,
                'newPatientsThisWeek' => $newPatientsThisWeek,
                'pendingNotes' => $pendingNotesCount,
                'totalRevenue' => (float) $totalRevenue,
                'todayRevenue' => (float) $todayRevenue,
                'monthRevenue' => (float) $monthRevenue,
            ],
            'todaySchedule' => $todayAppointments,
            'upcomingSchedule' => $upcomingAppointments,
            'recentAppointments' => $recentAppointments,
            'notifications' => $notifications,
            'clinicians' => $clinicians,
        ]);
    }
}

