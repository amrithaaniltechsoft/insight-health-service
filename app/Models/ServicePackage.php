<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServicePackage extends Model
{
    protected $fillable = [
        'name',
        'description',
        'price',
        'service_ids',
        'status',
    ];

    protected $casts = [
        'price' => 'float',
        'service_ids' => 'array',
    ];
}

