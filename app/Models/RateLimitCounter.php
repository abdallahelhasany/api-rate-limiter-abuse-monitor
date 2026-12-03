<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RateLimitCounter extends Model
{
    public $timestamps = false;

    protected $fillable = ['identity_type', 'identity_id', 'group_key', 'window_start', 'hits'];

    protected function casts(): array
    {
        return [
            'window_start' => 'datetime',
            'hits' => 'integer',
        ];
    }
}
