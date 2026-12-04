<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClinicSetting extends Model
{
    use HasFactory;

    protected $table = 'clinic_settings';

    protected $fillable = [
        'opening_time',
        'closing_time',
        'lunch_start_time',
        'lunch_end_time',
        'working_days',
        'public_holidays',
        'same_day_booking',
        'cancellation_deadline_hours',
        'deposit_amounts',
        'payment_rules',
        'refund_policies',
    ];

    protected $casts = [
        'cancellation_deadline_hours' => 'integer',
        'working_days' => 'array',
    ];
}
