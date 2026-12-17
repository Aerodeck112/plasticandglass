#!/usr/bin/env bash
# End-to-end tests for the public forms (Playwright, Chromium).
# Uses its OWN SQLite database and its OWN `php artisan serve` port – never the dev database.
#   tests/e2e/forms/run.sh            (expects `npm run build` to have been run; pass BUILD=1 to build first)
# Needs a Playwright install: global (`NODE_PATH` is derived from `npm root -g`) or local.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)"
WORK="${E2E_WORKDIR:-${TMPDIR:-/tmp}/pg-forms-e2e}"
PORT="${E2E_PORT:-8419}"
export E2E_BASE_URL="http://127.0.0.1:${PORT}"
export E2E_DB="${WORK}/forms-e2e.sqlite"
export E2E_WORKDIR="${WORK}"
export E2E_SCREENS="${ROOT}/docs/internal/screens/forms"
export NODE_PATH="${NODE_PATH:-$(npm root -g)}"

mkdir -p "${WORK}" "${E2E_SCREENS}"
cd "${ROOT}"

if [ "${BUILD:-0}" = "1" ]; then npm run build; fi

rm -f "${E2E_DB}"
touch "${E2E_DB}"
DB_DATABASE="${E2E_DB}" php artisan migrate --seed --force >"${WORK}/migrate.log" 2>&1

DB_DATABASE="${E2E_DB}" APP_URL="${E2E_BASE_URL}" QUEUE_CONNECTION=sync MAIL_MAILER=log PLATFORM_ENFORCE_INSTALL=false \
    php artisan serve --host=127.0.0.1 --port="${PORT}" >"${WORK}/serve.log" 2>&1 &
SERVER_PID=$!
trap 'kill "${SERVER_PID}" 2>/dev/null || true' EXIT

for _ in $(seq 1 40); do
    if curl -fsS -o /dev/null "${E2E_BASE_URL}/cerere-oferta"; then break; fi
    sleep 0.5
done

playwright test --config "${ROOT}/tests/e2e/forms/playwright.config.cjs" "$@"
