#!/usr/bin/env bash
set -Eeuo pipefail
[[ "$GITHUB_ACTIONS" == true && "$CI" == true ]]
if [[ ! -f composer.lock ]]; then
    tmp=$(mktemp -d)
    cp composer.json "$tmp/original.json"
    cleanup() {
        cp "$tmp/original.json" composer.json
        rm -rf "$tmp"
    }
    trap cleanup EXIT
    if composer --no-cache --no-plugins update --no-install --no-scripts --no-interaction --no-progress >"$tmp/resolve.log" 2>&1; then
        cat "$tmp/resolve.log"
    else
        cat "$tmp/resolve.log"
        grep -q 'PKSA-4hy6-m98j-dz9f' "$tmp/resolve.log"
        grep -q 'PKSA-8qx3-n5y5-vvnd' "$tmp/resolve.log"
        [[ ! -f composer.lock ]]
        curl --fail --silent --show-error --retry 2 --max-time 45 --get \
            --data-urlencode 'packages[]=laravel/framework' \
            'https://packagist.org/api/security-advisories/' > "$tmp/advisories.json"
        php support/ci-email2b-advisory-preflight.php "$(command -v composer)" "$tmp/advisories.json"
        composer --no-cache --no-plugins update --no-install --no-scripts --no-interaction --no-progress
    fi
    cleanup
    trap - EXIT
fi
php -r '
$lock = json_decode(file_get_contents("composer.lock"), true, 512, JSON_THROW_ON_ERROR);
foreach ($lock["packages"] as $package) {
    if ($package["name"] === "laravel/framework" && ltrim($package["version"], "v") === "13.46.0") {
        echo "LOCKED_LARAVEL=13.46.0\n";
        exit(0);
    }
}
throw new RuntimeException("Expected locked Laravel 13.46.0");
'
composer validate --no-check-publish
COMPOSER_NO_AUDIT=0 composer --no-cache --no-plugins audit --locked
echo "UNMODIFIED_LOCK_AUDIT=PASS"
composer --no-cache install "$@"
