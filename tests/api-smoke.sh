#!/usr/bin/env bash
# Smoke test for the JSON API. Start the server first (npm run dev), then:
#   bash tests/api-smoke.sh [base-url]
# Uses the demo account created by database/seed.php.
set -euo pipefail

BASE="${1:-http://127.0.0.1:8080}"
JAR="$(mktemp)"
trap 'rm -f "$JAR"' EXIT
fail=0

# The page embeds the CSRF token for the session.
CSRF=$(curl -s -c "$JAR" -b "$JAR" "$BASE/" | sed -n 's/.*name="csrf-token" content="\([a-f0-9]*\)".*/\1/p')
[ -n "$CSRF" ] || { echo "no csrf token"; exit 1; }

post() { curl -s -b "$JAR" -c "$JAR" -H "X-CSRF-Token: $CSRF" -H 'Content-Type: application/json' -d "$2" "$BASE$1"; }
get() { curl -s -b "$JAR" -c "$JAR" "$BASE$1"; }
check() { # name, json, php-expression over $r (decoded array)
  local code='$r = json_decode($argv[1], true); exit(('"$3"') ? 0 : 1);'
  if php -r "$code" "$2"; then
    echo "ok   $1"
  else
    echo "FAIL $1: ${2:0:300}"; fail=1
  fi
}

check 'me requires sign-in' "$(get /php/api/auth/me.php)" '$r["success"] === false'
check 'login rejects bad password' "$(post /php/api/auth/login.php '{"email":"jordan.day@northwind.test","password":"wrong"}')" '$r["success"] === false'
LOGIN=$(post /php/api/auth/login.php '{"email":"jordan.day@northwind.test","password":"fleetdemo-2026"}')
check 'login' "$LOGIN" '$r["success"] && $r["data"]["user"]["name"] === "Jordan Day"'
CSRF=$(php -r 'echo json_decode($argv[1], true)["data"]["csrf"];' "$LOGIN")

check 'tickets open + counts' "$(get '/php/api/tickets/list.php?scope=open')" '$r["success"] && $r["meta"]["counts"]["open"] === count($r["data"])'
check 'tenant isolation' "$(get '/php/api/tickets/list.php?scope=open')" '!in_array("RVS-0001", array_column($r["data"], "ref"))'
check 'unknown creator is null' "$(get '/php/api/tickets/list.php?scope=open')" 'in_array(null, array_column($r["data"], "created_by_name"), true)'
check 'ticket summary' "$(get /php/api/tickets/summary.php)" '$r["success"] && $r["data"]["open"] > 0'
check 'ticket validation' "$(post /php/api/tickets/create.php '{}')" '$r["success"] === false && isset($r["meta"]["errors"]["priority"])'
check 'vehicles current' "$(get '/php/api/vehicles/list.php?fleet_status=Current')" '$r["meta"]["counts"]["Current"] === count($r["data"])'
check 'vehicle rows are all vehicles' "$(get '/php/api/vehicles/list.php?fleet_status=Current')" 'count(array_filter(array_column($r["data"], "fleet_no"))) === 12'
check 'vehicle summary matches list' "$(get /php/api/vehicles/summary.php)" '$r["data"]["current"] === 12'
check 'po active excludes drafts' "$(get /php/api/po/list.php)" '!in_array("Draft", array_column($r["data"], "status")) && $r["meta"]["totals"]["total"] == 17647.62'
check 'po summary flags no budget' "$(get /php/api/po/summary.php)" 'in_array("no_budget", array_column($r["data"]["budgets"], "state"))'
check 'supplier email validation' "$(post /php/api/suppliers/create.php '{"name":"Test Co","email":"Ram"}')" '$r["success"] === false && isset($r["meta"]["errors"]["email"])'
check 'csrf required' "$(curl -s -b "$JAR" -H 'Content-Type: application/json' -d '{}' "$BASE/php/api/suppliers/create.php")" '$r["success"] === false'

exit $fail
