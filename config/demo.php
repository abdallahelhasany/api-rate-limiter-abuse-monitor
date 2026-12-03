<?php

/*
|--------------------------------------------------------------------------
| Demo data
|--------------------------------------------------------------------------
|
| Seeded accounts and keys for the local demo. These are intentionally
| public and must never be reused outside a local installation.
|
*/

return [
    'password' => 'password',

    'show_seeded_keys' => env('SHOW_DEMO_KEYS', true),

    /* One-click demo sign-in, only ever active outside production. */
    'quick_login' => env('DEMO_QUICK_LOGIN', true),

    'accounts' => [
        ['name' => 'Abdallah Elhasany', 'email' => 'admin@example.com', 'role' => 'admin', 'plan' => 'enterprise'],
        ['name' => 'Mariam Fouad', 'email' => 'ops@example.com', 'role' => 'member', 'plan' => 'pro'],
        ['name' => 'Youssef Adel', 'email' => 'demo@example.com', 'role' => 'member', 'plan' => 'free'],
    ],

    'keys' => [
        ['label' => 'Free plan key (demo)', 'plaintext' => 'rl_demo_free_9f4c2b7e1a6d4c8f0b3e5a7d2c9f1b4e6a8d0c2e'],
        ['label' => 'Pro plan key (demo)', 'plaintext' => 'rl_demo_pro_3c8e1f6a9b2d5c7e0f4a8b1d3e6c9f2a5b8d1e4c'],
        ['label' => 'Enterprise key (demo)', 'plaintext' => 'rl_demo_enterprise_7a2c5e9f1b4d6a8c0e3f5b7d9a1c4e6f8b2d0a3c'],
    ],
];
