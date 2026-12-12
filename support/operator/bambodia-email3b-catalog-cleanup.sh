#!/usr/bin/env bash
set -Eeuo pipefail
set +x
umask 077
SITE=/www/wwwroot/bambodia-staging-qa
PHP=/www/server/php/85/bin/php
APPUSER=bambodia-invoice
REPO=bambodia168-sys/bambodialaravel
HEAD=b13c13f6a820660017ad3187ff0ec3be14c256d0
BASE=06437562cf9b3524b5a8691344e597745036119a
PRIOR=/var/backups/bambodia-email3b-ui.ljWlISvH
P=resources/views/dashboard/email-templates.blade.php
OLD=4b69a5430b1ffd015cb3909598ed0dc49f42f9a8
NEW=3ba058733aeba5d599141fc3ba4544fcd0a2c4c7
[[ -d /root/bambodia-github-auth/gh ]] && export GH_CONFIG_DIR=/root/bambodia-github-auth/gh
export GH_PAGER=cat GH_PROMPT_DISABLED=1 GIT_OPTIONAL_LOCKS=0
fail(){ echo "BLOCKED: $*" >&2; exit 1; }
[[ $EUID == 0 ]] || fail 'Run with sudo'
cd "$SITE"
[[ -f artisan && -x "$PHP" ]] || fail 'Application path or PHP invalid'
exec 9>/run/lock/bambodia-email3b-deploy.lock
flock -n 9 || fail 'Deployment lock busy'
[[ ! -e storage/framework/down ]] || fail 'Already in maintenance'
systemctl is-active --quiet php-fpm-85 || fail 'PHP-FPM inactive'
[[ "$(systemctl show -p CanReload --value php-fpm-85)" == yes ]] || fail 'PHP-FPM cannot reload'
[[ "$(gh api "repos/$REPO/pulls/229" --jq '[.head.sha,.base.sha,.state]|join(" ")')" == "$HEAD $BASE open" ]] || fail 'PR baseline changed'
for id in 48941931096 48941931030 48941931053 48941931042 48941931054; do
 [[ "$(gh api "repos/$REPO/actions/runs/$id" --jq '[.head_sha,.status,.conclusion]|join(" ")')" == "$HEAD completed success" ]] || fail "CI run $id not accepted"
