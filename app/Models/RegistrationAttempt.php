<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RegistrationAttempt extends Model
{
    public const UPDATED_AT = null;

    public const STATUS_SUCCEEDED         = 'succeeded';
    public const STATUS_FAILED_VALIDATION = 'failed_validation';
    public const STATUS_FAILED_OTHER      = 'failed_other';

    protected $fillable = [
        'email', 'status', 'errors', 'ip', 'user_agent',
    ];

    protected $casts = [
        'errors'     => 'array',
        'created_at' => 'datetime',
    ];
}
