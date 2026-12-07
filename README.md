# API Rate Limiter & Abuse Monitor

A Laravel 13 service that enforces per-plan, per-endpoint-group rate limits on API keys and users, answers over-limit calls with a correct `429` contract, and gives operators a dashboard for consumption and abuse.

![Traffic overview](docs/screenshots/01-overview.png)

## What it does

- **Limits per plan and per endpoint group.** A plan stores a limit and a window for each group (`default`, `search`, `write`, `export`), so a strict export budget never blocks document reads. Plans are editable from the dashboard; a plan that does not configure a group falls back to the configured default.
- **Identity-aware counting.** A request is bucketed by API key (default), or per owning user with `RATE_LIMIT_IDENTITY_SCOPE=user`, or by IP for anonymous traffic. Keys are resolved from `Authorization: Bearer` or `X-Api-Key`.
- **Atomic counters.** The increment and the read are one SQL statement (`INSERT ... ON CONFLICT ... DO UPDATE ... RETURNING hits` on SQLite/PostgreSQL, `LAST_INSERT_ID(hits + 1)` on MySQL/MariaDB), so concurrent requests serialise in the database instead of racing in PHP. See `app/Services/RateLimiting/DatabaseCounterStore.php`.
- **A precise 429 contract.** Every response carries `X-RateLimit-Limit`, `X-RateLimit-Remaining`, `X-RateLimit-Reset` (Unix timestamp), `X-RateLimit-Policy` and `X-RateLimit-Group`; a rejected request also carries `Retry-After` and a JSON body describing the group, limit, remaining, reset and retry delay.
- **Blocked attempts are counted.** Hammering a blocked endpoint keeps the bucket full rather than resetting it.
- **Abuse monitor.** Top consumers, hourly blocked traffic, per-identity drill-down with live window usage, and a detector that flags a sudden rate spike against the identity's own baseline, plus a blocked-burst rule. Flags have a cooldown so one incident produces one signal.
- **Hashed keys.** Keys are 40 random characters and stored as SHA-256 hashes; the plaintext is shown once at creation and never persisted.

## Screens

| | |
|---|---|
| ![Identity drill-down](docs/screenshots/02-identity-abuse.png) | ![API keys](docs/screenshots/03-keys.png) |
| Per-identity usage, flags and request log | Key management with hashed storage |
| ![Plan limits](docs/screenshots/04-plan-limits.png) | ![API reference](docs/screenshots/05-docs.png) |
| Per-plan limits per endpoint group | Public API reference |

## Quick start

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

Open <http://127.0.0.1:8000>. The login page lists the demo accounts (password `password`); in the local environment each one is a one-click sign-in link.

| Account | Role | Plan |
| --- | --- | --- |
| `admin@example.com` | admin | Enterprise |
| `ops@example.com` | member | Pro |
| `demo@example.com` | member | Free |

The seeder also creates three demo API keys, visible on the **API keys** page after signing in (set `SHOW_DEMO_KEYS=false` to hide them). Demo data includes 24 hours of traffic and one abusive anonymous identity so the dashboard is populated on first load.

## Try the API

```bash
KEY=rl_demo_free_9f4c2b7e1a6d4c8f0b3e5a7d2c9f1b4e6a8d0c2e   # free plan

curl -s -H "Authorization: Bearer $KEY" http://127.0.0.1:8000/api/v1/me
curl -s -H "Authorization: Bearer $KEY" http://127.0.0.1:8000/api/v1/documents
curl -s -H "Authorization: Bearer $KEY" "http://127.0.0.1:8000/api/v1/search?q=policy"

# Spend the free export budget (2 per minute) and watch the 429
for i in 1 2 3; do
  curl -s -o /dev/null -w "%{http_code}\n" -H "Authorization: Bearer $KEY" \
    http://127.0.0.1:8000/api/v1/reports/export
done
```

A rejected call looks like this:

```http
HTTP/1.1 429 Too Many Requests
X-RateLimit-Limit: 2
X-RateLimit-Remaining: 0
X-RateLimit-Reset: 1796287320
X-RateLimit-Group: export
Retry-After: 21

{
  "error": "rate_limit_exceeded",
  "message": "You have exceeded the 2 requests per 60 seconds allowed for the \"export\" group.",
  "group": "export",
  "limit": 2,
  "remaining": 0,
  "reset": 1796287320,
  "retry_after": 21
}
```

## Request pipeline

```
routes/api.php
  └── ResolveApiIdentity      key → user → IP; rejects invalid, revoked and expired keys with 401
        └── rate.group:<group>
              ├── RateLimitService::attempt   atomic hit + decision
              ├── 429 + Retry-After when the budget is spent
              ├── controller
              └── RequestRecorder             append-only request log for the dashboard
```

`RateLimitService` reads the plan's rule for the group, aligns the current time to a fixed window, records the hit, and returns a `RateLimitDecision` value object. `RequestRecorder` stores one row per attempt (`request_logs`) with identity, key, plan, group, status, limit and remaining.

### Counter storage

