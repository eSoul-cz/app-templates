#!/bin/sh
# One publish build (ADR-0010, Decision 2), started by the publisher (publisher/) with the release id as its only argument.
# It builds the site from the CMS export (CMS_API_URL is the publisher's gateway), verifies it and installs it as a new
# release with the same script and layout as `deployStaticSite` and the Komodo hook. A failed step leaves `current` as it
# is; the publisher kills the whole process group after PUBLISHER_BUILD_TIMEOUT.
#
# With PUBLISHER_INCREMENTAL=1 Astro reuses the pages whose cache key did not change (Decision 10); PUBLISHER_FORCE=1 (the
# build at start and the nightly one) renders everything. `publish-build.sh --compare` is the publisher's weekly guard: it
# builds the current content in full and compares it with the live release, which was built incrementally. It installs
# nothing; it exits 10 when the two differ, 11 when the content changed since the live release (no verdict) and 1 when the
# build itself fails (publisher/publisher.go, compareDiffers and compareStale).
set -eu

root=${PUBLISHER_SITE_ROOT:-/site}
release_script=${STATIC_SITE_RELEASE:-/usr/local/lib/esoul/static-site-release.sh}

if [ "${1:-}" = --compare ]; then
    live_hash=${PUBLISHER_COMPARE_HASH:?the content hash of the live release}
    rm -rf dist
    node_modules/.bin/astro build --force
    built_hash=$(node -p "JSON.parse(require('fs').readFileSync(process.argv[1], 'utf8')).export.contentHash" "${CMS_CACHE_DIR:-node_modules/.astro/cms}/source.json")
    if [ "$built_hash" != "$live_hash" ]; then
        echo "The content changed since the live release ($live_hash, now $built_hash): no comparison."
        exit 11
    fi
    # The marker of the release is written by the install, not by the build.
    if diff -r -q -x .well-known dist "$root/current/"; then
        echo "The incremental release is identical to a forced build."
    else
        echo "The incremental release differs from a forced build of the same content."
        exit 10
    fi
    exit 0
fi

release=$1
force=
[ "${PUBLISHER_FORCE:-}" = 1 ] && force=--force

rm -rf dist
node_modules/.bin/astro build $force
node scripts/verify-dist.mjs
sh "$release_script" install --root "$root" --id "$release" --group '' --keep 3 --days 7 \
    --source "$PWD/dist" --shared _astro --marker
