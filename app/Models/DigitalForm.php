<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DigitalForm extends Model
{
    protected $fillable = [
        'title',
        'category',
        'description',
        'fields',
        'status',
        'responses_count',
    ];

    protected $casts = [
        'fields' => 'array',
        'responses_count' => 'integer',
    ];
}