`rate_limit_counters` holds one row per `(identity_type, identity_id, group_key, window_start)` with a unique index on those four columns. `DatabaseCounterStore::hit()` performs a single atomic upsert and returns the new count, so two requests arriving in the same millisecond cannot both read the same value:

```sql
insert into rate_limit_counters (identity_type, identity_id, group_key, window_start, hits)
values (?, ?, ?, ?, 1)
on conflict (identity_type, identity_id, group_key, window_start)
do update set hits = rate_limit_counters.hits + 1
returning hits;
```

SQLite and PostgreSQL support that form directly. MySQL and MariaDB use `ON DUPLICATE KEY UPDATE hits = LAST_INSERT_ID(hits + 1)` and read the value back with `SELECT LAST_INSERT_ID()`; a fresh insert returns 1 explicitly. Migrations are MySQL-compatible (`json`, `char(64)`, composite unique index), so switching `DB_CONNECTION` is enough.

### Why fixed windows

A fixed window is cheap, needs one row per bucket, and is trivial to explain. Its known cost is the boundary burst: a client can spend a full budget at the end of one window and another at the start of the next. `CounterStore` is the seam for a sliding-window or token-bucket implementation if that matters more than simplicity; the HTTP contract and the dashboard would not change.

### Abuse detection

`App\Services\Abuse\AbuseMonitor` compares two ranges of `request_logs` for each identity:

- recent: requests in the last 5 minutes;
- baseline: requests in the 60 minutes before that, averaged per 5-minute window;
- spike: flagged when `recent >= max(25, baseline × 3, 4 × 3)`, severity `high` at twice the threshold;
- blocked burst: flagged when at least 5 requests and at least 50% of the recent window were rejected.

Each `(identity, type)` pair has a 15-minute cooldown, so a sustained incident produces one flag per window. `php artisan abuse:scan` evaluates every identity seen during the baseline window and is scheduled every minute in `routes/console.php`; blocked requests also trigger an immediate evaluation so a burst is visible without waiting for the scheduler.

## Data model

| Table | Purpose |
| --- | --- |
| `plans` | Name, slug, JSON limits per endpoint group, default flag |
| `users` | Adds `role` (`admin`/`member`) and `plan_id` |
| `api_keys` | Owner, optional plan override, name, display prefix, SHA-256 hash, last use, expiry, revocation |
| `rate_limit_counters` | One atomic counter row per identity, group and window |
| `request_logs` | Append-only record of every API attempt, blocked or not |
| `abuse_flags` | Spike and blocked-burst signals with observed value, baseline and metadata |
| `documents` | Small demo resource used by the API endpoints |

## Configuration

`config/rate_limits.php` defines the endpoint groups, the fallback rule, the anonymous plan, the identity scope and the abuse thresholds. Per-plan limits live in the database and are edited at **Plans** by an admin; the next request uses the new values immediately.

`config/demo.php` holds the seeded accounts, the demo keys and the local quick-login switch.

## Tests

```bash
php artisan test
```

49 tests cover: under and over the limit, header values, window reset, plan differences, per-group isolation, invalid/revoked/expired keys, hashed storage, user-scoped buckets, the anonymous IP fallback, counter atomicity, abuse spikes and blocked bursts, cooldowns, the scan command, dashboard access control, plan editing, key issuing and revocation, the demo endpoints, and both maintenance commands: which counters and logs survive a prune, that only resolved flags are deleted, and a reset scoped to one identity or one group.

A real concurrency check runs against the built-in server with eight workers:

```bash
php artisan migrate:fresh --seed
bash scripts/concurrency-check.sh 40
# group=search limit=10 parallel=40 allowed=10 blocked=30 other=0
# PASS: the limit held under 40 parallel requests
```

## Operations

```bash
php artisan abuse:scan                      # evaluate every active identity now
php artisan rate-limit:prune --days=30      # delete expired counters, old logs, resolved flags
php artisan rate-limit:reset key:1          # clear one identity (optionally --group=export)
php artisan schedule:run                    # abuse scan every minute, prune daily
```

## Security notes

- API keys are high-entropy random strings, so a fast one-way SHA-256 hash is the right storage choice (bcrypt is for low-entropy passwords). Plaintext is shown once and never stored.
- Invalid, revoked and expired keys get `401` before the limiter runs and consume no quota.
- The demo quick-login routes are registered only when `APP_ENV` is `local` or `testing` and can be switched off with `DEMO_QUICK_LOGIN=false`.
- Seeded demo keys are public by design; `SHOW_DEMO_KEYS=false` hides them from the UI.
- The dashboard is session-authenticated; members can only open their own identities and keys, plan administration is admin-only.

## Limitations and next steps

- Fixed windows allow the boundary burst described above; a sliding-window counter would smooth it.
- Counters live in the application database. At very high throughput the same `CounterStore` interface should be backed by Redis with an atomic Lua script.
- Dashboard aggregates query `request_logs` directly. Retention is handled by `rate-limit:prune`; at scale the hourly rollups would move to a summary table.
- The demo uses SQLite. MySQL compatibility is in the migrations and the counter store, but the suite runs on SQLite.

---

Abdallah Elhasany | عبدالله الحسني
