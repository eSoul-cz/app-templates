#!/usr/bin/env bash
# End-to-end test of the publisher of the `astro-cms` set (ADR-0010, slice 3): the real publisher image of a built
# `astro-cms-frontend`, a CMS behind real PHP-FPM that speaks the publisher contract (cms/index.php), the release script of
# the server, a project network and NGINX serving the release root. It publishes through the publisher API and checks what
# NGINX serves after each step: the build at start, a publish, publishes coalesced during a build, a failed build that
# leaves the site as it was, a publisher stopped mid-build that builds the publish again after its restart, and a rollback
# through the publisher that stays live until the next publish. The golden
# export has two languages, so the site is checked in both, with a page that falls back and a 404 page per language.
#
# Usage: e2e/astro-cms-publish/run.sh <built astro-cms-frontend directory>
#   php bin/templates build astro-cms-frontend --out=build/e2e
#   STATIC_SITE_RELEASE=<path>/static-site-release.sh e2e/astro-cms-publish/run.sh build/e2e/astro-cms-frontend
#
# STATIC_SITE_RELEASE is the release script of the Jenkins libraries (`deploy/resources/esoul/static-site-release.sh`), which
# the server installs in /usr/local/lib/esoul. Needs Docker and bash; nothing else runs on the host. E2E_KEEP=1 leaves the
# containers running for a look after the test.
#
# E2E_INCREMENTAL=1 runs the same steps with incremental builds (PUBLISHER_INCREMENTAL=1, ADR-0010 Decision 10): the
# publisher compares each incremental release with a forced build of the same content, and the test requires every
# comparison to find them identical, after a change of a page in the menu, of a page outside it, of the settings and of a
# shared block. It also keeps the export in a CMS_CACHE_DIR of its own, so the comparison reads it from there.
set -euo pipefail

here=$(cd "$(dirname "$0")" && pwd)
frontend=$(cd "${1:?usage: run.sh <built astro-cms-frontend directory>}" && pwd)
release_script=${STATIC_SITE_RELEASE:?set STATIC_SITE_RELEASE to static-site-release.sh of the Jenkins libraries}
[ -f "$release_script" ] || { echo "STATIC_SITE_RELEASE: $release_script does not exist" >&2; exit 2; }

PUBLISHER_TOKEN=e2e-publisher-token
COMMIT=0123456789abcdef0123456789abcdef01234567
NODE_IMAGE=${E2E_NODE_IMAGE:-node:26-trixie-slim}
PHP_IMAGE=${E2E_PHP_IMAGE:-php:8.5-fpm-alpine}
NGINX_IMAGE=${E2E_NGINX_IMAGE:-nginx:1.29-alpine}
CURL_IMAGE=${E2E_CURL_IMAGE:-curlimages/curl:8.17.0}

run=e2e-publish-$$-$RANDOM
image=$run-publisher
# Next to the frontend, not in /tmp: a CI agent shares its workspace path with the Docker host, not its /tmp.
work=$(dirname "$frontend")/$run
mkdir "$work"
state=$work/cms-state
media=$work/cms-public
lib=$work/lib

log() { printf '\n== %s\n' "$*"; }
fail() {
    printf '\nFAIL: %s\n' "$*" >&2
    exit 1
}

cleanup() {
    status=$?
    if [ "$status" -ne 0 ]; then
        echo "--- publisher log" >&2
        docker logs --tail 200 "$run-publisher" >&2 2>&1 || true
        echo "--- reports.log" >&2
        cat "$state/reports.log" >&2 2>/dev/null || true
    fi
    if [ "${E2E_KEEP:-}" = 1 ]; then
        echo "E2E_KEEP=1: containers $run-*, network $run and volumes $run-* are left running." >&2
        return
    fi
    docker rm -f "$run-cms" "$run-publisher" "$run-web" "$run-client" >/dev/null 2>&1 || true
    docker network rm "$run" >/dev/null 2>&1 || true
    docker volume rm "$run-site" "$run-cache" >/dev/null 2>&1 || true
    docker image rm "$image" >/dev/null 2>&1 || true
    rm -rf "$work" 2>/dev/null || true
}
trap cleanup EXIT

# --- the publisher image --------------------------------------------------------------------------------------------------

