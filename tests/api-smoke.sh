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
  local code='$r = json_decode(stream_get_contents(STDIN), true); exit(('"$3"') ? 0 : 1);'
  if printf '%s' "$2" | php -r "$code"; then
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

R=/php/api/records
list() { get "$R/list.php?entity=$1"; }
save() { post "$R/save.php" "$1"; }
id_of() { php -r 'echo json_decode($argv[1], true)["data"]["id"] ?? 0;' "$1"; }

TICKETS="$(list ticket)"
check 'tickets load with form' "$TICKETS" '$r["success"] && count($r["data"]) > 40 && isset($r["meta"]["fields"], $r["meta"]["options"]["Main Type"])'
check 'tenant isolation' "$TICKETS" '!in_array("RVS-0001", array_column($r["data"], "ref")) && count(array_unique(array_column($r["data"], "account_company_id"))) === 1'
check 'unknown creator is null' "$TICKETS" 'in_array(null, array_column($r["data"], "created_by_name"), true)'
check 'ticket validation' "$(save '{"entity":"ticket"}')" '!$r["success"] && isset($r["meta"]["errors"]["priority"], $r["meta"]["errors"]["description"])'
T=$(save '{"entity":"ticket","kind":"Ticket","main_type":"Vehicle","priority":"Standard","status":"Pending","description":"Smoke test ticket, safe to delete"}')
check 'ticket created' "$T" '$r["success"]'
check 'ticket edited' "$(save "{\"entity\":\"ticket\",\"id\":$(id_of "$T"),\"kind\":\"Ticket\",\"main_type\":\"Vehicle\",\"priority\":\"Urgent\",\"status\":\"Complete\",\"rating\":4,\"description\":\"Smoke test ticket, safe to delete\"}")" '$r["success"]'
check 'ticket deleted' "$(post $R/delete.php "{\"entity\":\"ticket\",\"id\":$(id_of "$T")}")" '$r["success"]'
check 'ticket summary' "$(get '/php/api/tickets/summary.php?scope=all')" '$r["success"] && $r["data"]["open"] > 0 && count($r["data"]["types"]) > 1'
check 'staff performance' "$(get /php/api/tickets/performance.php)" '$r["success"] && count($r["meta"]["kpi"]) === 4'

for e in ticketDropdown vehicleDropdown vehicleCompany financeCompany customer serviceType vehicle booking jobCard recharge supplier invoice project department costCentre; do
  check "list $e" "$(list $e)" '$r["success"] && count($r["data"]) > 0'
done
check 'unknown record type refused' "$(list nonsense)" '!$r["success"]'
check 'vehicle id must be unique' "$(save '{"entity":"vehicle","fleet_no":"FL-001"}')" 'isset($r["meta"]["errors"]["fleet_no"], $r["meta"]["errors"]["make"])'
check 'overlapping booking refused' "$(php -r '$b = json_decode($argv[1], true)["data"][0]; echo json_encode(["entity" => "booking", "id" => ""] + array_intersect_key($b, array_flip(["vehicle_id", "kind", "customer_id", "title", "start_date", "end_date"])));' "$(list booking)" | { read -r j; save "$j"; })" 'isset($r["meta"]["errors"]["start_date"])'
check 'vehicle summary matches list' "$(get /php/api/vehicles/summary.php)" '$r["data"]["total"] === 14'
for s in lease-summary hp-summary income-summary recharge-summary sub-company-summary finance-liability total-income-summary pl-summary; do
  check "report $s" "$(get "/php/api/vehicles/report.php?report=$s")" '$r["success"] && count($r["data"]) > 0'
done
check 'billing needs a selection' "$(post /php/api/recharges/billing.php '{"paid":1}')" '!$r["success"]'

