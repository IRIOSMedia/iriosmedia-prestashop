#!/usr/bin/env bash
# Builds the module zip that merchants upload in PrestaShop (Modules → Module Manager → Upload a module):
# dist/iriosmedia-<version>.zip, with a single iriosmedia/ folder inside, the version written in iriosmedia.php and
# the production dependencies (libphonenumber) in iriosmedia/vendor.
#   bin/package.sh            # version from the last git tag (git describe)
#   bin/package.sh 1.2.0      # a given version
set -euo pipefail
cd "$(dirname "$0")/.."
VERSION="${1:-$(git describe --tags --abbrev=0 2>/dev/null || echo 0.0.0-dev)}"
VERSION="${VERSION#v}"
for tool in rsync zip; do
    command -v "$tool" >/dev/null 2>&1 || { echo "$tool is not installed (on Ubuntu: sudo apt install $tool)" >&2; exit 1; }
done
OUT="dist/iriosmedia-$VERSION.zip"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

# The storefront JS is built from js/src (npm run build:js) and committed: the zip must not ship a different file from
# the one the tests ran against
if command -v node >/dev/null 2>&1 && [[ -d node_modules/esbuild ]]; then
    node bin/build-js.mjs
fi

mkdir -p "$TMP/iriosmedia"
rsync -a --exclude vendor --exclude composer.lock iriosmedia/ "$TMP/iriosmedia/"
sed -i.bak -E "s/(\\\$this->version = ')[^']*(';)/\\1$VERSION\\2/" "$TMP/iriosmedia/iriosmedia.php"
rm -f "$TMP/iriosmedia/iriosmedia.php.bak"
grep -q "\$this->version = '$VERSION';" "$TMP/iriosmedia/iriosmedia.php" || { echo "Version not written" >&2; exit 1; }

# Production dependencies only. libphonenumber needs PHP 8: it is resolved for PHP 8.0, and Composer's platform check is
# off, so that a store on PHP 7 (PrestaShop 8.1 and 8.2 run on PHP 7.2.5 and later) loads the module anyway; the module
# only uses the library on PHP 8 (Identity::e164)
COMPOSER="composer"
if ! command -v composer >/dev/null 2>&1; then
    # As the current user: run as root, Composer would leave vendor/ owned by root, which this script then cannot write
    # to (the index.php files) nor delete
    COMPOSER="docker run --rm --user $(id -u):$(id -g) -v $TMP/iriosmedia:/app -w /app composer:2"
fi
(
    cd "$TMP/iriosmedia"
    $COMPOSER config platform.php 8.0.2
    $COMPOSER config platform-check false
    $COMPOSER update --no-dev --no-interaction --no-progress --optimize-autoloader --quiet
)
rm -f "$TMP/iriosmedia/composer.lock"

# PrestaShop's convention: an index.php in every folder, so that no folder can be listed
find "$TMP/iriosmedia" -type d | while read -r dir; do
    [[ -f "$dir/index.php" ]] || cat > "$dir/index.php" <<'PHP'
<?php
header('Expires: Mon, 26 Jul 1997 05:00:00 GMT');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Location: ../');
exit;
PHP
done

mkdir -p dist
rm -f "$OUT"
(cd "$TMP" && zip -qr - iriosmedia) > "$OUT"
echo "$OUT"
