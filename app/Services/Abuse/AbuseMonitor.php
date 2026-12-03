<?php

namespace App\Services\Abuse;

use App\Models\AbuseFlag;
use App\Models\RequestLog;
use App\Services\RateLimiting\Identity;
use App\Support\IdentityDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Detects identities whose traffic suddenly leaves their own normal range.
 *
 * Baseline: the average number of requests per detection window over the
 * preceding hour. A flag is raised when the current window clears the
 * multiplier, the configured floor and the absolute minimum, or when most of
 * a window's requests were rejected by the limiter.
 */
class AbuseMonitor
{
    /**
     * @return array<int, AbuseFlag> flags raised by this evaluation (0-2)
     */
    public function evaluate(Identity $identity, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $config = config('rate_limits.abuse');
        $windowMinutes = (int) $config['window_minutes'];

        $recentFrom = $now->subMinutes($windowMinutes);
        $baselineFrom = $now->subMinutes($windowMinutes + (int) $config['baseline_minutes']);
        $baselineTo = $recentFrom;

        $recent = $this->counts($identity, $recentFrom, $now);
        $baseline = $this->counts($identity, $baselineFrom, $baselineTo);

        $buckets = max(1, (int) $config['baseline_minutes'] / $windowMinutes);
        $baselinePerWindow = round($baseline['total'] / $buckets, 2);

        $threshold = max(
            (float) $config['min_requests'],
            $baselinePerWindow * (float) $config['spike_multiplier'],
            (float) $config['baseline_floor'] * (float) $config['spike_multiplier'],
        );

        $flags = [];

        if ($recent['total'] >= $threshold && $recent['total'] > 0) {
            $flag = $this->raise(
                $identity,
                'spike',
                $recent['total'] >= $threshold * 2 ? 'high' : 'medium',
                sprintf(
                    'Request rate spiked to %d requests in %d minutes against a baseline of %.1f per window (threshold %d).',
                    $recent['total'], $windowMinutes, $baselinePerWindow, (int) $threshold
                ),
                $recent['total'],
                $baselinePerWindow,
                [
                    'recent_requests' => $recent['total'],
                    'blocked' => $recent['blocked'],
                    'threshold' => $threshold,
                    'baseline_per_window' => $baselinePerWindow,
                    'window_minutes' => $windowMinutes,
                ],
                $now
            );

            if ($flag !== null) {
                $flags[] = $flag;
            }
        }

        $ratio = $recent['total'] > 0 ? $recent['blocked'] / $recent['total'] : 0.0;

        if ($recent['blocked'] >= (int) $config['blocked_min'] && $ratio >= (float) $config['blocked_ratio']) {
            $flag = $this->raise(
                $identity,
                'blocked_burst',
                $ratio >= 0.8 ? 'high' : 'medium',
                sprintf(
                    '%d of %d requests in %d minutes were rejected by the rate limiter (%d%%).',
                    $recent['blocked'], $recent['total'], $windowMinutes, (int) round($ratio * 100)
                ),
                $recent['blocked'],
                $baselinePerWindow,
                [
                    'recent_requests' => $recent['total'],
                    'blocked' => $recent['blocked'],
                    'blocked_ratio' => round($ratio, 3),
                    'window_minutes' => $windowMinutes,
                ],
                $now
            );

            if ($flag !== null) {
                $flags[] = $flag;
            }
        }

        return $flags;
    }

    /**
     * Evaluate every identity seen during the baseline window.
     *
     * @return int number of flags raised
     */
    public function scan(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $config = config('rate_limits.abuse');
        $lookback = $now->subMinutes((int) $config['window_minutes'] + (int) $config['baseline_minutes']);

        $identities = RequestLog::query()
            ->where('created_at', '>=', $lookback)
            ->select('identity_type', 'identity_id')
            ->distinct()
            ->get();

        $raised = 0;

        foreach ($identities as $row) {
            $identity = new Identity($row->identity_type, $row->identity_id, $row->identity_id);

            $raised += count($this->evaluate($identity, $now));
        }

        return $raised;
    }

    /**
     * @return array{total: int, blocked: int}
     */
    private function counts(Identity $identity, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $row = RequestLog::query()
            ->where('identity_type', $identity->type)
            ->where('identity_id', $identity->id)
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('count(*) as total, coalesce(sum(case when blocked = 1 then 1 else 0 end), 0) as blocked_count')
            ->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'blocked' => (int) ($row->blocked_count ?? 0),
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function raise(
        Identity $identity,
        string $type,
        string $severity,
        string $message,
        int $observed,
        float $baseline,
        array $metadata,
        CarbonImmutable $now,
    ): ?AbuseFlag {
        $cooldown = $now->subMinutes((int) config('rate_limits.abuse.cooldown_minutes'));

        $recent = AbuseFlag::query()
            ->where('identity_type', $identity->type)
            ->where('identity_id', $identity->id)
            ->where('type', $type)
            ->whereNull('resolved_at')
            ->where('detected_at', '>=', $cooldown)
            ->exists();

        if ($recent) {
            return null;
        }

        return AbuseFlag::create([
            'identity_type' => $identity->type,
            'identity_id' => $identity->id,
            'type' => $type,
            'severity' => $severity,
            'message' => $message,
            'observed' => $observed,
            'baseline' => $baseline,
            'metadata' => $metadata,
            'detected_at' => $now,
        ]);
    }

    /**
     * Unresolved flags with their identity labels, newest first.
     *
     * @return Collection<int, array{flag: AbuseFlag, label: string}>
     */
    public function recentFlags(int $limit = 10): Collection
    {
        $flags = AbuseFlag::query()
            ->whereNull('resolved_at')
            ->orderByDesc('detected_at')
            ->limit($limit)
            ->get();

        $labels = app(IdentityDirectory::class)->labels($flags->map(
            fn (AbuseFlag $flag) => $flag->identity_type.':'.$flag->identity_id
        )->all());

        return $flags->map(fn (AbuseFlag $flag) => [
            'flag' => $flag,
            'label' => $labels[$flag->identity_type.':'.$flag->identity_id] ?? $flag->identity_id,
        ]);
    }
}
