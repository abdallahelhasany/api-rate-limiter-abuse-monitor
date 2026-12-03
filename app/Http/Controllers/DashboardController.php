<?php

namespace App\Http\Controllers;

use App\Models\AbuseFlag;
use App\Models\ApiKey;
use App\Models\Plan;
use App\Models\RequestLog;
use App\Models\User;
use App\Services\Abuse\AbuseMonitor;
use App\Services\RateLimiting\Identity;
use App\Services\RateLimiting\RateLimitService;
use App\Support\IdentityDirectory;
use App\Support\Sql;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private readonly IdentityDirectory $directory,
        private readonly RateLimitService $limiter,
        private readonly AbuseMonitor $abuse,
    ) {}

    public function index(): View
    {
        $now = CarbonImmutable::now();
        $from = $now->subHours(24);

        $totals = RequestLog::query()
            ->where('created_at', '>=', $from)
            ->selectRaw('count(*) as total, coalesce(sum(case when blocked = 1 then 1 else 0 end), 0) as blocked_count')
            ->first();

        $top = RequestLog::query()
            ->where('created_at', '>=', $from)
            ->selectRaw('identity_type, identity_id, count(*) as total, coalesce(sum(case when blocked = 1 then 1 else 0 end), 0) as blocked_count, max(created_at) as last_seen')
            ->groupBy('identity_type', 'identity_id')
            ->orderByDesc('total')
            ->limit(8)
            ->get();

        $labels = $this->directory->labels(
            $top->map(fn ($row) => $row->identity_type.':'.$row->identity_id)->all()
        );

        $groups = RequestLog::query()
            ->where('created_at', '>=', $from)
            ->selectRaw('group_key, count(*) as total, coalesce(sum(case when blocked = 1 then 1 else 0 end), 0) as blocked_count')
            ->groupBy('group_key')
            ->orderByDesc('total')
            ->get();

        $activeIdentities = RequestLog::query()
            ->where('created_at', '>=', $from)
            ->select('identity_type', 'identity_id')
            ->distinct()
            ->get()
            ->count();

        return view('dashboard.index', [
            'now' => $now,
            'from' => $from,
            'totalRequests' => (int) ($totals->total ?? 0),
            'blockedRequests' => (int) ($totals->blocked_count ?? 0),
            'activeIdentities' => $activeIdentities,
            'series' => $this->hourlySeries($from, $now),
            'top' => $top,
            'labels' => $labels,
            'groups' => $groups,
            'flags' => $this->abuse->recentFlags(6),
            'openFlagCount' => AbuseFlag::query()->whereNull('resolved_at')->count(),
        ]);
    }

    public function showIdentity(Request $request, string $type, string $id): View
    {
        abort_unless(in_array($type, ['user', 'key', 'ip'], true), 404);

        $this->authorizeIdentity($request->user(), $type, $id);

        $identity = new Identity($type, $id, $this->directory->label($type.':'.$id));
        $plan = $this->planFor($type, $id);

        $usage = [];
        foreach (array_keys(config('rate_limits.groups')) as $group) {
            $usage[$group] = $this->limiter->inspect($identity, $plan, $group);
        }

        $now = CarbonImmutable::now();
        $from = $now->subHours(24);

        $logs = RequestLog::query()
            ->where('identity_type', $type)
            ->where('identity_id', $id)
            ->orderByDesc('created_at')
            ->limit(40)
            ->get();

        $totals = RequestLog::query()
            ->where('identity_type', $type)
            ->where('identity_id', $id)
            ->where('created_at', '>=', $from)
            ->selectRaw('count(*) as total, coalesce(sum(case when blocked = 1 then 1 else 0 end), 0) as blocked_count')
            ->first();

        $flags = AbuseFlag::query()
            ->where('identity_type', $type)
            ->where('identity_id', $id)
            ->orderByDesc('detected_at')
            ->limit(10)
            ->get();

        return view('dashboard.identity', [
            'identity' => $identity,
            'plan' => $plan,
            'usage' => $usage,
            'logs' => $logs,
            'flags' => $flags,
            'series' => $this->hourlySeries($from, $now, $identity),
            'totalRequests' => (int) ($totals->total ?? 0),
            'blockedRequests' => (int) ($totals->blocked_count ?? 0),
        ]);
    }

    private function authorizeIdentity(User $user, string $type, string $id): void
    {
        if ($user->isAdmin()) {
            return;
        }

        if ($type === 'user' && (string) $user->getKey() === $id) {
            return;
        }

        if ($type === 'key' && ApiKey::query()->whereKey($id)->where('user_id', $user->id)->exists()) {
            return;
        }

        abort(403);
    }

    private function planFor(string $type, string $id): Plan
    {
        if ($type === 'key') {
            $apiKey = ApiKey::query()->with('user.plan')->find($id);
            if ($apiKey !== null) {
                return $apiKey->plan ?? $apiKey->user->rateLimitPlan();
            }
        }

        if ($type === 'user') {
            $user = User::query()->with('plan')->find($id);
            if ($user !== null) {
                return $user->rateLimitPlan();
            }
        }

        return Plan::query()->where('slug', config('rate_limits.anonymous_plan'))->first()
            ?? Plan::defaultPlan();
    }

    /**
     * @return array<int, array{label: string, total: int, blocked: int, at: CarbonImmutable}>
     */
    private function hourlySeries(CarbonImmutable $from, CarbonImmutable $now, ?Identity $identity = null): array
    {
        $query = RequestLog::query()->where('created_at', '>=', $from);

        if ($identity !== null) {
            $query->where('identity_type', $identity->type)->where('identity_id', $identity->id);
        }

        $rows = $query
            ->selectRaw(Sql::hourBucket('created_at').' as bucket, count(*) as total, coalesce(sum(case when blocked = 1 then 1 else 0 end), 0) as blocked_count')
            ->groupBy('bucket')
            ->get()
            ->keyBy('bucket');

        $series = [];

        for ($i = 23; $i >= 0; $i--) {
            $hour = $now->subHours($i)->startOfHour();
            $row = $rows->get($hour->format(Sql::hourBucketFormat()));

            $series[] = [
                'label' => $hour->format('H:i'),
                'total' => (int) ($row->total ?? 0),
                'blocked' => (int) ($row->blocked_count ?? 0),
                'at' => $hour,
            ];
        }

        return $series;
    }
}
