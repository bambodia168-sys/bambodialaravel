#!/bin/bash
# Read-only host inventory; no identities, permission or service changes.
set -Eeuo pipefail
umask 077
S=/www/wwwroot/bambodia-staging-qa
P=/www/server/php/85/bin/php
V=/www/server/panel/vhost/nginx/bambodia.com.conf
F=/www/server/php/85/etc
E=/var/tmp/bambodia-phase5c2.KspcLp5w/evidence
echo "=== 5C.4C PRODUCTION IDENTITY PREFLIGHT ==="
test "$(realpath "$S")" = "$S"
test "$(systemctl is-active bambodia-invoice-renderer.service)" = active
test "$(git hash-object --no-filters /opt/bambodia-invoice-renderer/socket-broker.py)" = 55dfa0c515e69c01375f926f9de8dfa952cc040d
test "$(git hash-object --no-filters /opt/bambodia-invoice-renderer/runtime-directory.sh)" = 477974cc0f9e10a7e46c883f7e8b93769ce3c5be
test "$(git hash-object --no-filters /etc/systemd/system/bambodia-invoice-renderer.service)" = 5a6e225bf883c5e823b3735bf345e6b38bb88a5a
echo "ACCEPTED_RENDERER_BASELINE=PASS"
getent passwd 62000 | cut -d: -f1,3,4 || true
getent group 62000 | cut -d: -f1,3 || true
getent passwd bambodia-invoice | cut -d: -f1,3,4 || true
getent group bambodia-invoice | cut -d: -f1,3 || true
echo "=== PHP-FPM and vhost routing (allowlisted directives) ==="
test -f "$V"
grep -En '^[[:space:]]*(root[[:space:]]|include[[:space:]]+[^;]*enable-php|fastcgi_pass[[:space:]]+unix:)' "$V" || true
find "$F" -maxdepth 3 -type f -name '*.conf' -print
find "$F" -maxdepth 3 -type f -name '*.conf' -exec grep -HE '^[[:space:]]*(listen|listen.owner|listen.group|listen.mode|user|group|pid|include|pm|pm.max_children|pm.start_servers|pm.min_spare_servers|pm.max_spare_servers)[[:space:]]*=' {} + || true
echo "=== Site layout (metadata only) ==="
for p in "$S" "$S/.env" "$S/.user.ini" "$S/public/.user.ini" "$S/app" "$S/config" "$S/vendor" "$S/bootstrap/cache" "$S/storage" "$S/storage/app" "$S/storage/app/private" "$S/storage/app/public" "$S/storage/framework" "$S/storage/logs" "$S/public" "$S/public/storage" "$S/storage/oauth-private.key" "$S/storage/oauth-public.key"; do
  if test -e "$p" || test -L "$p"; then
    stat -c '%F %u:%g %a %n' "$p"
    if test -L "$p"; then readlink -- "$p"; fi
  else echo "ABSENT=$p"; fi
done
echo "=== Site tree summary (not contents) ==="
find "$S" -xdev -printf '%y %U:%G %m\n' | sort | uniq -c
echo "SITE_SYMLINK_COUNT=$(find "$S" -xdev -type l | wc -l)"
echo "SITE_MULTI_LINK_FILE_COUNT=$(find "$S" -xdev -type f -links +1 | wc -l)"
for p in "$S/.user.ini" "$S/public/.user.ini"; do
  if test -f "$p"; then lsattr -d "$p"; fi
done
echo "=== Existing execution identities ==="
ps -eo euid,egid,comm | awk '$3 ~ /^(nginx|php-fpm|php)$/ {print $1,$2,$3}' | sort | uniq -c
echo "=== PHP CLI requirements ==="
"$P" -r 'echo "PHP_VERSION=".PHP_VERSION."\nPOSIX_EXTENSION=".(function_exists("posix_geteuid")?"YES":"NO")."\n";'
echo "=== MySQL socket metadata ==="
for p in /tmp/mysql.sock /run/mysqld/mysqld.sock /www/server/mysql/mysql.sock; do
  if test -S "$p"; then stat -c '%u:%g %a %n' "$p"; fi
done
echo "=== Bambodia-specific task references (counts only) ==="
for p in /var/spool/cron/crontabs /www/server/cron /etc/cron.d /etc/systemd/system; do
  if test -d "$p"; then
    n=$(grep -RIlF -- "$S" "$p" 2>/dev/null | wc -l) || true
    echo "$p MATCHING_FILES=$n"
  fi
done
echo "=== Existing dependency evidence ==="
echo "2ffa5f8e3aec2caa2c6fe3f2ed1126180e72b112f03e010fd51c908d6ea92cf6  $E/packages.tsv" | sha256sum --strict -c -
echo "b7800fb3075b6cc8b07a76fad7a134f2285aecfccad81ca4a10d9855b793e2fd  $E/fonts.json" | sha256sum --strict -c -
echo "53d43e8112bb6425cb2becea6aaa5e41ac3ef72ef9497c0d35c5e91b5857c4a2  $E/pdf-sha256.json" | sha256sum --strict -c -
echo "PHASE5C4C_PREFLIGHT=COMPLETE"
echo "PRODUCTION_CHANGES=0"
