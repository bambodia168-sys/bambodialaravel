#!/usr/bin/env bash
# Review-only readiness entry point. Production apply is separately gated.
set -Eeuo pipefail
set +x
umask 077
DIR=$(cd -- "$(dirname -- "$0")" && pwd -P)
SITE=/www/wwwroot/bambodia-staging-qa
PHP=/www/server/php/85/bin/php
OAUTH=/var/tmp/bambodia-phase4e5-review.h8f9V45B
BACKUP=/var/backups/bambodia-phase4e6.kSyORVJn
[[ $(id -u) == 0 ]] || exit 90
[[ $# == 1 && "$1" == --preflight ]] || { echo 'ONLY_PREFLIGHT_AUTHORIZED'; exit 91; }
[[ $(sha256sum "$OAUTH/manifest.sha256"|cut -d' ' -f1) == 8e1321863391d2b442d812dc3784d1963aae53902d89b2dd997eed5239242e1d ]]
(cd "$OAUTH"; sha256sum -c --status manifest.sha256)
(cd "$SITE"; sha256sum -c --status "$OAUTH/verified/live-source.sha256")
[[ $(sha256sum "$BACKUP/manifest.sha256"|cut -d' ' -f1) == 39eeea3b32eb734985db9f7a2af200e1c0a7b570ed03e1d3028ba933f0bbfc66 ]]
[[ ! -e "$BACKUP/INCOMPLETE" && $(stat -c '%u:%a' "$BACKUP") == 0:700 ]]
(cd "$BACKUP"; sha256sum -c --status manifest.sha256)
echo ACCEPTED_BACKUP_INTEGRITY=PASS
python3 -B "$DIR/bambodia-phase4e6-file-transaction.py" --verify-baseline
python3 -B "$DIR/bambodia-phase4e6-file-transaction.py" --rehearse
[[ $(git hash-object "$DIR/bambodia-phase4e6-schema-preflight.php") == 413bd3bba5409795dd7e581d9ac8e63baf4eddfc ]]
env -i PATH=/usr/bin:/bin HOME=/root "$PHP" -d display_errors=0 -d log_errors=0 "$DIR/bambodia-phase4e6-schema-preflight.php"
[[ ! -e "$SITE/bootstrap/cache/config.php" ]]
if compgen -G "$SITE/bootstrap/cache/routes*.php" >/dev/null; then echo ROUTE_CACHE_REVIEW_REQUIRED; exit 92; fi
echo RELEASE_CACHE_PREFLIGHT=PASS
echo FRESH_DEPLOYMENT_WINDOW_BACKUP=REQUIRED
echo EFFECTIVE_FPM_RECHECK=REQUIRED
echo PRODUCTION_DEPLOYMENT=NOT_STARTED
echo PHASE4E6A8_PREFLIGHT=PASS
