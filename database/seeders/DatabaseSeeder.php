<?php

namespace Database\Seeders;

use App\Models\ApiKey;
use App\Models\Document;
use App\Models\Plan;
use App\Models\RequestLog;
use App\Models\User;
use App\Services\Abuse\AbuseMonitor;
use App\Services\ApiKeys\ApiKeyHasher;
use App\Services\RateLimiting\Identity;
use App\Services\RateLimiting\RateLimitService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $plans = $this->seedPlans();
        $users = $this->seedUsers($plans);
        $keys = $this->seedKeys($users);
        $this->seedDocuments();
        $this->seedTraffic($users, $keys, $plans);
        $this->seedCurrentWindows($users, $keys, $plans);

        $flags = app(AbuseMonitor::class)->scan();
        $this->command?->info("Seeded 3 plans, 3 users, 3 API keys, 12 documents and {$flags} abuse flag(s).");
    }

    /**
     * @return array<string, Plan>
     */
    private function seedPlans(): array
    {
        $definitions = [
            'free' => [
                'name' => 'Free',
                'description' => 'Anonymous and trial traffic.',
                'is_default' => true,
                'limits' => [
                    'default' => ['limit' => 30, 'window' => 60],
                    'search' => ['limit' => 10, 'window' => 60],
                    'write' => ['limit' => 15, 'window' => 60],
                    'export' => ['limit' => 2, 'window' => 60],
                ],
            ],
            'pro' => [
                'name' => 'Pro',
                'description' => 'Production integrations.',
                'is_default' => false,
                'limits' => [
                    'default' => ['limit' => 240, 'window' => 60],
                    'search' => ['limit' => 60, 'window' => 60],
                    'write' => ['limit' => 120, 'window' => 60],
                    'export' => ['limit' => 20, 'window' => 60],
                ],
            ],
            'enterprise' => [
                'name' => 'Enterprise',
                'description' => 'Internal platforms and partners.',
                'is_default' => false,
                'limits' => [
                    'default' => ['limit' => 1200, 'window' => 60],
                    'search' => ['limit' => 300, 'window' => 60],
                    'write' => ['limit' => 600, 'window' => 60],
                    'export' => ['limit' => 100, 'window' => 60],
                ],
            ],
        ];

        $plans = [];

        foreach ($definitions as $slug => $definition) {
            $plans[$slug] = Plan::create(['slug' => $slug] + $definition);
        }

        return $plans;
    }

    /**
     * @param  array<string, Plan>  $plans
     * @return array<string, User>
     */
    private function seedUsers(array $plans): array
    {
        $users = [];

        foreach (config('demo.accounts') as $account) {
            $user = User::create([
                'name' => $account['name'],
                'email' => $account['email'],
                'password' => config('demo.password'),
                'role' => $account['role'],
                'plan_id' => $plans[$account['plan']]->id,
                'email_verified_at' => now(),
            ]);

            $users[strtok($account['email'], '@')] = $user;
        }

        return $users;
    }

    /**
     * @param  array<string, User>  $users
     * @return array<string, ApiKey>
     */
    private function seedKeys(array $users): array
    {
        $hasher = app(ApiKeyHasher::class);
        $demoKeys = config('demo.keys');

        $specs = [
            ['key' => 'free', 'user' => 'demo', 'name' => 'Youssef — local scripts'],
            ['key' => 'pro', 'user' => 'ops', 'name' => 'Mariam — production'],
            ['key' => 'enterprise', 'user' => 'admin', 'name' => 'Abdallah — internal tools'],
        ];

        $keys = [];

        foreach ($specs as $index => $spec) {
            $plaintext = $demoKeys[$index]['plaintext'];

            $keys[$spec['key']] = ApiKey::create([
                'user_id' => $users[$spec['user']]->id,
                'plan_id' => null,
                'name' => $spec['name'],
                'prefix' => substr($plaintext, 0, 11),
                'key_hash' => $hasher->hash($plaintext),
                'last_used_at' => now()->subMinutes(2 + $index * 7),
                'last_used_ip' => '10.0.0.'.(4 + $index),
            ]);
        }

        return $keys;
    }

    private function seedDocuments(): void
    {
        $documents = [
            ['Access control policy', 'Roles, approvals and review cadence for production systems.', 'Security'],
            ['Vendor security review', 'Assessment of the payment provider and its data processing agreement.', 'Security'],
            ['On-call runbook', 'Escalation paths, dashboards and rollback steps for the API tier.', 'Platform'],
            ['Data retention schedule', 'How long each record type is kept and what deletes it.', 'Compliance'],
            ['API versioning guidelines', 'Deprecation windows, header conventions and migration notes.', 'Platform'],
            ['Incident postmortem — webhook outage', 'Timeline, contributing factors and follow-up actions.', 'Platform'],
            ['Customer onboarding checklist', 'Steps the support team follows for every new workspace.', 'Support'],
            ['Rate limit design notes', 'Why limits are fixed windows, and how counters stay correct under load.', 'Platform'],
            ['Backup and restore drill', 'Results of the quarterly restore test and the gaps it exposed.', 'Operations'],
            ['Penetration test summary', 'Findings from the external test and their remediation status.', 'Security'],
            ['Architecture decision record 014', 'Choosing a queue-backed retry strategy over inline retries.', 'Platform'],
            ['Service level objectives', 'Latency and availability targets for the public API.', 'Operations'],
        ];

        foreach ($documents as [$title, $body, $owner]) {
            Document::create(['title' => $title, 'body' => $body, 'owner' => $owner]);
        }
    }

    /**
     * @param  array<string, User>  $users
     * @param  array<string, ApiKey>  $keys
     * @param  array<string, Plan>  $plans
     */
    private function seedTraffic(array $users, array $keys, array $plans): void
    {
        mt_srand(20261203);

        $now = CarbonImmutable::now();

        $curve = [0.20, 0.15, 0.12, 0.10, 0.10, 0.20, 0.40, 0.70, 1.00, 1.20, 1.30, 1.40,
            1.30, 1.20, 1.30, 1.40, 1.30, 1.10, 0.80, 0.60, 0.50, 0.40, 0.35, 0.25];

        $profiles = [
            ['type' => 'key', 'id' => (string) $keys['pro']->id, 'key' => $keys['pro'], 'user' => $users['ops'], 'plan' => $plans['pro'], 'base' => 22, 'blocked' => 0.02],
            ['type' => 'key', 'id' => (string) $keys['enterprise']->id, 'key' => $keys['enterprise'], 'user' => $users['admin'], 'plan' => $plans['enterprise'], 'base' => 9, 'blocked' => 0.005],
            ['type' => 'key', 'id' => (string) $keys['free']->id, 'key' => $keys['free'], 'user' => $users['demo'], 'plan' => $plans['free'], 'base' => 7, 'blocked' => 0.07],
            ['type' => 'ip', 'id' => '198.51.100.77', 'key' => null, 'user' => null, 'plan' => $plans['free'], 'base' => 1.6, 'blocked' => 0.16],
        ];

        foreach ($profiles as $profile) {
            for ($hoursAgo = 23; $hoursAgo >= 0; $hoursAgo--) {
                $hourStart = $now->subHours($hoursAgo)->startOfHour();
                $weight = $curve[(int) $hourStart->format('G')];
                $jitter = 0.7 + (mt_rand(0, 60) / 100);
                $count = (int) round($profile['base'] * $weight * $jitter);

                for ($i = 0; $i < $count; $i++) {
                    $at = $hourStart->addSeconds(mt_rand(0, 3599));
                    if ($at->greaterThan($now)) {
                        $at = $now->subSeconds(mt_rand(0, 60));
                    }

                    $this->writeLog($profile, $plans, $at);
                }
            }
        }

        // An anonymous identity that suddenly floods the export and default groups.
        for ($i = 0; $i < 70; $i++) {
            $this->writeLog(
                ['type' => 'ip', 'id' => '203.0.113.24', 'key' => null, 'user' => null, 'plan' => $plans['free'], 'base' => 0, 'blocked' => 0.64],
                $plans,
                $now->subSeconds(mt_rand(0, 290)),
                forcedBlocked: $i < 44
            );
        }

        for ($i = 0; $i < 20; $i++) {
            $this->writeLog(
                ['type' => 'ip', 'id' => '203.0.113.24', 'key' => null, 'user' => null, 'plan' => $plans['free'], 'base' => 0, 'blocked' => 0.5],
                $plans,
                $now->subSeconds(mt_rand(310, 520)),
                forcedBlocked: $i < 9
            );
        }
    }

    /**
     * @param  array<string, mixed>  $profile
     * @param  array<string, Plan>  $plans
     */
    private function writeLog(array $profile, array $plans, CarbonImmutable $at, ?bool $forcedBlocked = null): void
    {
        $roll = mt_rand(0, 999) / 1000;
        $group = match (true) {
            $roll < 0.62 => 'default',
            $roll < 0.80 => 'search',
            $roll < 0.92 => 'write',
            default => 'export',
        };

        $blocked = $forcedBlocked ?? (mt_rand(0, 999) / 1000 < $profile['blocked']);
        $rule = $profile['plan']->limitFor($group);

        RequestLog::insert([
            'identity_type' => $profile['type'],
            'identity_id' => $profile['id'],
            'api_key_id' => $profile['key']?->id,
            'user_id' => $profile['user']?->id,
            'plan_id' => $profile['plan']->id,
            'group_key' => $group,
            'method' => $group === 'write' ? 'POST' : 'GET',
            'path' => match ($group) {
                'search' => '/api/v1/search',
                'write' => '/api/v1/documents',
                'export' => '/api/v1/reports/export',
                default => '/api/v1/documents',
            },
            'status_code' => $blocked ? 429 : 200,
            'rate_limit' => $rule['limit'],
            'rate_remaining' => $blocked ? 0 : mt_rand(0, $rule['limit']),
            'blocked' => $blocked,
            'ip' => $profile['type'] === 'ip' ? $profile['id'] : '10.0.0.'.mt_rand(2, 9),
            'created_at' => $at->toDateTimeString(),
        ]);
    }

    /**
     * Put a few identities mid-window so the drill-down shows live counters.
     *
     * @param  array<string, User>  $users
     * @param  array<string, ApiKey>  $keys
     * @param  array<string, Plan>  $plans
     */
    private function seedCurrentWindows(array $users, array $keys, array $plans): void
    {
        $limiter = app(RateLimitService::class);

        $attempts = [
            [Identity::apiKey($keys['free']->load('user')), $plans['free'], 'export', 2],
            [Identity::apiKey($keys['pro']->load('user')), $plans['pro'], 'default', 40],
            [Identity::apiKey($keys['enterprise']->load('user')), $plans['enterprise'], 'search', 12],
            [Identity::ip('203.0.113.24'), $plans['free'], 'default', 30],
        ];

        foreach ($attempts as [$identity, $plan, $group, $times]) {
            for ($i = 0; $i < $times; $i++) {
                $limiter->attempt($identity, $plan, $group);
            }
        }
    }
}
