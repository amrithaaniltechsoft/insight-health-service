<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Appointment extends Model
{
    use HasFactory;

    protected $fillable = [
        'appointment_code',
        'patient_id',
        'clinic_id',
        'service_id',
        'service_ids',
        'staff_id',
        'appointment_date',
        'start_time',
        'end_time',
        'status',
        'payment_status',
        'source',
        'notes',
        'cancellation_reason',
        'cancelled_at',
        'cancelled_by',
    ];

    protected $casts = [
        'appointment_date' => 'date',
        'cancelled_at' => 'datetime',
        'service_ids' => 'array',
    ];

    /**
     * Automatically mark appointments as No-Show if 2 or more days have passed
     * since the appointment date and they are still not Completed, Cancelled, or No-Show.
     */
    public static function syncOverdueNoShows(): void
    {
        $cutoffDate = \Carbon\Carbon::today()->subDays(2)->toDateString();
        static::where('appointment_date', '<=', $cutoffDate)
            ->whereNotIn('status', ['Completed', 'Cancelled', 'No-Show'])
            ->update(['status' => 'No-Show']);
    }

    protected static function booted()
    {
        static::creating(function ($appointment) {
            if (empty($appointment->appointment_code)) {
                $appointment->appointment_code = static::generateNextAppointmentCode();
            }
        });
    }

    public static function generateNextAppointmentCode(): string
    {
        $lastAppointment = static::orderBy('id', 'desc')->first();
        $nextId = $lastAppointment ? ($lastAppointment->id + 1) : 1;

        return 'APT-' . str_pad($nextId, 4, '0', STR_PAD_LEFT);
    }

    public function patient()
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'patient_id');
    }

    public function clinic()
    {
        return $this->belongsTo(Clinic::class);
    }

    public function service()
    {
        return $this->belongsTo(Service::class);
    }

    public function staff()
    {
        return $this->belongsTo(Staff::class, 'staff_id');
    }

    public function clinicalNote()
    {
        return $this->hasOne(ClinicalNote::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }
}
