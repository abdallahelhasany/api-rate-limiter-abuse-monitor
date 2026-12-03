<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AbuseFlag extends Model
{
    protected $fillable = [
        'identity_type', 'identity_id', 'type', 'severity', 'message',
        'observed', 'baseline', 'metadata', 'detected_at', 'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'observed' => 'integer',
            'baseline' => 'float',
            'detected_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }
}
