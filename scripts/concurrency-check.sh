#!/usr/bin/env bash
#
# Fires N parallel requests at one rate-limited endpoint and asserts that
# exactly the plan limit is accepted, no more.
#
# Usage: bash scripts/concurrency-check.sh [requests]
# Requires a seeded SQLite database (php artisan migrate:fresh --seed).

set -euo pipefail

cd "$(dirname "$0")/.."

PHP_BIN="${PHP:-php}"
PORT="${PORT:-8081}"
REQUESTS="${1:-40}"
GROUP="${GROUP:-search}"
IDENTITY="${IDENTITY:-key:1}"
KEY="${KEY:-rl_demo_free_9f4c2b7e1a6d4c8f0b3e5a7d2c9f1b4e6a8d0c2e}"
BASE="http://127.0.0.1:${PORT}"

"$PHP_BIN" artisan rate-limit:reset "$IDENTITY" --group="$GROUP" >/dev/null

APP_URL="$BASE" PHP_CLI_SERVER_WORKERS=8 "$PHP_BIN" -S "127.0.0.1:${PORT}" -t public >/tmp/rate-limiter-server.log 2>&1 &
SERVER_PID=$!
trap 'kill "$SERVER_PID" 2>/dev/null || true' EXIT

for _ in $(seq 1 50); do
  if curl -sf "$BASE/up" >/dev/null 2>&1; then break; fi
  sleep 0.1
done

LIMIT=$(curl -s -H "Authorization: Bearer $KEY" "$BASE/api/v1/me" \
  | "$PHP_BIN" -r '$d = json_decode(stream_get_contents(STDIN), true); echo $d["limits"]["'"$GROUP"'"]["limit"] ?? 0;')

if [ -z "$LIMIT" ] || [ "$LIMIT" -le 0 ]; then
  echo "Could not read the $GROUP limit from /api/v1/me" >&2
  exit 1
fi

RESULTS=$(mktemp)
seq "$REQUESTS" | xargs -P "$REQUESTS" -I{} \
  curl -s -o /dev/null -w "%{http_code}\n" \
    -H "Authorization: Bearer $KEY" \
    "$BASE/api/v1/search?q=policy" > "$RESULTS"

ALLOWED=$(grep -c '^200$' "$RESULTS" || true)
BLOCKED=$(grep -c '^429$' "$RESULTS" || true)
OTHER=$(grep -vc -e '^200$' -e '^429$' "$RESULTS" || true)

echo "group=$GROUP limit=$LIMIT parallel=$REQUESTS allowed=$ALLOWED blocked=$BLOCKED other=$OTHER"

rm -f "$RESULTS"

if [ "$ALLOWED" -ne "$LIMIT" ]; then
  echo "FAIL: $ALLOWED requests were allowed, expected exactly $LIMIT" >&2
  exit 1
fi

if [ "$OTHER" -ne 0 ]; then
  echo "FAIL: $OTHER requests returned an unexpected status" >&2
  exit 1
fi

echo "PASS: the limit held under $REQUESTS parallel requests"