done
echo CI_5_OF_5=PASS
hash(){ git hash-object --no-filters -- "$1"; }
check(){ [[ -f "$1" && ! -L "$1" && "$(hash "$1")" == "$2" ]] || fail "Fingerprint mismatch: $1"; }
verify(){
 local phase=$1 p old new n=0 found=0
 while IFS='|' read -r p old new; do
   [[ $p =~ ^(app|resources|public)/[a-zA-Z0-9_./-]+$ && $p != *..* && $new =~ ^[0-9a-f]{40}$ ]] || fail 'Prior manifest invalid'
   if [[ $p == "$P" ]]; then
     [[ $new == "$OLD" ]] || fail 'Prior catalog mismatch'
     found=$((found+1)); [[ $phase == post ]] && new=$NEW
   fi
   check "$p" "$new"
   n=$((n+1))
 done < "$PRIOR/manifest.txt"
 [[ $n == 20 && $found == 1 ]] || fail 'Prior manifest scope mismatch'
 check app/Http/Controllers/CommerceOrderController.php 37df5866fb9f7184c020719072b98fe699229f0c
}
[[ -f "$PRIOR/manifest.txt" && -f "$PRIOR/dependencies.sha256" ]] || fail 'Prior recovery evidence missing'
echo "77a7b3b44762f93ff0abe94bdddae59f32e22b4c41643e3a50bc36233f5bde39  $PRIOR/check.php" | sha256sum --strict -c -
verify pre
[[ "$(gh api "repos/$REPO/contents/$P?ref=$HEAD" --jq .sha)" == "$NEW" ]] || fail 'Candidate blob mismatch'
sha256sum --strict -c "$PRIOR/dependencies.sha256"
echo SOURCE_BASELINE=PASS
REC=$(mktemp -d /var/backups/bambodia-email3b-catalog.XXXXXXXX)
echo "RECOVERY=$REC"
cp -a -- "$P" "$REC/original.blade.php"
gh api "repos/$REPO/git/blobs/$NEW" --jq .content | base64 --decode > "$REC/staged.blade.php"
check "$REC/staged.blade.php" "$NEW"
runuser -u "$APPUSER" -- env -i PATH=/usr/bin:/bin HOME=/var/tmp "$PHP" -r 'require "vendor/autoload.php"; $app=require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo app("blade.compiler")->compileString(stream_get_contents(STDIN));' < "$REC/staged.blade.php" > "$REC/compiled.php"
"$PHP" -l "$REC/compiled.php"
echo STAGED_1_OF_1_AND_BLADE_LINT=PASS
appcheck(){ runuser -u "$APPUSER" -- env -i PATH=/usr/bin:/bin HOME=/var/tmp EMAIL3B_PHASE=pre "$PHP" -d display_errors=0 < "$PRIOR/check.php"; }
artisan(){ runuser -u "$APPUSER" -- env -i PATH=/usr/bin:/bin HOME=/var/tmp "$PHP" artisan "$@" --no-interaction; }
appcheck | tee "$REC/preflight.txt"
curl -fsS --max-time 20 -o /dev/null https://bambodia.com/
echo PRODUCTION_PREFLIGHT=PASS
[[ "${1:-}" == deploy ]] || { echo READ_ONLY_PREFLIGHT_COMPLETE; exit 0; }
replace(){ local tmp; tmp=$(mktemp "$(dirname "$P")/.email-catalog.XXXXXXXX"); if ! cp --preserve=mode,ownership -- "$REC/original.blade.php" "$tmp" || ! cat "$1" > "$tmp" || ! mv -fT -- "$tmp" "$P"; then rm -f -- "$tmp"; return 1; fi; }
maintenance=0; changed=0; committed=0
cleanup(){
 local rc=$?
 trap - EXIT INT TERM HUP
 set +e
 if (( changed && ! committed )); then
   if ! replace "$REC/original.blade.php" || [[ "$(hash "$P")" != "$OLD" ]] || ! systemctl reload php-fpm-85; then
      echo "ROLLBACK_INCOMPLETE: $REC" >&2; exit 1
   fi
   echo ROLLBACK=PASS
 fi
 if (( maintenance )); then artisan up || exit 1; fi
 exit "$rc"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM HUP
maintenance=1
artisan down --retry=60
verify pre
appcheck | tee "$REC/pre-switch.txt"
changed=1
replace "$REC/staged.blade.php"
verify post
sha256sum --strict -c "$PRIOR/dependencies.sha256"
appcheck | tee "$REC/post-switch.txt"
[[ "$(grep '^SETTINGS_FINGERPRINT=' "$REC/pre-switch.txt")" == "$(grep '^SETTINGS_FINGERPRINT=' "$REC/post-switch.txt")" ]] || fail 'Saved email settings changed'
echo SAVED_EMAIL_SETTINGS=PRESERVED
systemctl reload php-fpm-85
systemctl is-active --quiet php-fpm-85
artisan up
maintenance=0
if ! curl -fsS --max-time 20 -o /dev/null https://bambodia.com/; then
 maintenance=1; artisan down --retry=60; fail 'Post-deployment HTTP health'
fi
committed=1
echo EMAIL_CATALOG_CLEANUP_DEPLOYMENT=PASS
echo RUNTIME_FINGERPRINTS=20/20_PASS
echo OTHER_UI_FILES_19_OF_19=PRESERVED
echo TEMPLATE_OVERRIDES=15/15_DISABLED
echo NO_MERGE_NO_MIGRATION_NO_MAIL_DISPATCH=YES
echo "RECOVERY=$REC"
