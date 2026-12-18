#!/usr/bin/env bash
# End-to-end tests for the running Docker Compose stack (frontend -> PHP -> ML).
# Needs: bash, curl, jq.  Exits non-zero if any assertion fails.
#
#   FRONTEND_URL  Angular/nginx entry point   (default http://localhost:8080)
#   API_URL       PHP backend, direct          (default http://localhost:8000)
#   ORIGIN        allowed CORS origin          (default http://localhost:8080)
set -uo pipefail

FRONTEND_URL="${FRONTEND_URL:-http://localhost:8080}"
API_URL="${API_URL:-http://localhost:8000}"
ORIGIN="${ORIGIN:-http://localhost:8080}"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PAYLOAD_FILE="${PAYLOAD_FILE:-$SCRIPT_DIR/../../ml-service/test_payload.json}"

PASS=0
FAIL=0
STATUS=""
BODY=""
HEADERS=""

pass() { PASS=$((PASS + 1)); printf '  \033[32mPASS\033[0m %s\n' "$1"; }
fail() { FAIL=$((FAIL + 1)); printf '  \033[31mFAIL\033[0m %s\n' "$1"; [ -n "${2:-}" ] && printf '       %s\n' "$2"; }
section() { printf '\n\033[1m== %s\033[0m\n' "$1"; }

# request METHOD URL [JSON_BODY] [extra curl args...]  -> sets STATUS, BODY, HEADERS
request() {
  local method="$1" url="$2" data="${3:-}"
  shift 3 2>/dev/null || shift $#
  local hfile bfile
  hfile="$(mktemp)"; bfile="$(mktemp)"
  local args=(-sS -X "$method" -D "$hfile" -o "$bfile" -w '%{http_code}' --max-time 60 "$@")
  if [ -n "$data" ]; then
    args+=(-H 'Content-Type: application/json' --data "$data")
  fi
  STATUS="$(curl "${args[@]}" "$url" || echo 000)"
  BODY="$(cat "$bfile")"
  HEADERS="$(tr -d '\r' < "$hfile")"
  rm -f "$hfile" "$bfile"
}

expect_status() { # expected description
  if [ "$STATUS" = "$1" ]; then pass "$2 (HTTP $STATUS)"; else fail "$2" "expected HTTP $1, got $STATUS: ${BODY:0:300}"; fi
}

expect_jq() { # jq-filter description   (filter must evaluate to true)
  if printf '%s' "$BODY" | jq -e "$1" >/dev/null 2>&1; then pass "$2"; else fail "$2" "jq '$1' was false on: ${BODY:0:300}"; fi
}

expect_header() { # header-name expected-value description
  local actual
  actual="$(printf '%s\n' "$HEADERS" | grep -i "^$1:" | head -1 | cut -d' ' -f2-)"
  if [ "$actual" = "$2" ]; then pass "$3"; else fail "$3" "header $1 = '$actual', expected '$2'"; fi
}

echo "Frontend: $FRONTEND_URL   PHP API: $API_URL   Origin: $ORIGIN"

section "1. Services are up"
request GET "$FRONTEND_URL/"
expect_status 200 "Angular UI is served by nginx"
if grep -q '<app-root' <<<"$BODY"; then pass "index.html contains <app-root>"; else fail "index.html contains <app-root>"; fi

request GET "$API_URL/health"
expect_status 200 "PHP /health"
expect_jq '.service == "backend-php" and .status == "ok"' "PHP reports status ok"
expect_jq '.ml_service == "up" and .ml_features == 22' "PHP reaches ml-service over the Docker network (22 features)"

request GET "$FRONTEND_URL/api/health"
expect_status 200 "nginx /api proxy reaches PHP"

section "2. CORS"
request OPTIONS "$API_URL/predict" "" -H "Origin: $ORIGIN" -H 'Access-Control-Request-Method: POST' -H 'Access-Control-Request-Headers: content-type,authorization'
expect_status 204 "Preflight from allowed origin"
expect_header Access-Control-Allow-Origin "$ORIGIN" "Preflight echoes allowed origin"
request GET "$API_URL/records?limit=1" "" -H 'Origin: https://not-allowed.example'
if printf '%s\n' "$HEADERS" | grep -qi '^Access-Control-Allow-Origin:'; then
  fail "Disallowed origin gets no Access-Control-Allow-Origin"
else
  pass "Disallowed origin gets no Access-Control-Allow-Origin"
fi

section "3. User registration and login"
EMAIL="e2e.$(date +%s).$RANDOM@example.com"
PASSWORD="E2e-pass-123"
request POST "$FRONTEND_URL/api/auth/register" "{\"name\":\"E2E User\",\"email\":\"$EMAIL\",\"password\":\"$PASSWORD\"}"
expect_status 201 "Register new user"
expect_jq '.token | type == "string" and length == 64' "Register returns a bearer token"