log "Building the publisher image of $frontend"
if [ ! -f "$frontend/pnpm-lock.yaml" ]; then
    # A project commits its lockfile; a freshly built template has none yet.
    docker run --rm -v "$frontend:/app" -w /app "$NODE_IMAGE" \
        sh -c "npm install --global --silent pnpm@\$(node -p 'require(\"./package.json\").packageManager.split(\"@\")[1]') && pnpm install --lockfile-only --silent"
fi
docker build -q -f "$frontend/publisher/Dockerfile" --build-arg GIT_COMMIT=$COMMIT -t "$image" "$frontend" >/dev/null

# --- the stack ------------------------------------------------------------------------------------------------------------

mkdir -p "$state" "$media" "$lib"
chmod 777 "$state" # PHP-FPM's user writes the reports
chmod 755 "$work" "$media" "$lib"
cp "$frontend/contract/content-export.golden.json" "$state/golden.json"
cp "$frontend/contract/pixel.png" "$media/43afcbd55d743fb5511a.png"
cp "$release_script" "$lib/static-site-release.sh"
chmod 644 "$state/golden.json" "$media/43afcbd55d743fb5511a.png" "$lib/static-site-release.sh"

docker network create "$run" >/dev/null
docker run -d --name "$run-cms" --network "$run" --network-alias cms \
    -v "$state:/e2e" -v "$here/cms/index.php:/var/www/public/index.php:ro" "$PHP_IMAGE" >/dev/null
docker run -d --name "$run-web" --network "$run" --network-alias web \
    -v "$run-site:/site:ro" -v "$media:/cms-public:ro" -v "$here/nginx.conf:/etc/nginx/conf.d/default.conf:ro" "$NGINX_IMAGE" >/dev/null
docker run -d --name "$run-client" --network "$run" --entrypoint sleep "$CURL_IMAGE" infinity >/dev/null

start_publisher() {
    # No --init: the publisher is process 1 and reaps the build's orphans itself (publisher/process.go).
    docker run -d --name "$run-publisher" --network "$run" --network-alias publisher-e2e --memory 1g --cpus 2 \
        -e PUBLISHER_INCREMENTAL="${E2E_INCREMENTAL:-}" -e PUBLISHER_COMPARE_INTERVAL=1s \
        ${E2E_INCREMENTAL:+-e CMS_CACHE_DIR=node_modules/.astro/cms-e2e} \
        -e PUBLISHER_TOKEN=$PUBLISHER_TOKEN -e CMS_API_TOKEN=e2e-export-token -e CMS_CALLBACK_TOKEN=e2e-callback-token \
        -e CMS_HOST=admin.e2e.test -e SITE_KEY=example -e SITE_URL=http://www.e2e.test -e PUBLIC_NOINDEX=false \
        -v "$run-site:/site" -v "$run-cache:/app/node_modules/.astro" \
        -v "$lib:/usr/local/lib/esoul:ro" -v "$media:/cms-public:ro" "$image" >/dev/null
}
start_publisher

# --- helpers --------------------------------------------------------------------------------------------------------------

