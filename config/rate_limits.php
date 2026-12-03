<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Endpoint groups
    |--------------------------------------------------------------------------
    |
    | Every API route is assigned to one group. Plans define a limit and a
    | window (in seconds) per group, so "search" can be far stricter than
    | "default" without duplicating middleware configuration.
    |
    */

    'groups' => [
        'default' => [
            'label' => 'General',
            'description' => 'Document reads, profile and health endpoints.',
        ],
        'search' => [
            'label' => 'Search',
            'description' => 'Full-text search across documents.',
        ],
        'write' => [
            'label' => 'Write',
            'description' => 'Creating and updating records.',
        ],
        'export' => [
            'label' => 'Export',
            'description' => 'Bulk report exports.',
        ],
    ],

    /*
    | Used when a plan does not configure a specific group.
    */
    'fallback_limit' => [
        'limit' => 30,
        'window' => 60,
    ],

    /*
    | Plan given to identities that arrive without a key and without a session
    | (the anonymous IP fallback).
    */
    'anonymous_plan' => 'free',

    /*
    | "key" buckets each API key separately. "user" buckets every key that
    | belongs to the same user together, which is what most SaaS products do.
    */
    'identity_scope' => env('RATE_LIMIT_IDENTITY_SCOPE', 'key'),

    'key_prefix' => 'rl',

    /*
    |--------------------------------------------------------------------------
    | Abuse monitor
    |--------------------------------------------------------------------------
    |
    | The spike detector compares the last "window_minutes" of traffic with
    | the per-window average of the preceding "baseline_minutes". An identity
    | is flagged when the recent rate clears the multiplier, the floor and the
    | absolute minimum. A burst of blocked requests is flagged on its own.
    |
    */

    'abuse' => [
        'window_minutes' => 5,
        'baseline_minutes' => 60,
        'spike_multiplier' => 3.0,
        'min_requests' => 25,
        'baseline_floor' => 4,
        'blocked_min' => 5,
        'blocked_ratio' => 0.5,
        'cooldown_minutes' => 15,
    ],

];