request POST "$FRONTEND_URL/api/auth/register" "{\"name\":\"E2E User\",\"email\":\"$EMAIL\",\"password\":\"$PASSWORD\"}"
expect_status 409 "Duplicate registration is rejected"

request POST "$FRONTEND_URL/api/auth/login" "{\"email\":\"$EMAIL\",\"password\":\"wrong-password\"}"
expect_status 401 "Login with wrong password is rejected"

request POST "$FRONTEND_URL/api/auth/login" "{\"email\":\"$EMAIL\",\"password\":\"$PASSWORD\"}"
expect_status 200 "Login with correct password"
TOKEN="$(printf '%s' "$BODY" | jq -r '.token // empty')"
AUTH=(-H "Authorization: Bearer $TOKEN")

request GET "$FRONTEND_URL/api/auth/me" "" "${AUTH[@]}"
expect_status 200 "GET /auth/me with token"
expect_jq ".user.email == \"$EMAIL\"" "/auth/me returns the logged-in user"

section "4. Record catalog"
request GET "$FRONTEND_URL/api/records?limit=5"
expect_status 200 "List records"
expect_jq '.total == 200 and (.items | length) == 5' "Catalog has 200 records, page of 5"
RECORD_ID="$(printf '%s' "$BODY" | jq -r '.items[0].id // empty')"

request GET "$FRONTEND_URL/api/records/$RECORD_ID"
expect_status 200 "Record details for id $RECORD_ID"
expect_jq '(.features | length) == 22 and (.satisfaction | type) == "string"' "Details contain all 22 model features"

request GET "$FRONTEND_URL/api/records/999999999"
expect_status 404 "Unknown record returns 404"

section "5. Research inference through PHP -> ML service"
request POST "$FRONTEND_URL/api/predict" "$(cat "$PAYLOAD_FILE")"
expect_status 200 "Anonymous prediction from feature payload"
expect_jq '(.prediction == 0 or .prediction == 1) and (.probabilities | length) == 2' "Model returns class and probabilities"
expect_jq '.counterfactual.status | IN("found","found_combination","already_satisfied","no_change_found")' "Counterfactual explanation is present"
expect_jq '.prediction_id == null' "Anonymous prediction is not saved"

request POST "$FRONTEND_URL/api/predict" "{\"record_id\": $RECORD_ID}" "${AUTH[@]}"
expect_status 200 "Signed-in prediction for catalog record"
expect_jq '.prediction_id | type == "number"' "Result is saved and gets a prediction_id"
expect_jq "(.record_id == $RECORD_ID) and (.satisfied_probability >= 0 and .satisfied_probability <= 1)" "Saved result references the record"
PREDICTION_ID="$(printf '%s' "$BODY" | jq -r '.prediction_id // empty')"

request POST "$FRONTEND_URL/api/predict" "$(jq 'del(.Age)' "$PAYLOAD_FILE")"
expect_status 422 "PHP rejects payload with a missing feature"

request POST "$FRONTEND_URL/api/predict" "$(jq '.Age = 5' "$PAYLOAD_FILE")"
expect_status 400 "ML service validation error (age < 7) passes through PHP"

section "6. Result submission history"
request GET "$FRONTEND_URL/api/predictions" "" "${AUTH[@]}"
expect_status 200 "List my predictions"
expect_jq ".total >= 1 and .items[0].id == $PREDICTION_ID" "History contains the submitted prediction"

request GET "$FRONTEND_URL/api/predictions/$PREDICTION_ID" "" "${AUTH[@]}"
expect_status 200 "Prediction details"
expect_jq '(.input | length) == 22' "Stored prediction keeps its input features"

request GET "$FRONTEND_URL/api/predictions"
expect_status 401 "History requires authentication"

section "7. Research insights"
request GET "$FRONTEND_URL/api/insights"
expect_status 200 "Dataset-wide counterfactual insights"
expect_jq '(.groups | length) >= 1 and .model.accuracy > 0.9' "Insights include groups and model accuracy > 0.9"

section "8. Logout"
request POST "$FRONTEND_URL/api/auth/logout" "" "${AUTH[@]}"
expect_status 204 "Logout"
request GET "$FRONTEND_URL/api/auth/me" "" "${AUTH[@]}"
expect_status 401 "Token is revoked after logout"

printf '\n\033[1mResult: %d passed, %d failed\033[0m\n' "$PASS" "$FAIL"
[ "$FAIL" -eq 0 ]
