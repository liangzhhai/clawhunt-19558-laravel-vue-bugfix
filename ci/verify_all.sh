#!/usr/bin/env bash
# Produces the raw, unedited logs in reports/.
set -u
cd "$(dirname "$0")/.."
mkdir -p reports
export P19558_BASE="${P19558_BASE:-http://127.0.0.1:8765}"
export P19558_DB="${P19558_DB:-/tmp/p19558_state.json}"
SVC=workspace/app/Services/ClaimService.php
BOARD=workspace/resources/js/ClaimBoard.vue

start_server() {
  if [ -f /tmp/p19558_server.pid ]; then stop_server; fi
  PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8765 -t workspace/public workspace/public/index.php \
    > /tmp/p19558_server.log 2>&1 &
  echo $! > /tmp/p19558_server.pid
  for i in $(seq 1 40); do
    curl -s "$P19558_BASE/api/health" > /dev/null && break
    sleep 0.3
  done
  curl -s -X POST "$P19558_BASE/api/reset" > /dev/null
}
stop_server() {
  kill "$(cat /tmp/p19558_server.pid)" 2>/dev/null || true
  sleep 0.3
}
run() { node verifier/run.js >> "$1" 2>&1; echo "exit=$?" >> "$1"; }

{
  echo "=== ENVIRONMENT ==="
  echo "runner = ${RUNNER_OS:-local-shell}"
  echo "github_actions = ${GITHUB_ACTIONS:-false}"
  echo "date = $(date -u +%Y-%m-%dT%H:%M:%SZ)"
  php -v | head -3
  node -v
  npm -v
  node -p "process.versions" | head -20
} > reports/ci_environment.log 2>&1

start_server

echo "=== REPRO BEFORE (initial defective workspace) ===" > reports/repro_before.log
run reports/repro_before.log

node reference/apply.js > reports/apply.log 2>&1
cp reference/ClaimBoard.vue "$BOARD"
start_server

echo "=== VERIFY AFTER (reference applied) ===" > reports/verify_after.log
run reports/verify_after.log

{
  echo "=== SERVER SMOKE (reference applied) ==="
  curl -s -X POST "$P19558_BASE/api/reset" > /dev/null
  echo "GET /api/tasks"; curl -s "$P19558_BASE/api/tasks"
  echo; echo "POST /api/tasks/1/claim"
  OUT=$(curl -s -X POST "$P19558_BASE/api/tasks/1/claim" \
    -H 'Content-Type: application/json' -d '{"agent_id":"smoke","request_id":"smoke-1"}')
  echo "$OUT"
  echo; echo "GET /api/tasks?status=assigned"; curl -s "$P19558_BASE/api/tasks?status=assigned"
  echo
  if echo "$OUT" | grep -q '"ok":true'; then echo "SMOKE RESULT ok=true"; else echo "SMOKE RESULT unexpected"; fi
} > reports/server_smoke.log 2>&1
echo "exit=$?" >> reports/server_smoke.log

echo "=== VARIANTS / SECOND IMPLEMENTATION ===" > reports/mutant_check.log
for v in M1 M2 M3 V2; do
  cp "reference/variants/$v.php" "$SVC"
  start_server
  echo "--- $v ---" >> reports/mutant_check.log
  run reports/mutant_check.log
done
cp reference/ClaimService.php "$SVC"
start_server
echo "--- RESTORED REFERENCE ---" >> reports/mutant_check.log
run reports/mutant_check.log

stop_server
echo "done"