# api METHOD PATH [BODY]: the publisher API with the CMS's token; sets $status and $body.
api() {
    local out
    out=$(docker exec "$run-client" curl -sS -X "$1" -H "Authorization: Bearer ${TOKEN-$PUBLISHER_TOKEN}" \
        -H 'Content-Type: application/json' ${3:+--data "$3"} -w '\n%{http_code}' "http://publisher-e2e:8787$2")
    status=${out##*$'\n'}
    body=${out%$'\n'*}
}

publish() {
    api POST /publishes "{\"publishId\":$1,\"trigger\":\"manual\"}"
    [ "$status" = 202 ] || fail "POST /publishes $1: $status $body"
}

page() { docker exec "$run-client" curl -sS -f "http://web$1"; }

live_release() { page /.well-known/release; }

reports() { cat "$state/reports.log" 2>/dev/null || true; }

# wait_until SECONDS DESCRIPTION COMMAND...
wait_until() {
    local limit=$1 what=$2
    shift 2
    local deadline=$((SECONDS + limit))
    until "$@" >/dev/null 2>&1; do
        [ "$SECONDS" -lt "$deadline" ] || fail "timed out after ${limit}s waiting for $what"
        sleep 0.2
    done
}

reported() { reports | grep -q "^$1 result=$2 "; }
reported_any() { reports | grep -q "^$1 result="; }
held() { [ -e "$state/export-waiting" ]; }
report_of() { reports | grep "^$1 " | tail -n 1; }
field() { sed -n "s/.* $1=\([^ ]*\).*/\1/p"; }
state_is() {
    api GET "/publishes/$1"
    [[ $body == *"\"state\":\"$2\""* ]]
}
about_says() { page /about/ | grep -q "$1"; }
publisher_log() { docker logs "$run-publisher" 2>&1; }
# logged PATTERN: the publisher logged a line matching the extended regex (no pipe into grep -q: pipefail and SIGPIPE).
logged() { grep -q -E "$1" <<<"$(publisher_log)"; }

# settle RELEASE: with incremental builds, wait for the publisher's comparison of RELEASE with a forced build (it runs when
# the publisher is idle), and require it to be identical.
verdict() { logged "incremental release (is identical|differs).*\"release\":\"$1\""; }
settle() {
    [ "${E2E_INCREMENTAL:-}" = 1 ] || return 0
    wait_until 300 "the comparison of $1 with a forced build" verdict "$1"
    logged "is identical to a forced build.*\"release\":\"$1\"" || fail "the incremental release $1 differs from a forced build"
    echo "incremental release $1 is identical to a forced build"
}

# --- 1. the build at start ------------------------------------------------------------------------------------------------

log "1. The publisher builds the site at start and the CMS records it"
wait_until 600 "the build at start" reported_any /cms-api/v1/publishes
start_report=$(report_of /cms-api/v1/publishes)
[[ $start_report == *"result=SUCCESS"* ]] || fail "the build at start failed: $start_report"
start_release=$(field release <<<"$start_report")
[[ $start_release =~ ^r[0-9]{14}-0123456$ ]] || fail "release id $start_release does not name the commit"
[[ $start_report == *"trigger=start"* ]] || fail "start record: $start_report"
[ "$(live_release)" = "$start_release" ] || fail "NGINX serves $(live_release), not $start_release"
about_says "About us" || fail "/about/ does not show the golden content"
page /_cms/43afcbd55d743fb5511a.png >/dev/null || fail "media are not served"
page /cs/ | grep -q '<html lang="cs"' || fail "/cs/ is not the Czech home page"
page /cs/thanks/ | grep -q '<link rel="canonical" href="http://www.e2e.test/thanks/"' || fail "/cs/thanks/ does not name its original as canonical"
missing=$(docker exec "$run-client" curl -sS -o /dev/null -w '%{http_code}' http://web/cs/neexistuje/)
[ "$missing" = 404 ] && docker exec "$run-client" curl -sS http://web/cs/neexistuje/ | grep -q 'Stránka nenalezena' || fail "/cs/ has no Czech 404 page"
echo "live: $start_release"
if [ "${E2E_INCREMENTAL:-}" = 1 ]; then
    logged '"kind":"start".*"force":true' || fail "the build at start was not forced"
fi

log "2. The API refuses another token and answers its health check without one"
TOKEN=wrong api POST /publishes '{"publishId":99}'
[ "$status" = 401 ] || fail "wrong token: $status"
TOKEN= api GET /healthz
[ "$status" = 200 ] || fail "healthz: $status"
[ "$(docker inspect -f '{{.State.Health.Status}}' "$run-publisher")" != unhealthy ] || fail "the image's health check fails"

log "2b. The build's user cannot read the publisher's tokens"
[ "$(docker exec "$run-publisher" cat /proc/1/comm)" = publisher ] || fail "the publisher is not process 1"
if docker exec -u node "$run-publisher" cat /proc/1/environ 2>/dev/null | tr '\0' '\n' | grep -q '^PUBLISHER_TOKEN='; then
    fail "a process of the build's user reads PUBLISHER_TOKEN in /proc/1/environ"
fi

log "2c. Astro's cache of a CMS image outlives the CMS touching the file"
# The CMS touches every media file it exports. Astro's cache of remote images (astro:assets) must keep the file anyway:
# a year of freshness, and a revalidation through the gateway that answers 304, or every image variant is encoded again.
astro_cache='
const { loadRemoteImage, revalidateRemoteImage } = await import("/app/node_modules/astro/dist/assets/build/remote.js");
const url = "http://127.0.0.1:8788/_cms/43afcbd55d743fb5511a.png";
const config = { domains: ["127.0.0.1"], remotePatterns: [] };
const [, step, etag, lastModified] = process.argv;
const result = step === "load" ? await loadRemoteImage(url, fetch, config) : await revalidateRemoteImage(url, { etag, lastModified }, fetch, config);
const days = Math.round((result.expires - Date.now()) / 86_400_000);
console.log([result.data === null ? "cached" : "fetched", days, result.etag ?? "", result.lastModified ?? ""].join("|"));
'
cached_image() { docker exec -u node "$run-publisher" node --input-type=module -e "$astro_cache" "$@"; }
IFS='|' read -r fetched days etag last_modified <<<"$(cached_image load)"
[ "$fetched" = fetched ] && [ "$days" -ge 365 ] || fail "Astro caches a CMS image for $days days, not a year"
sleep 1
touch "$media/43afcbd55d743fb5511a.png"
IFS='|' read -r fetched days _ _ <<<"$(cached_image revalidate "$etag" "$last_modified")"
[ "$fetched" = cached ] || fail "after the CMS touched it, Astro fetches the CMS image again (and would encode its variants again)"

# --- 3. a publish ---------------------------------------------------------------------------------------------------------

log "3. A publish of changed content is live when the CMS gets its result"
echo "About the publisher" >"$state/title-about"
started=$SECONDS
publish 1
wait_until 120 "publish 1" reported /cms-api/v1/publishes/1/status SUCCESS
echo "publish to result: about $((SECONDS - started)) s"
release1=$(report_of /cms-api/v1/publishes/1/status | field release)
[ "$(live_release)" = "$release1" ] || fail "NGINX serves $(live_release), not $release1"
about_says "About the publisher" || fail "/about/ does not show the published title"
[ "$(report_of /cms-api/v1/publishes/1/status | field hash)" != "$(field hash <<<"$start_report")" ] || fail "the content hash did not change"
state_is 1 success || fail "GET /publishes/1: $body"
[[ $body == *"\"release\":\"$release1\""* ]] || fail "GET /publishes/1 names no release: $body"
settle "$release1"

# --- 4. coalescing --------------------------------------------------------------------------------------------------------

log "4. Publishes that arrive during a build share the next build"
# The export of build 2 waits until publishes 3 and 4 are in, so they cannot catch that build.
touch "$state/export-hold"
echo "About version three" >"$state/title-about"
publish 2
wait_until 60 "build 2 to read the export" held
echo "About version four" >"$state/title-about"
publish 3
publish 4
rm "$state/export-hold"
for id in 2 3 4; do
    wait_until 120 "publish $id" reported "/cms-api/v1/publishes/$id/status" SUCCESS
done
release2=$(report_of /cms-api/v1/publishes/2/status | field release)
release3=$(report_of /cms-api/v1/publishes/3/status | field release)
release4=$(report_of /cms-api/v1/publishes/4/status | field release)
[ "$release3" = "$release4" ] && [ "$release2" != "$release3" ] || fail "releases $release2, $release3, $release4: 3 and 4 were not one build"
[ "$(live_release)" = "$release4" ] || fail "NGINX serves $(live_release), not $release4"
about_says "About version four" || fail "the latest content did not win"
settle "$release4"

# --- 5. a failed build ----------------------------------------------------------------------------------------------------

log "5. A failed build reports the failure and leaves the previous release live"
touch "$state/export-fails"
echo "About version five" >"$state/title-about"
publish 5
wait_until 120 "publish 5 to fail" reported /cms-api/v1/publishes/5/status FAILURE
grep '"/cms-api/v1/publishes/5/status"' "$state/reports.jsonl" | grep -q 'The previous release stays live' || fail "the failure message"
[ "$(live_release)" = "$release4" ] || fail "a failed build changed the live release"
about_says "About version four" || fail "a failed build changed the site"
state_is 5 failed || fail "GET /publishes/5: $body"
rm "$state/export-fails"

# --- 6. a restart during a build ------------------------------------------------------------------------------------------

log "6. A publisher stopped during a build builds the publish again after its restart"
# The export of build 6 waits until the publisher was restarted, so the restart always cuts the build off.
touch "$state/export-hold"
echo "About version six" >"$state/title-about"
publish 6
wait_until 60 "build 6 to read the export" held
docker restart -t 20 "$run-publisher" >/dev/null
rm "$state/export-hold"
wait_until 600 "publish 6 after the restart" reported /cms-api/v1/publishes/6/status SUCCESS
! reported /cms-api/v1/publishes/6/status FAILURE || fail "the interrupted build was reported as failed"
[ "$(reports | grep -c '^/cms-api/v1/publishes ')" = 1 ] || fail "the restart built twice (an extra build at start)"
[ "$(live_release)" = "$(report_of /cms-api/v1/publishes/6/status | field release)" ] || fail "NGINX does not serve the release of publish 6"
about_says "About version six" || fail "/about/ after the restart"

if [ "${E2E_INCREMENTAL:-}" = 1 ]; then
    log "7. Incremental builds stay identical to forced ones after a page outside the menu, the settings and a shared block change"
    echo "Terms of the site" >"$state/title-terms"
    publish 7
    wait_until 120 "publish 7" reported /cms-api/v1/publishes/7/status SUCCESS
    page /terms/ | grep -q "Terms of the site" || fail "/terms/ does not show its new title"
    settle "$(report_of /cms-api/v1/publishes/7/status | field release)"

    echo "Example Site Renamed" >"$state/site-name"
    publish 8
    wait_until 120 "publish 8" reported /cms-api/v1/publishes/8/status SUCCESS
    page /about/ | grep -q "Example Site Renamed" || fail "/about/ does not show the new site name"
    settle "$(report_of /cms-api/v1/publishes/8/status | field release)"

    # The shared block is inlined in `about` and, falling back to English, in `o-nas` with lang="en".
    echo "Write to us at hello@example.com." >"$state/shared-text"
    publish 9
    wait_until 120 "publish 9" reported /cms-api/v1/publishes/9/status SUCCESS
    page /about/ | grep -q "Write to us at hello@example.com." || fail "/about/ does not show the changed shared block"
    page /cs/o-nas/ | grep -Eq 'lang="en"><p[^>]*>Write to us at hello@example.com.' || fail "/cs/o-nas/ does not show the shared block in English"
    settle "$(report_of /cms-api/v1/publishes/9/status | field release)"
fi

log "8. A rollback through the publisher serves the previous release until the next publish"
before=$(live_release)
api POST /rollbacks
[ "$status" = 200 ] || fail "POST /rollbacks: $status $body"
rolled_back=$(sed -n 's/.*"current":"\([^"]*\)".*/\1/p' <<<"$body")
[[ $body == *"\"previous\":\"$before\""* ]] && [ -n "$rolled_back" ] && [ "$rolled_back" != "$before" ] ||
    fail "the rollback from $before: $body"
[ "$(live_release)" = "$rolled_back" ] || fail "NGINX serves $(live_release), not the rolled back $rolled_back"
api GET /release
[ "$status" = 200 ] && [[ $body == *"\"current\":\"$rolled_back\""* ]] || fail "GET /release after the rollback: $status $body"
api POST /rollbacks '{"to":"r20000101000000-0000000"}'
[ "$status" = 422 ] || fail "a rollback to an unknown release: $status $body"
# A rollback by a person on the server: the comparison (and the nightly build) find that the site serves another release
# than the publisher installed, and change nothing.
docker exec -e PUBLISHER_EXPECT_CURRENT="$before" -e PUBLISHER_COMPARE_HASH=sha256:x "$run-publisher" \
    sh scripts/publish-build.sh --compare >/dev/null && code=0 || code=$?
[ "$code" = 12 ] || fail "the comparison did not find the site rolled back (exit $code)"
# A restart of the same container (a crash, a reboot) keeps the rollback; a deploy (a new container) would end it.
docker restart -t 20 "$run-publisher" >/dev/null
wait_until 60 "the publisher to keep the rollback after its restart" logged 'a restart of the same container keeps it'
[ "$(live_release)" = "$rolled_back" ] || fail "a restart of the same image undid the rollback"
echo "About version ten" >"$state/title-about"
publish 10
wait_until 120 "publish 10" reported /cms-api/v1/publishes/10/status SUCCESS
[ "$(live_release)" = "$(report_of /cms-api/v1/publishes/10/status | field release)" ] || fail "NGINX does not serve the release of publish 10"
about_says "About version ten" || fail "/about/ after the publish that follows the rollback"
settle "$(report_of /cms-api/v1/publishes/10/status | field release)"

log "Idle publisher"
sleep 2
docker stats --no-stream --format 'memory {{.MemUsage}}, CPU {{.CPUPerc}}' "$run-publisher"
docker exec "$run-publisher" sh -c 'ls /site/releases' | tr '\n' ' '
echo
echo "PASS"
