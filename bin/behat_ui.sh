#!/usr/bin/env bash
# Runs the browser suite of Behat headless against the schema clubhuesli_behat.
#
#   bin/behat_ui.sh [extra behat arguments]
#
# Starts headless Chromium (remote debugging, port 9222) and the PHP development
# server (port 8081, CLUBHUESLI_ENV=behat so that it uses `db_behat` from
# config/config.php), runs `behat --suite=ui` and stops both again.
set -euo pipefail

cd "$(dirname "$0")/.."

CHROME="${CHROME_BIN:-$(command -v chromium || command -v chromium-browser || command -v google-chrome || true)}"
[ -n "$CHROME" ] || { echo "No Chromium/Chrome found (set CHROME_BIN)" >&2; exit 1; }

PROFILE="$(mktemp -d)"
pids=()
cleanup() {
    for pid in "${pids[@]:-}"; do kill "$pid" 2>/dev/null || true; done
    rm -rf "$PROFILE"
}
trap cleanup EXIT

CLUBHUESLI_ENV=behat php -S localhost:8081 -t public bin/dev_router.php >/dev/null 2>&1 &
pids+=($!)

# Stand-in for CashCtrl (see tests/behat/fake_cashctrl.php); the behat environment never reaches the real one.
php -S localhost:8082 tests/behat/fake_cashctrl.php >/dev/null 2>&1 &
pids+=($!)

"$CHROME" --headless=new --no-sandbox --disable-gpu --disable-dev-shm-usage \
    --user-data-dir="$PROFILE" --remote-debugging-address=127.0.0.1 --remote-debugging-port=9222 \
    about:blank >/dev/null 2>&1 &
pids+=($!)

# wait until Chrome answers
for _ in $(seq 1 50); do
    curl -sf http://127.0.0.1:9222/json/version >/dev/null && break
    sleep 0.2
done
curl -sf http://127.0.0.1:9222/json/version >/dev/null || { echo "Chrome did not start" >&2; exit 1; }

vendor/bin/behat --suite=ui "$@"
