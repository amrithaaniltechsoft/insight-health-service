<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Staff extends Model
{
    use HasFactory;

    protected $table = 'staff';

    protected $fillable = [
        'user_id',
        'staff_code',
        'first_name',
        'last_name',
        'email',
        'phone',
        'role',
        'clinic_id',
        'specialization',
        'status',
        'availability',
        'max_slots_per_day',
        'working_days',
        'unavailable_dates',
        'partial_leaves',
    ];

    protected $casts = [
        'working_days' => 'array',
        'unavailable_dates' => 'array',
        'partial_leaves' => 'array',
    ];

    /**
     * Check whether this staff member is unavailable on a given YYYY-MM-DD date.
     * Supports single dates ("YYYY-MM-DD") and date ranges ("YYYY-MM-DD - YYYY-MM-DD").
     */
    public function isUnavailableOnDate(string $date): bool
    {
        $entries = $this->unavailable_dates;
        if (!is_array($entries) || empty($entries)) {
            return false;
        }

        try {
            $target = \Carbon\Carbon::parse($date)->toDateString();
        } catch (\Throwable $e) {
            return false;
        }

        foreach ($entries as $entry) {
            $raw = trim((string)$entry);
            if ($raw === '') continue;

            if (preg_match('/^(\d{4}-\d{2}-\d{2})\s*(?:-|to)\s*(\d{4}-\d{2}-\d{2})$/i', $raw, $m)) {
                $start = $m[1];
                $end = $m[2];
                if ($end < $start) {
                    [$start, $end] = [$end, $start];
                }
                if ($target >= $start && $target <= $end) {
                    return true;
                }
            } else {
                try {
                    if (\Carbon\Carbon::parse($raw)->toDateString() === $target) {
                        return true;
                    }
                } catch (\Throwable $e) {
                    if ($raw === $target) return true;
                }
            }
        }

        return false;
    }

    /**
     * Return partial leave availability window for a given YYYY-MM-DD date, or null.
     */
    public function getPartialLeaveForDate(string $date): ?array
    {
        $leaves = $this->partial_leaves;
        if (!is_array($leaves) || empty($leaves)) {
            return null;
        }

        try {
            $target = \Carbon\Carbon::parse($date)->toDateString();
        } catch (\Throwable $e) {
            return null;
        }

        foreach ($leaves as $leave) {
            if (!is_array($leave) || empty($leave['date'])) continue;
            try {
                if (\Carbon\Carbon::parse($leave['date'])->toDateString() === $target) {
                    return $leave;
                }
            } catch (\Throwable $e) {
                if (trim((string)$leave['date']) === $target) {
                    return $leave;
                }
            }
        }

        return null;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function clinic()
    {
        return $this->belongsTo(Clinic::class);
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class, 'staff_id');
    }

    public function clinicalNotes()
    {
        return $this->hasMany(ClinicalNote::class, 'clinician_id');
    }

    public function schedules()
    {
        return $this->hasMany(StaffSchedule::class, 'staff_id');
    }
}
