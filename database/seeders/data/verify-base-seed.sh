#!/usr/bin/env bash
# Loads base-seed.sql into a throwaway database right after a fresh migrate, runs the data checks
# (verify-base-seed.php), then logs in as founders over HTTP and opens their main pages.
# Removes the throwaway database and server afterwards. Nothing else is touched.
#
# Usage: database/seeders/data/verify-base-seed.sh [APP_CONTAINER]   (default kos-l10-test)
set -euo pipefail

APP=${1:-kos-l10-test}
NETWORK=kos-base_data-network
DB=kos-devseed-verify
PORT=8019
HERE=$(cd "$(dirname "$0")" && pwd)
ENV=(-e DB_CONNECTION=mysql -e DB_HOST="$DB" -e DB_PORT=3306 -e DB_DATABASE=kos_base_verify
     -e DB_USERNAME=root -e DB_PASSWORD=verify -e SESSION_DRIVER=file -e APP_URL="http://$APP:$PORT")

cleanup() {
    docker exec "$APP" sh -c "pkill -f 'artisan serve --host=0.0.0.0 --port=$PORT' || true" >/dev/null 2>&1 || true
    docker rm -f "$DB" >/dev/null 2>&1 || true
}
cleanup
docker run -d --name "$DB" --network "$NETWORK" -e MYSQL_ROOT_PASSWORD=verify -e MYSQL_DATABASE=kos_base_verify \
    mysql:8.4 --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci >/dev/null
trap cleanup EXIT
until docker exec "$DB" mysql -uroot -pverify -e 'SELECT 1' kos_base_verify >/dev/null 2>&1; do sleep 2; done

docker exec -w /app "${ENV[@]}" "$APP" php artisan migrate --force >/dev/null
docker exec -i "$DB" mysql -uroot -pverify --default-character-set=utf8mb4 kos_base_verify <"$HERE/base-seed.sql" 2>/dev/null
echo "loaded base-seed.sql after a fresh migrate"

docker exec -w /app "${ENV[@]}" "$APP" php database/seeders/data/verify-base-seed.php

# ---- log in as founders and open pages ---------------------------------------------------
docker exec -d -w /app "${ENV[@]}" "$APP" php artisan serve --host=0.0.0.0 --port=$PORT
sleep 3
docker run --rm --network "$NETWORK" -e BASE="http://$APP:$PORT" curlimages/curl:8.11.1 sh -c '
    fail=0
    page() { code=$(curl -s -o /dev/null -w "%{http_code}" -b /tmp/c "$BASE$1"); [ "$code" = "$2" ] && r=ok || { r=FAIL; fail=1; }; echo "$r    $3 $1 -> $code"; }
    login() {
        rm -f /tmp/c
        token=$(curl -s -c /tmp/c "$BASE/login" | sed -n "s/.*name=\"_token\" value=\"\([^\"]*\)\".*/\1/p" | head -1)
        code=$(curl -s -o /dev/null -w "%{http_code} %{redirect_url}" -b /tmp/c -c /tmp/c --data-urlencode "_token=$token" \
            --data-urlencode "email=$1" --data-urlencode "password=secret" "$BASE/login")
        case "$code" in 302*login*|200*) echo "FAIL  login $1 ($code)"; fail=1 ;; *) echo "ok    login $1" ;; esac
    }
    login jane.sagan@example.com;     page /dashboard 200 "board chair"; page /users 200 "board chair"; page /gatekeepers 200 "board chair"; page /teams 200 "board chair"; page /devinfo 200 "developer (not superuser)"
    login john.perry@example.com;     page /users 200 "superuser"; page /roles 200 "superuser"
    login manfred.trujillo@example.com; page /users 200 "bookkeeper"; page /gatekeepers/1/edit 302 "bookkeeper (sent away: no gatekeeper rights)"
    login jann.kranjic@example.com;   page /dashboard 200 "trainer"; page /gatekeepers/28/dashboard 200 "trainer"; page /users 403 "trainer"; page /devinfo 403 "trainer (no developer tools)"
    exit $fail
'
REHASH=$(docker exec "$DB" mysql -uroot -pverify -N -e "SELECT COUNT(*) FROM kos_base_verify.audits WHERE tags IS NULL" 2>/dev/null)
[ "$REHASH" = 0 ] && echo "ok    logging in wrote no audit entries (no password rehash)" || { echo "FAIL  $REHASH audit entries written at login"; exit 1; }
