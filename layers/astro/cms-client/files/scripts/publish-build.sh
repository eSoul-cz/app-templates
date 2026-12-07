#!/bin/sh
# One publish build (ADR-0010, Decision 2), started by the publisher (publisher/) with the release id as its only argument.
# It builds the site from the CMS export (CMS_API_URL is the publisher's gateway), verifies it and installs it as a new
# release with the same script and layout as `deployStaticSite` and the Komodo hook. A failed step leaves `current` as it
# is; the publisher kills the whole process group after PUBLISHER_BUILD_TIMEOUT.
set -eu

release=$1
root=${PUBLISHER_SITE_ROOT:-/site}
release_script=${STATIC_SITE_RELEASE:-/usr/local/lib/esoul/static-site-release.sh}

rm -rf dist
node_modules/.bin/astro build
node scripts/verify-dist.mjs
sh "$release_script" install --root "$root" --id "$release" --group '' --keep 3 --days 7 \
    --source "$PWD/dist" --shared _astro --marker
