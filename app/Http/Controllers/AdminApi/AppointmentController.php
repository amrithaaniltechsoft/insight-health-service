<?php

namespace App\Http\Controllers\AdminApi;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Patient;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\Service;
use App\Models\Staff;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Carbon\Carbon;

class AppointmentController extends Controller
{
    public function index(Request $request)
    {
        Appointment::syncOverdueNoShows();

        $query = Appointment::with(['patient.customer', 'service', 'staff', 'clinic', 'payments.transactions']);

        // Clinician authorization: a clinician can strictly ONLY see appointments allotted directly to them
        $user = $request->user();
        $staff = $user
            ? Staff::where('user_id', $user->id)->orWhere('email', $user->email)->first()
            : null;
        $actorStaff = $staff;
        $isClinician = ($staff && $staff->role === 'clinician') || ($user && $user->role === 'clinician');

        if ($isClinician) {
            if ($staff) {
                $query->where('staff_id', $staff->id);
            } else {
                $query->whereRaw('1 = 0');
            }
        } else if ($request->has('staff_id') && !empty($request->staff_id)) {
            $query->where('staff_id', $request->staff_id);
        }

        // Search query
        if ($request->has('search') && !empty($request->search)) {
            // Collapse repeated spaces so "Amritha   Anil" still matches the full name.
            $search = trim(preg_replace('/\s+/', ' ', $request->search));
            $query->where(function ($q) use ($search) {
                $q->where('appointment_code', 'like', "%{$search}%")
                  ->orWhereHas('patient', function ($pq) use ($search) {
                      $pq->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        // Match a full name typed as "First Last" (or "Last First").
                        ->orWhereRaw("CONCAT_WS(' ', first_name, last_name) LIKE ?", ["%{$search}%"])
                        ->orWhereRaw("CONCAT_WS(' ', last_name, first_name) LIKE ?", ["%{$search}%"])
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('patient_code', 'like', "%{$search}%");
                  })
                  // Some bookings store the customer id instead of a patient id.
                  ->orWhereHas('customer', function ($cq) use ($search) {
                      $cq->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhereRaw("CONCAT_WS(' ', first_name, last_name) LIKE ?", ["%{$search}%"])
                        ->orWhereRaw("CONCAT_WS(' ', last_name, first_name) LIKE ?", ["%{$search}%"])
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('customer_code', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->has('status') && !empty($request->status) && $request->status !== 'All') {
            $query->where('status', $request->status);
        }

        if ($request->has('date') && !empty($request->date)) {
            $query->where('appointment_date', $request->date);
        }

        if ($request->has('date_from') && !empty($request->date_from)) {
            $query->where('appointment_date', '>=', $request->date_from);
        }

        if ($request->has('date_to') && !empty($request->date_to)) {
            $query->where('appointment_date', '<=', $request->date_to);
        }

        if ($request->has('clinic_id') && !empty($request->clinic_id)) {
            $query->where('clinic_id', $request->clinic_id);
        }

        $perPage = intval($request->query('per_page', 10));
        if ($perPage <= 0) $perPage = 10;

        $paginated = $query->orderBy('appointment_date', 'desc')
            ->orderBy('start_time', 'asc')
            ->paginate($perPage);

        $items = collect($paginated->items());

        // Batch pre-fetch all multi-service IDs in a single query (eliminates N+1 Service::whereIn)
        $allServiceIds = $items->pluck('service_ids')
            ->filter()
            ->flatten()
            ->unique()
            ->filter()
            ->values();

        $servicesMap = $allServiceIds->isNotEmpty()
            ? Service::whereIn('id', $allServiceIds)->get()->keyBy('id')
            : collect();

        // Batch pre-fetch fallback customers in a single query (eliminates N+1 Customer::find)
        $fallbackCustomerIds = $items->whereNull('patient')
            ->pluck('patient_id')
            ->filter()
            ->unique()
            ->values();

        $customersMap = $fallbackCustomerIds->isNotEmpty()
            ? Customer::whereIn('id', $fallbackCustomerIds)->get()->keyBy('id')
            : collect();

        $appointments = $items->map(function ($apt) use ($servicesMap, $customersMap) {
            $patientName = 'N/A';
            $patientIdStr = '';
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
                $patientIdStr = $p->patient_code ?? ('PAT-' . str_pad($p->id, 4, '0', STR_PAD_LEFT));
                $patientEmail = $p->email ?? ($p->customer ? $p->customer->email : '');
                $patientPhone = $p->phone ?? ($p->customer ? $p->customer->phone : '');
            } else if ($apt->patient_id) {
                $c = $customersMap->get($apt->patient_id);
                if ($c) {
                    $name = trim(($c->first_name ?? '') . ' ' . ($c->last_name ?? ''));
                    if (empty($name) && !empty($c->name)) $name = $c->name;
                    $patientName = !empty($name) ? $name : ('Customer #' . $c->id);
                    $patientIdStr = $c->customer_code ?? ('CUST-' . str_pad($c->id, 4, '0', STR_PAD_LEFT));
                    $patientEmail = $c->email ?? '';
                    $patientPhone = $c->phone ?? '';
                }
            }

            $serviceTitles = [];
            if (is_array($apt->service_ids) && count($apt->service_ids) > 0) {
                $serviceTitles = collect($apt->service_ids)
                    ->map(fn($id) => $servicesMap->get($id))
                    ->filter()
                    ->map(fn($s) => $s->title ?? $s->service_name)
                    ->values()
                    ->toArray();
            }
            if (count($serviceTitles) === 0 && $apt->service) {
                $serviceTitles[] = $apt->service->title ?? $apt->service->service_name;
            }
            $serviceDisplay = count($serviceTitles) > 0 ? implode(" + ", $serviceTitles) : 'Health Scan';

            $pay = $apt->payments->sortByDesc('id')->first();
            $totalAmount = 0.0;
            $amountPaid = 0.0;

            if ($pay) {
                $totalAmount = (float) $pay->total_amount;
                $amountPaid = (float) $pay->amount_paid;
            } else {
                if (is_array($apt->service_ids) && count($apt->service_ids) > 0) {
                    $totalAmount = (float) collect($apt->service_ids)
                        ->map(fn($id) => $servicesMap->get($id))
                        ->filter()
                        ->sum('price');
                }
                if ($totalAmount <= 0 && $apt->service) {
                    $totalAmount = (float) ($apt->service->price ?? 80.0);
                }
                if ($totalAmount <= 0) $totalAmount = 80.0;

                if ($apt->payment_status === 'Paid') {
                    $amountPaid = $totalAmount;
                } elseif ($apt->payment_status === 'Partial') {
                    $amountPaid = round($totalAmount * 0.5, 2);
                } else {
                    $amountPaid = 0.0;
                }
            }

            $amountDue = max(0, $totalAmount - $amountPaid);
            $computedPaymentStatus = ($amountDue <= 0 && $totalAmount > 0)
                ? 'Paid'
                : ($amountPaid > 0 ? 'Partial' : ($apt->payment_status ?: 'Pending'));
            if ($pay && $pay->status === 'Refunded') {
                $computedPaymentStatus = 'Refunded';
            }

            return [
                'id' => $apt->appointment_code,
                'rawId' => $apt->id,
                'patientName' => $patientName,
                'patientId' => $patientIdStr,
                'patientEmail' => $patientEmail,
                'patientPhone' => $patientPhone,
                'service' => $serviceDisplay,
                'serviceId' => $apt->service_id,
                'serviceIds' => $apt->service_ids ?? ($apt->service_id ? [$apt->service_id] : []),
                'date' => $apt->appointment_date ? (is_string($apt->appointment_date) ? $apt->appointment_date : $apt->appointment_date->format('Y-m-d')) : '',
                'time' => $apt->start_time ? date('g:i A', strtotime($apt->start_time)) : '',
                'status' => $apt->status,
                'paymentStatus' => $computedPaymentStatus,
                'totalAmount' => $totalAmount,
                'amountPaid' => $amountPaid,
                'amountDue' => $amountDue,
                'paymentId' => $pay ? $pay->id : null,
                'invoiceNumber' => $pay ? $pay->invoice_number : null,
                'clinician' => $apt->staff ? trim($apt->staff->first_name . ' ' . $apt->staff->last_name) : 'Unassigned',
                'staffId' => $apt->staff_id,
                'notes' => $apt->notes,
                'cancellationReason' => $apt->cancellation_reason,
                'cancellationDate' => $apt->cancelled_at ? $apt->cancelled_at->format('Y-m-d g:i A') : null,
                'cancelledBy' => $apt->cancelled_by,
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $appointments,
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
            ]
        ]);
    }

    public function bookedSlots(Request $request)
    {
        $date = $request->query('date');
        $staffIdParam = $request->query('staff_id');

        if (!$date) {
            return response()->json(['status' => 'success', 'bookedSlots' => []]);
        }

        $query = Appointment::where('appointment_date', $date)
            ->where('status', '!=', 'Cancelled');

        if ($staffIdParam) {
            $staff = Staff::where('id', $staffIdParam)
                ->orWhere('staff_code', $staffIdParam)
                ->orWhere(\DB::raw("CONCAT(first_name, ' ', last_name)"), 'like', "%{$staffIdParam}%")
                ->orWhere('first_name', 'like', "%{$staffIdParam}%")
                ->first();

            if ($staff) {
                $query->where('staff_id', $staff->id);
            }
        }

        $bookedSlots = $query->pluck('start_time')->flatMap(function($t) {
            if (!$t) return [];
            $ts = strtotime($t);
            if (!$ts) return [$t];
            return [
                $t,
                date('h:i A', $ts),
                date('g:i A', $ts),
                date('H:i:s', $ts),
                date('H:i', $ts),
            ];
        })->unique()->values()->toArray();

        return response()->json([
            'status' => 'success',
            'bookedSlots' => $bookedSlots
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'patient_id' => 'required',
            'service_id' => 'nullable',
            'service_ids' => 'nullable|array',
            'appointment_date' => 'required|date',
            'start_time' => 'required',
            'clinic_id' => 'nullable',
            'staff_id' => 'nullable',
            'notes' => 'nullable|string',
        ]);

        // Find patient in Patient table first
        $patient = Patient::where('id', $validated['patient_id'])
            ->orWhere('patient_code', $validated['patient_id'])
            ->first();

        // Fallback: search Customer table if not found in Patient table
        if (!$patient) {
            $customer = Customer::where('id', $validated['patient_id'])
                ->orWhere('customer_code', $validated['patient_id'])
                ->first();

            if ($customer) {
                $patient = Patient::firstOrCreate(
                    ['customer_id' => $customer->id, 'email' => $customer->email],
                    [
                        'patient_code' => Patient::generateNextPatientCode(),
                        'first_name' => $customer->first_name ?? 'Customer',
                        'last_name' => $customer->last_name ?? '',
                        'dob' => $customer->dob,
                        'gender' => $customer->gender ?? 'Other',
                        'phone' => $customer->phone,
                        'status' => 'active',
                    ]
                );
            }
        }

        if (!$patient) {
            return response()->json(['message' => 'Patient record not found.'], 404);
        }

        // Multi-service resolution
        $rawServiceIds = $request->input('service_ids', []);
        if (!is_array($rawServiceIds) && !empty($rawServiceIds)) {
            $rawServiceIds = [$rawServiceIds];
        }
        if (empty($rawServiceIds) && !empty($validated['service_id'])) {
            $rawServiceIds = [$validated['service_id']];
        }

        $serviceIds = array_values(array_filter(array_map(function($id) {
            return intval(preg_replace('/[^0-9]/', '', (string)$id));
        }, (array)$rawServiceIds)));

        $serviceNames = [];
        $service = null;

        if (count($serviceIds) > 0) {
            $services = Service::whereIn('id', $serviceIds)->get();
            if ($services->count() > 0) {
                $service = $services->first();
                $serviceNames = $services->map(fn($s) => $s->title ?? $s->service_name)->filter()->toArray();
            }
        }

        // Fallback Single Service ID resolution
        if (!$service && !empty($validated['service_id'])) {
            $service = Service::where('title', 'like', "%{$validated['service_id']}%")
                ->orWhere('service_name', 'like', "%{$validated['service_id']}%")
                ->first();
        }

        $serviceId = $service ? $service->id : null;
        if ($serviceId && !in_array($serviceId, $serviceIds)) {
            $serviceIds[] = $serviceId;
        }
        if (empty($serviceId) && empty($serviceIds)) {
            return response()->json([
                'status' => 'error',
                'message' => 'A valid service is required to book an appointment.',
            ], 422);
        }
        if ($service && count($serviceNames) === 0) {
            $serviceNames[] = $service->title ?? $service->service_name;
        }

        // Combine notes with multi-service summary
        $notesText = $validated['notes'] ?? '';
        if (count($serviceNames) > 1) {
            $summary = "Selected Services: " . implode(", ", $serviceNames);
            $notesText = !empty($notesText) ? ($summary . " | " . $notesText) : $summary;
        }

        // Robust Staff ID resolution
        $staffId = null;
        if (!empty($validated['staff_id'])) {
            $assignedStaff = Staff::where('id', $validated['staff_id'])
                ->orWhere('staff_code', $validated['staff_id'])
                ->orWhere(\DB::raw("CONCAT(first_name, ' ', last_name)"), 'like', "%{$validated['staff_id']}%")
                ->orWhere('first_name', 'like', "%{$validated['staff_id']}%")
                ->first();

            if ($assignedStaff) {
                if ($assignedStaff->status === 'inactive' || $assignedStaff->status === 'revoked') {
                    return response()->json(['message' => 'Cannot assign appointment: Staff account access is revoked.'], 422);
                }
                if ($assignedStaff->availability === 'unavailable') {
                    return response()->json(['message' => 'Cannot assign appointment: Clinician is currently marked as Unavailable.'], 422);
                }
                $staffId = $assignedStaff->id;
            }
        }

        // Format start_time to HH:i:s for MySQL TIME column compatibility
        $startTs = strtotime($validated['start_time']);
        if ($startTs === false) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid appointment start time format.',
            ], 422);
        }
        $startTimeFormatted = date('H:i:s', $startTs);

        if ($scheduleError = $this->validateClinicSchedule($validated['appointment_date'], $startTimeFormatted, $staffId ? (int)$staffId : null)) {
            return response()->json(['message' => $scheduleError], 422);
        }

        $code = Appointment::generateNextAppointmentCode();

        // Calculate appointment service total price
        $totalPrice = 0.0;
        if (!empty($serviceIds)) {
            $services = Service::whereIn('id', $serviceIds)->get();
            $totalPrice = (float) $services->sum('price');
        }
        if ($totalPrice <= 0 && $service) {
            $totalPrice = (float) $service->price;
        }
        if ($totalPrice <= 0 && !empty($request->input('total_amount'))) {
            $totalPrice = (float) $request->input('total_amount');
        }
        if ($totalPrice <= 0) {
            $totalPrice = 80.00;
        }

        // Determine payment option and amounts
        $paymentOption = $request->input('payment_option', 'pay_at_clinic');
        $paymentMethod = $request->input('payment_method', 'Card');
        $amountPaid = 0.0;
        $paymentStatus = 'Pending';

        if ($paymentOption === 'full') {
            $amountPaid = (float) $request->input('amount_paid', $totalPrice);
            if ($amountPaid <= 0) $amountPaid = $totalPrice;
            $paymentStatus = 'Paid';
        } elseif ($paymentOption === 'deposit') {
            $amountPaid = (float) $request->input('amount_paid', round($totalPrice * 0.5, 2));
            if ($amountPaid <= 0) $amountPaid = round($totalPrice * 0.5, 2);
            $paymentStatus = 'Partial';
        } elseif ($paymentOption === 'custom') {
            $amountPaid = (float) $request->input('amount_paid', 0);
            if ($amountPaid >= $totalPrice && $totalPrice > 0) {
                $paymentStatus = 'Paid';
            } elseif ($amountPaid > 0) {
                $paymentStatus = 'Partial';
            } else {
                $paymentStatus = 'Pending';
            }
        } else {
            // pay_at_clinic or no immediate payment
            $amountPaid = (float) $request->input('amount_paid', 0);
            if ($amountPaid >= $totalPrice && $totalPrice > 0) {
                $paymentStatus = 'Paid';
            } elseif ($amountPaid > 0) {
                $paymentStatus = 'Partial';
            } else {
                $amountPaid = 0.0;
                $paymentStatus = 'Pending';
            }
        }

        $appointment = Appointment::create([
            'appointment_code' => $code,
            'patient_id' => $patient->id,
            'service_id' => $serviceId,
            'service_ids' => $serviceIds,
            'clinic_id' => $validated['clinic_id'] ?? null,
            'staff_id' => $staffId,
            'appointment_date' => $validated['appointment_date'],
            'start_time' => $startTimeFormatted,
            'status' => ($amountPaid > 0) ? 'Confirmed' : 'Scheduled',
            'payment_status' => $paymentStatus,
            'notes' => $notesText,
        ]);

        // Record payment in financial ledger
        $invoiceNum = 'INV-' . date('Y') . '-' . rand(1000, 9999);
        $payment = Payment::create([
            'invoice_number' => $invoiceNum,
            'appointment_id' => $appointment->id,
            'patient_id' => $patient->id,
            'subtotal' => $totalPrice,
            'tax' => 0.00,
            'discount' => 0.00,
            'total_amount' => $totalPrice,
            'amount_paid' => $amountPaid,
            'payment_method' => $paymentMethod,
            'status' => $paymentStatus,
            'transaction_ref' => $request->input('transaction_ref'),
        ]);

        if ($amountPaid > 0) {
            $txnType = ($paymentOption === 'deposit' || $paymentStatus === 'Partial') ? 'Advance Deposit' : 'Full Payment';
            $txnNotes = ($paymentOption === 'deposit' || $paymentStatus === 'Partial')
                ? 'Advance payment recorded at booking'
                : 'Full payment recorded at booking';

            PaymentTransaction::create([
                'payment_id' => $payment->id,
                'amount' => $amountPaid,
                'payment_method' => $paymentMethod,
                'transaction_type' => $txnType,
                'transaction_ref' => $request->input('transaction_ref') ?: ('TXN-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)))),
                'notes' => $txnNotes,
                'paid_at' => now(),
            ]);
        }

        $actorId = $request->user() ? $request->user()->id : null;
        try {
            NotificationService::notifyAppointmentCreated($appointment->fresh(['patient', 'service', 'staff']), $actorId);
        } catch (\Throwable $e) {
            \Log::warning("Notification dispatch failed: " . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Appointment created successfully',
            'data' => $appointment
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $user = $request->user();
        $staff = $user
            ? Staff::where('user_id', $user->id)->orWhere('email', $user->email)->first()
            : null;
        $actorStaff = $staff;
        $isClinician = ($staff && $staff->role === 'clinician') || ($user && $user->role === 'clinician');

        $query = Appointment::where(function($q) use ($id) {
            $q->where('id', $id)->orWhere('appointment_code', $id);
        });

        if ($isClinician) {
            if ($staff) {
                $query->where('staff_id', $staff->id);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $appointment = $query->first();
        if (!$appointment) {
            return response()->json([
                'status' => 'error',
                'message' => 'Appointment not found or not allotted to your clinician account.'
            ], 403);
        }

        // Capture previous state for delta detection
        $oldStatus = $appointment->status;
        if ($oldStatus === 'Completed') {
            return response()->json([
                'status' => 'error',
                'message' => 'Completed appointments cannot be modified.',
            ], 422);
        }
        $oldStaffId = $appointment->staff_id;
        $oldDate = $appointment->appointment_date ? (is_string($appointment->appointment_date) ? $appointment->appointment_date : $appointment->appointment_date->format('Y-m-d')) : '';
        $oldTime = $appointment->start_time;

        $validated = $request->validate([
            'status' => 'nullable|string',
            'payment_status' => 'nullable|string',
            'staff_id' => 'nullable',
            'service_id' => 'nullable',
            'service_ids' => 'nullable|array',
            'appointment_date' => 'nullable|date',
            'start_time' => 'nullable',
            'notes' => 'nullable|string',
            'cancellation_reason' => 'nullable|string',
        ]);

        if ($isClinician) {
            unset($validated['staff_id']);
        }

        $updateData = [];

        if (!empty($validated['status'])) {
            $updateData['status'] = $validated['status'];
        }

        if (!empty($validated['payment_status'])) {
            $updateData['payment_status'] = $validated['payment_status'];
        }

        if (!empty($validated['appointment_date'])) {
            $updateData['appointment_date'] = $validated['appointment_date'];
        }

        if (!empty($validated['start_time'])) {
            $updateData['start_time'] = date('H:i:s', strtotime($validated['start_time']));
        }

        if (array_key_exists('notes', $validated)) {
            $updateData['notes'] = $validated['notes'];
        }

        if (array_key_exists('cancellation_reason', $validated)) {
            $updateData['cancellation_reason'] = $validated['cancellation_reason'];
        }

        if (($validated['status'] ?? null) === 'Cancelled' && $oldStatus !== 'Cancelled') {
            $updateData['cancelled_at'] = now();
            $updateData['cancelled_by'] = $actorStaff
                ? trim($actorStaff->first_name . ' ' . $actorStaff->last_name)
                : ($user ? ($user->name ?? $user->email) : 'Admin');
        }

        // Multi-service update
        if (array_key_exists('service_ids', $validated) && is_array($validated['service_ids']) && count($validated['service_ids']) > 0) {
            $numericIds = array_values(array_filter(array_map(function($sId) {
                return intval(preg_replace('/[^0-9]/', '', (string)$sId));
            }, $validated['service_ids'])));

            $services = Service::whereIn('id', $numericIds)->get();
            if ($services->count() > 0) {
                $updateData['service_id'] = $services->first()->id;
                $updateData['service_ids'] = $numericIds;
                $names = $services->map(fn($s) => $s->title ?? $s->service_name)->filter()->toArray();
                $existingNotes = $updateData['notes'] ?? $appointment->notes ?? '';
                // remove previous "Selected Services: ..." tag if present
                $existingNotes = preg_replace('/Selected Services: [^|]+\s*\|?\s*/', '', $existingNotes);
                $summary = "Selected Services: " . implode(", ", $names);
                $updateData['notes'] = !empty(trim($existingNotes)) ? ($summary . " | " . trim($existingNotes)) : $summary;
            }
        } else if (!empty($validated['service_id'])) {
            $service = Service::find($validated['service_id']);
            if (!$service) {
                $rawId = intval(preg_replace('/[^0-9]/', '', $validated['service_id']));
                $service = Service::where('id', $rawId)
                    ->orWhere('title', 'like', "%{$validated['service_id']}%")
                    ->orWhere('service_name', 'like', "%{$validated['service_id']}%")
                    ->first();
            }
            if ($service) {
                $updateData['service_id'] = $service->id;
                $updateData['service_ids'] = [$service->id];
            }
        }

        if (!empty($validated['staff_id'])) {
            $staff = Staff::where('id', $validated['staff_id'])
                ->orWhere('staff_code', $validated['staff_id'])
                ->orWhere(\DB::raw("CONCAT(first_name, ' ', last_name)"), 'like', "%{$validated['staff_id']}%")
                ->orWhere('first_name', 'like', "%{$validated['staff_id']}%")
                ->first();

            if ($staff) {
                if ($staff->status === 'inactive' || $staff->status === 'revoked') {
                    return response()->json(['message' => 'Cannot assign appointment: Staff account access is revoked.'], 422);
                }
                if ($staff->availability === 'unavailable') {
                    return response()->json(['message' => 'Cannot assign appointment: Clinician is currently marked as Unavailable.'], 422);
                }
                $updateData['staff_id'] = $staff->id;
            }
        }

        if (!empty($updateData)) {
            $targetDate = (string)($updateData['appointment_date'] ?? $oldDate);
            $targetTime = (string)($updateData['start_time'] ?? $oldTime);

            // If reverting a No-Show appointment back to Scheduled, a new valid date and time are mandatory
            if ($oldStatus === 'No-Show' && ($updateData['status'] ?? null) === 'Scheduled') {
                if (empty($updateData['appointment_date']) || empty($updateData['start_time'])) {
                    return response()->json([
                        'message' => 'Please select a new date and time before reverting a No-Show appointment to Scheduled.',
                    ], 422);
                }
                $newDateNormalized = Carbon::parse($targetDate)->toDateString();
                $oldDateNormalized = $oldDate ? Carbon::parse($oldDate)->toDateString() : '';
                if ($newDateNormalized < Carbon::today()->toDateString()) {
                    return response()->json([
                        'message' => 'New appointment date cannot be in the past.',
                    ], 422);
                }
                if ($newDateNormalized === $oldDateNormalized && $targetTime === $oldTime) {
                    return response()->json([
                        'message' => 'Please select a new date or time slot when reverting a No-Show appointment to Scheduled.',
                    ], 422);
                }
            }

            if (isset($updateData['appointment_date']) || isset($updateData['start_time']) || isset($updateData['staff_id'])) {
                $targetStaffId = $updateData['staff_id'] ?? $oldStaffId;
                if ($scheduleError = $this->validateClinicSchedule($targetDate, $targetTime, $targetStaffId ? (int)$targetStaffId : null)) {
                    return response()->json(['message' => $scheduleError], 422);
                }
            }
            $appointment->update($updateData);
        }

        $freshApt = $appointment->fresh(['patient', 'service', 'staff']);
        $actorId = $request->user() ? $request->user()->id : null;

        try {
            // Trigger 1: Allotment / Assignment to clinician
            if (isset($updateData['staff_id']) && $updateData['staff_id'] != $oldStaffId) {
                NotificationService::notifyAppointmentAssigned($freshApt, (int)$updateData['staff_id'], $oldStaffId ? (int)$oldStaffId : null, $actorId);
            }

            // Trigger 2: Rescheduled (Date or Time altered)
            $dateChanged = isset($updateData['appointment_date']) && $updateData['appointment_date'] != $oldDate;
            $timeChanged = isset($updateData['start_time']) && $updateData['start_time'] != $oldTime;
            if ($dateChanged || $timeChanged) {
                NotificationService::notifyAppointmentRescheduled($freshApt, (string)$oldDate, (string)$oldTime, $actorId);
            }

            // Trigger 3: Checked-In (Patient Arrival)
            if (isset($updateData['status']) && $updateData['status'] === 'Checked-In' && $oldStatus !== 'Checked-In') {
                NotificationService::notifyAppointmentCheckedIn($freshApt, $actorId);
            }

            // Trigger 4: Cancelled
            if (isset($updateData['status']) && $updateData['status'] === 'Cancelled' && $oldStatus !== 'Cancelled') {
                $reason = $validated['cancellation_reason'] ?? $request->input('notes');
                NotificationService::notifyAppointmentCancelled($freshApt, $reason, $actorId);
            }
        } catch (\Throwable $e) {
            \Log::warning("Notification dispatch failed on update: " . $e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Appointment updated successfully',
            'data' => $freshApt
        ]);
    }


    /**
     * Delete an appointment. Only cancelled appointments can be removed, so a
     * live booking can never be erased by accident.
     */
    public function destroy(Request $request, $id)
    {
        $user = $request->user();
        $staff = $user
            ? Staff::where('user_id', $user->id)->orWhere('email', $user->email)->first()
            : null;
        $actorStaff = $staff;
        $isClinician = ($staff && $staff->role === 'clinician') || ($user && $user->role === 'clinician');

        $query = Appointment::where(function ($q) use ($id) {
            $q->where('id', $id)->orWhere('appointment_code', $id);
        });

        if ($isClinician) {
            if ($staff) {
                $query->where('staff_id', $staff->id);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $appointment = $query->first();
        if (!$appointment) {
            return response()->json([
                'status' => 'error',
                'message' => 'Appointment not found.',
            ], 404);
        }

        if ($appointment->status !== 'Cancelled') {
            return response()->json([
                'status' => 'error',
                'message' => 'Only cancelled appointments can be deleted.',
            ], 422);
        }

        $appointment->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Appointment deleted successfully',
        ]);
    }


    public function calendar(Request $request)
    {
        Appointment::syncOverdueNoShows();

        $user = $request->user();
        $staff = $user
            ? Staff::where('user_id', $user->id)->orWhere('email', $user->email)->first()
            : null;
        $actorStaff = $staff;
        $isClinician = ($staff && $staff->role === 'clinician') || ($user && $user->role === 'clinician');

        $query = Appointment::with(['patient', 'service', 'staff']);

        if ($isClinician) {
            if ($staff) {
                $query->where('staff_id', $staff->id);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $appointments = $query->get()
            ->map(function ($apt) {
                return [
                    'id' => $apt->appointment_code,
                    'title' => ($apt->patient ? ($apt->patient->first_name . ' ' . $apt->patient->last_name) : 'Patient') . ' - ' . ($apt->service ? ($apt->service->title ?? $apt->service->service_name) : 'Scan'),
                    'start' => ($apt->appointment_date ? $apt->appointment_date->format('Y-m-d') : date('Y-m-d')) . 'T' . $apt->start_time,
                    'status' => $apt->status,
                    'clinician' => $apt->staff ? ($apt->staff->first_name . ' ' . $apt->staff->last_name) : 'Unassigned',
                ];
            });

        return response()->json([
            'status' => 'success',
            'events' => $appointments
        ]);
    }

    /**
     * Add one or more additional services to an existing appointment and record payment / ledger entry.
     */
    public function addService(Request $request, $id)
    {
        $appointment = Appointment::where(function ($q) use ($id) {
            $q->where('id', $id)->orWhere('appointment_code', $id);
        })->first();

        if (!$appointment) {
            return response()->json(['status' => 'error', 'message' => 'Appointment not found'], 404);
        }

        $validated = $request->validate([
            'service_ids' => 'required|array|min:1',
            'payment_option' => 'nullable|string|in:full,deposit,pay_at_clinic',
            'payment_method' => 'nullable|string',
            'amount_paid' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        $newServiceIds = array_values(array_filter(array_map(function ($sId) {
            return intval(preg_replace('/[^0-9]/', '', (string)$sId));
        }, $validated['service_ids'])));

        if (empty($newServiceIds)) {
            return response()->json(['status' => 'error', 'message' => 'No valid service selected.'], 422);
        }

        $newServices = Service::whereIn('id', $newServiceIds)->get();
        if ($newServices->isEmpty()) {
            return response()->json(['status' => 'error', 'message' => 'Selected services not found in catalogue.'], 404);
        }

        $newServicesTotal = (float) $newServices->sum('price');
        $newServiceTitles = $newServices->map(fn($s) => $s->title ?? $s->service_name)->filter()->toArray();

        // Merge service IDs
        $currentServiceIds = is_array($appointment->service_ids) ? $appointment->service_ids : ($appointment->service_id ? [$appointment->service_id] : []);
        $mergedServiceIds = array_values(array_unique(array_merge($currentServiceIds, $newServiceIds)));

        $appointment->service_ids = $mergedServiceIds;
        if (empty($appointment->service_id) && count($mergedServiceIds) > 0) {
            $appointment->service_id = $mergedServiceIds[0];
        }

        $addedNote = "Added Service(s): " . implode(", ", $newServiceTitles);
        $appointment->notes = !empty($appointment->notes) ? ($appointment->notes . " | " . $addedNote) : $addedNote;

        // Payment Calculation
        $paymentOption = $validated['payment_option'] ?? 'pay_at_clinic';
        $paymentMethod = $validated['payment_method'] ?? 'Card';
        $amountPaidNow = 0.0;

        if ($paymentOption === 'full') {
            $amountPaidNow = isset($validated['amount_paid']) && $validated['amount_paid'] > 0
                ? (float)$validated['amount_paid']
                : $newServicesTotal;
        } elseif ($paymentOption === 'deposit') {
            $amountPaidNow = isset($validated['amount_paid']) && $validated['amount_paid'] > 0
                ? (float)$validated['amount_paid']
                : round($newServicesTotal * 0.5, 2);
        } else {
            // pay_at_clinic
            $amountPaidNow = 0.0;
        }

        // Find or create Payment record
        $payment = Payment::where('appointment_id', $appointment->id)->first();
        if (!$payment) {
            $prevTotal = (float) Service::whereIn('id', $currentServiceIds)->sum('price') ?: 80.0;
            $prevPaid = ($appointment->payment_status === 'Paid') ? $prevTotal : (($appointment->payment_status === 'Partial') ? round($prevTotal * 0.5, 2) : 0.0);
            $invoiceNum = 'INV-' . date('Y') . '-' . str_pad($appointment->id, 4, '0', STR_PAD_LEFT);
            if (Payment::where('invoice_number', $invoiceNum)->exists()) {
                $invoiceNum = 'INV-' . date('Y') . '-' . rand(1000, 9999);
            }

            $payment = Payment::create([
                'invoice_number' => $invoiceNum,
                'appointment_id' => $appointment->id,
                'patient_id' => $appointment->patient_id,
                'subtotal' => $prevTotal,
                'total_amount' => $prevTotal,
                'amount_paid' => $prevPaid,
                'payment_method' => $paymentMethod,
                'status' => $appointment->payment_status ?: 'Pending',
            ]);
        }

        $payment->total_amount = (float) $payment->total_amount + $newServicesTotal;
        $payment->subtotal = (float) $payment->subtotal + $newServicesTotal;
        $payment->amount_paid = (float) $payment->amount_paid + $amountPaidNow;

        $newPaymentStatus = ($payment->amount_paid >= $payment->total_amount && $payment->total_amount > 0)
            ? 'Paid'
            : ($payment->amount_paid > 0 ? 'Partial' : 'Pending');

        $payment->status = $newPaymentStatus;
        if ($amountPaidNow > 0) {
            $payment->payment_method = $paymentMethod;
        }
        $payment->save();

        if ($amountPaidNow > 0) {
            $txnType = ($paymentOption === 'deposit') ? 'Advance Deposit (Added Service)' : 'Service Addition Payment';
            $txnNotes = 'Payment for added service(s): ' . implode(', ', $newServiceTitles);
            $txnRef = 'TXN-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

            PaymentTransaction::create([
                'payment_id' => $payment->id,
                'amount' => $amountPaidNow,
                'payment_method' => $paymentMethod,
                'transaction_type' => $txnType,
                'transaction_ref' => $txnRef,
                'notes' => $txnNotes,
                'paid_at' => now(),
            ]);
        }

        $appointment->payment_status = $newPaymentStatus;
        if ($amountPaidNow > 0 && $appointment->status === 'Scheduled') {
            $appointment->status = 'Confirmed';
        }
        $appointment->save();

        $fresh = $appointment->fresh(['patient', 'service', 'staff', 'payments.transactions']);

        return response()->json([
            'status' => 'success',
            'message' => 'Service added successfully and ledger updated.',
            'data' => [
                'appointment' => $fresh,
                'payment' => $payment->fresh(['transactions']),
                'totalAmount' => (float)$payment->total_amount,
                'amountPaid' => (float)$payment->amount_paid,
                'amountDue' => max(0, (float)$payment->total_amount - (float)$payment->amount_paid),
                'paymentStatus' => $newPaymentStatus,
            ]
        ]);
    }

    /**
     * Record a payment against an appointment (Pay Now action).
     */
    /**
     * Validate that an appointment date/time does not fall on a clinic public holiday,
     * non-working day, clinic lunch break, or clinician unavailable/partial-leave window.
     */
    private function validateClinicSchedule(?string $date, ?string $startTime, ?int $staffId = null): ?string
    {
        if ($staffId && $date) {
            $clinician = Staff::find($staffId);
            if ($clinician) {
                if ($clinician->isUnavailableOnDate($date)) {
                    return "The selected clinician is unavailable on {$date}.";
                }
                if ($startTime && ($partial = $clinician->getPartialLeaveForDate($date))) {
                    $slotTs = strtotime($startTime);
                    $fromTs = strtotime($partial['available_from'] ?? '');
                    $toTs = strtotime($partial['available_to'] ?? '');
                    if ($slotTs !== false && $fromTs !== false && $toTs !== false && $toTs > $fromTs) {
                        $slotMin = ((int)date('H', $slotTs)) * 60 + (int)date('i', $slotTs);
                        $fromMin = ((int)date('H', $fromTs)) * 60 + (int)date('i', $fromTs);
                        $toMin = ((int)date('H', $toTs)) * 60 + (int)date('i', $toTs);
                        if ($slotMin < $fromMin || $slotMin >= $toMin) {
                            return "The selected clinician is only available from {$partial['available_from']} to {$partial['available_to']} on {$date}.";
                        }
                    }
                }
            }
        }

        $settings = \App\Models\ClinicSetting::first();
        if (!$settings) {
            return null;
        }

        if ($date && is_array($settings->working_days)) {
            try {
                $dayName = strtolower(\Carbon\Carbon::parse($date)->format('l'));
                $allowedDays = array_map('strtolower', $settings->working_days);
                if (!in_array($dayName, $allowedDays, true)) {
                    $displayDay = \Carbon\Carbon::parse($date)->format('l');
                    return "Clinic is closed on {$displayDay}s. Please select a working day.";
                }
            } catch (\Throwable $e) {
                // ignore invalid date parse
            }
        }

        if ($date && !empty($settings->public_holidays)) {
            try {
                $targetDate = \Carbon\Carbon::parse($date)->format('Y-m-d');
                $targetDayMonth = \Carbon\Carbon::parse($date)->format('d M');
            } catch (\Throwable $e) {
                $targetDate = trim($date);
                $targetDayMonth = '';
            }

            $holidays = preg_split('/[\r\n,]+/', (string)$settings->public_holidays) ?: [];
            foreach ($holidays as $h) {
                $h = trim($h);
                if ($h === '') continue;
                try {
                    $parsed = \Carbon\Carbon::parse($h);
                    if ($parsed->format('Y-m-d') === $targetDate) {
                        return "Bookings are not allowed on public holidays ({$targetDate}).";
                    }
                    // Handle legacy day-month entries like "25 Dec"
                    if (!preg_match('/\d{4}/', $h) && $targetDayMonth !== '' && strcasecmp($parsed->format('d M'), $targetDayMonth) === 0) {
                        return "Bookings are not allowed on public holidays ({$targetDate}).";
                    }
                } catch (\Throwable $e) {
                    if ($h === $targetDate) {
                        return "Bookings are not allowed on public holidays ({$targetDate}).";
                    }
                }
            }
        }

        if ($startTime && !empty($settings->lunch_start_time) && !empty($settings->lunch_end_time)) {
            $slotTs = strtotime($startTime);
            $lunchStartTs = strtotime($settings->lunch_start_time);
            $lunchEndTs = strtotime($settings->lunch_end_time);

            if ($slotTs !== false && $lunchStartTs !== false && $lunchEndTs !== false && $lunchEndTs > $lunchStartTs) {
                $slotMinutes = ((int)date('H', $slotTs)) * 60 + (int)date('i', $slotTs);
                $lunchStartMin = ((int)date('H', $lunchStartTs)) * 60 + (int)date('i', $lunchStartTs);
                $lunchEndMin = ((int)date('H', $lunchEndTs)) * 60 + (int)date('i', $lunchEndTs);

                if ($slotMinutes >= $lunchStartMin && $slotMinutes < $lunchEndMin) {
                    return "Selected time falls within the clinic lunch break ({$settings->lunch_start_time} - {$settings->lunch_end_time}).";
                }
            }
        }

        return null;
    }

    public function pay(Request $request, $id)
    {
        $appointment = Appointment::where(function ($q) use ($id) {
            $q->where('id', $id)->orWhere('appointment_code', $id);
        })->first();

        if (!$appointment) {
            return response()->json(['status' => 'error', 'message' => 'Appointment not found'], 404);
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_method' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        $paidNow = (float) $validated['amount'];
        $method = $validated['payment_method'] ?? 'Card';

        $payment = Payment::where('appointment_id', $appointment->id)->first();
        if (!$payment) {
            $serviceIds = is_array($appointment->service_ids) ? $appointment->service_ids : ($appointment->service_id ? [$appointment->service_id] : []);
            $totalPrice = (float) Service::whereIn('id', $serviceIds)->sum('price') ?: ($appointment->service ? (float)$appointment->service->price : 80.0);
            if ($totalPrice <= 0) $totalPrice = 80.0;

            $invoiceNum = 'INV-' . date('Y') . '-' . str_pad($appointment->id, 4, '0', STR_PAD_LEFT);
            if (Payment::where('invoice_number', $invoiceNum)->exists()) {
                $invoiceNum = 'INV-' . date('Y') . '-' . rand(1000, 9999);
            }

            $payment = Payment::create([
                'invoice_number' => $invoiceNum,
                'appointment_id' => $appointment->id,
                'patient_id' => $appointment->patient_id,
                'subtotal' => $totalPrice,
                'total_amount' => $totalPrice,
                'amount_paid' => 0.0,
                'payment_method' => $method,
                'status' => 'Pending',
            ]);
        }

        $newAmountPaid = (float)$payment->amount_paid + $paidNow;
        if ($newAmountPaid > (float)$payment->total_amount && (float)$payment->total_amount > 0) {
            $newAmountPaid = (float)$payment->total_amount;
        }

        $newStatus = ($newAmountPaid >= (float)$payment->total_amount && (float)$payment->total_amount > 0)
            ? 'Paid'
            : ($newAmountPaid > 0 ? 'Partial' : 'Pending');

        $payment->amount_paid = $newAmountPaid;
        $payment->payment_method = $method;
        $payment->status = $newStatus;
        $payment->save();

        $txnType = ($newStatus === 'Paid') ? 'Remaining Balance (At Clinic)' : 'Partial Payment (At Clinic)';
        $txnNotes = $validated['notes'] ?? (($newStatus === 'Paid') ? 'Full remaining balance settled at clinic' : 'Payment received at clinic');
        $txnRef = 'TXN-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

        PaymentTransaction::create([
            'payment_id' => $payment->id,
            'amount' => $paidNow,
            'payment_method' => $method,
            'transaction_type' => $txnType,
            'transaction_ref' => $txnRef,
            'notes' => $txnNotes,
            'paid_at' => now(),
        ]);

        $appointment->payment_status = $newStatus;
        if ($paidNow > 0 && $appointment->status === 'Scheduled') {
            $appointment->status = 'Confirmed';
        }
        $appointment->save();

        $fresh = $appointment->fresh(['patient', 'service', 'staff', 'payments.transactions']);

        return response()->json([
            'status' => 'success',
            'message' => 'Payment recorded successfully.',
            'data' => [
                'appointment' => $fresh,
                'payment' => $payment->fresh(['transactions']),
                'totalAmount' => (float)$payment->total_amount,
                'amountPaid' => (float)$payment->amount_paid,
                'amountDue' => max(0, (float)$payment->total_amount - (float)$payment->amount_paid),
                'paymentStatus' => $newStatus,
            ]
        ]);
    }
}
