<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RequestLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'identity_type', 'identity_id', 'api_key_id', 'user_id', 'plan_id',
        'group_key', 'method', 'path', 'status_code', 'rate_limit',
        'rate_remaining', 'blocked', 'ip', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'blocked' => 'boolean',
            'created_at' => 'datetime',
            'rate_limit' => 'integer',
            'rate_remaining' => 'integer',
            'status_code' => 'integer',
        ];
    }
}
