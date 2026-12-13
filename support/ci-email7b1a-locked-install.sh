#!/usr/bin/env bash
set -Eeuo pipefail
# Only disposable GitHub CI. Never resolve, update, or bypass security advisories.
[[ "${GITHUB_ACTIONS:-}" == true && "${CI:-}" == true ]]
[[ -f composer.lock ]] || { echo 'BLOCKED: accepted composer.lock required'; exit 1; }
git ls-files --error-unmatch composer.lock >/dev/null
php -r '
$manifest=json_decode(file_get_contents("composer.json"), true, 512, JSON_THROW_ON_ERROR);
$lock=json_decode(file_get_contents("composer.lock"), true, 512, JSON_THROW_ON_ERROR);
$packages=array_column($lock["packages"], "version", "name");
if(($manifest["require"]["laravel/framework"]??null)!=="13.46.0" ||
   ltrim($packages["laravel/framework"]??"", "v")!=="13.46.0" ||
   !isset($packages["laravel/mcp"], $packages["laravel/passport"])) {
    throw new RuntimeException("Accepted Laravel/MCP/Passport lock contract not met");
}
echo "LOCKED_PLATFORM_REQUIREMENTS=PASS\n";
'
composer validate --no-check-publish --strict
COMPOSER_NO_AUDIT=0 composer --no-cache --no-plugins audit --locked
echo "LOCKED_SECURITY_AUDIT=PASS"
before="$(sha256sum composer.json composer.lock)"
composer --no-cache install "$@"
[[ "$(sha256sum composer.json composer.lock)" == "$before" ]]
echo "LOCKED_DEPENDENCY_INPUTS_UNCHANGED=PASS"
