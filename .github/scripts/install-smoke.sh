#!/usr/bin/env bash
# Install HashtagCMS into a fresh Laravel app on the database in DB_CONNECTION, then check that the
# site, the API and the admin answer. CI runs it once per database (SQLite, MySQL, MariaDB, PostgreSQL).
# Run it from the Laravel app's folder, with DB_* set in its .env.
set -euo pipefail

PORT="${PORT:-8000}"
BASE="http://127.0.0.1:${PORT}"
EMAIL="ci-admin@example.com"
PASSWORD="Ci-Secret-123!"

php artisan cms:install --no-interaction --admin-email="$EMAIL" --admin-password="$PASSWORD" \
  --site-name="CI Site" --site-domain="$BASE"

php artisan serve --host=127.0.0.1 --port="$PORT" > storage/logs/serve.log 2>&1 &
SERVER=$!
trap 'kill $SERVER 2>/dev/null || true' EXIT
for _ in $(seq 1 30); do curl -s -o /dev/null "$BASE" && break; sleep 1; done

fail=0
check() { # check <expected status> <path> [text the page must contain]
  local body status
  body=$(mktemp)
  status=$(curl -s -o "$body" -w '%{http_code}' "$BASE$2")
  if [ "$status" != "$1" ]; then
    echo "FAIL $2: HTTP $status (expected $1)"; head -c 600 "$body"; echo; fail=1
  elif [ -n "${3:-}" ] && ! grep -q "$3" "$body"; then
    echo "FAIL $2: page does not contain '$3'"; fail=1
  else
    echo "ok   $2 ($status)"
  fi
  rm -f "$body"
}

check 200 "/"
check 200 "/api/hashtagcms/public/configs/v1/site-configs?site=$(php artisan tinker --execute='echo \HashtagCms\Models\Site::first()->context;' | tail -n1)" '"site"'
check 200 "/login"
check 302 "/admin"
check 404 "/this-page-does-not-exist-$RANDOM"

# Log in as the admin and open the dashboard.
jar=$(mktemp)
token=$(curl -s -c "$jar" "$BASE/login" | grep -o 'name="_token" value="[^"]*"' | head -n1 | sed 's/.*value="//;s/"$//' || true)
status=$(curl -s -b "$jar" -c "$jar" -o /dev/null -w '%{http_code}' \
  --data-urlencode "_token=$token" --data-urlencode "email=$EMAIL" --data-urlencode "password=$PASSWORD" "$BASE/login")
dash=$(curl -s -b "$jar" -o /dev/null -w '%{http_code}' "$BASE/admin/dashboard")
if [ "$dash" = "200" ]; then echo "ok   admin login + /admin/dashboard"; else echo "FAIL admin login (POST $status, dashboard $dash)"; fail=1; fi

# Open the list page of every admin module as that admin: this runs each module's queries on this database.
modules=$(php artisan tinker --execute='echo \HashtagCms\Models\CmsModule::query()->pluck("controller_name")->filter()->unique()->implode(" ");' | tail -n1)
for m in $modules; do
  read -r s url < <(curl -s -L -b "$jar" -o /dev/null -w '%{http_code} %{url_effective}\n' "$BASE/admin/$m")
  if [ "$s" = "200" ] && [[ "$url" != */login* ]]; then echo "ok   /admin/$m"; else echo "FAIL /admin/$m: HTTP $s at $url"; fail=1; fi
done

if grep -qiE '(SQLSTATE|ERROR)' storage/logs/laravel.log 2>/dev/null; then
  echo "Errors in storage/logs/laravel.log:"; grep -iE 'SQLSTATE|ERROR' storage/logs/laravel.log | head -20; fail=1
fi
exit $fail