PO="$(get /php/api/po/list.php)"
check 'purchase orders' "$PO" 'count($r["data"]) > 30 && $r["meta"]["can_create"]'
check 'po summary' "$(get /php/api/po/summary.php)" 'count($r["data"]["fy_chart"]) === 12 && isset($r["data"]["payments"]["Bank"])'
check 'po needs lines' "$(post /php/api/po/save.php '{"submit":true}')" 'isset($r["meta"]["errors"]["lines"], $r["meta"]["errors"]["supplier_id"])'
NEW=$(php -r '$o = json_decode($argv[1], true)["meta"]["options"]; $f = fn ($k) => $o[$k][0]["value"]; echo json_encode(["po_date" => date("Y-m-d"), "supplier_id" => $f("suppliers"), "project_id" => $f("projects"), "department_id" => $f("departments"), "cost_centre_id" => $f("costCentres"), "submit" => true, "lines" => [["description" => "Smoke test", "quantity" => 2, "unit_price" => 10.5]]]);' "$PO")
P=$(post /php/api/po/save.php "$NEW")
check 'po created' "$P" '$r["success"]'
check 'po total worked out by server' "$(get "/php/api/po/get.php?id=$(id_of "$P")")" '$r["data"]["total"] == 21 && $r["data"]["status"] === "Awaiting approval"'
check 'po rejected' "$(post /php/api/po/decide.php "{\"id\":$(id_of "$P"),\"action\":\"reject\"}")" '$r["success"]'
check 'po deleted' "$(post /php/api/po/delete.php "{\"id\":$(id_of "$P")}")" '$r["success"]'
check 'budgets' "$(get /php/api/budgets/list.php)" '$r["success"] && count($r["data"]) > 0 && $r["meta"]["can_set"]'
check 'supplier email validation' "$(save '{"entity":"supplier","name":"Test Co","email":"Ram"}')" 'isset($r["meta"]["errors"]["email"])'
check 'staff list' "$(get /php/api/users/list.php)" 'count($r["data"]) === 4 && !isset($r["data"][0]["password_hash"])'
check 'cannot drop own admin' "$(post /php/api/users/save.php "{\"id\":$(php -r 'echo json_decode($argv[1], true)["data"]["user"]["id"];' "$LOGIN"),\"first_name\":\"Jordan\",\"last_name\":\"Day\",\"email\":\"jordan.day@northwind.test\",\"role\":\"staff\",\"team\":\"IT\",\"active\":1}")" 'isset($r["meta"]["errors"]["role"])'
check 'wrong current password refused' "$(post /php/api/account/password.php '{"current":"no","next":"abcdefg1","confirm":"abcdefg1"}')" 'isset($r["meta"]["errors"]["current"])'
check 'company profile' "$(get /php/api/account/company.php)" '$r["success"] && $r["meta"]["can_edit"]'
check 'csrf required' "$(curl -s -b "$JAR" -H 'Content-Type: application/json' -d '{"entity":"supplier"}' "$BASE$R/save.php")" '$r["success"] === false'

# A member of staff without Supplier PO access, then another company.
PW=$(sed -n "s/.*DEMO_PASSWORD = '\([^']*\)'.*/\1/p" "$(dirname "$0")/../database/seed.php")
login() { local l; l=$(post /php/api/auth/login.php "{\"email\":\"$1\",\"password\":\"$PW\"}"); CSRF=$(php -r 'echo json_decode($argv[1], true)["data"]["csrf"] ?? "";' "$l"); }
login lena.brooks@northwind.test
check 'no PO access: list refused' "$(get /php/api/po/list.php)" '!$r["success"]'
check 'no PO access: records refused' "$(list supplier)" '!$r["success"]'
check 'staff cannot manage users' "$(get /php/api/users/list.php)" '!$r["success"]'
check 'staff cannot edit company' "$(post /php/api/account/company.php '{"name":"X"}')" '!$r["success"]'
login alex.morgan@bluebird.test
check 'other company cannot open the order' "$(get '/php/api/po/get.php?id=1')" '!$r["success"]'
check 'other company sees only its tickets' "$(list ticket)" '$r["success"] && count($r["data"]) < 5'

exit $fail
