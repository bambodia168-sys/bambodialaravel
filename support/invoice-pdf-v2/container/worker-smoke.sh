#!/bin/bash
# Isolated synthetic worker run; never execute in the live app.
set -Eeuo pipefail
set +x
umask 077
test "$EUID" = 0
COMMIT="$1"
[[ "$COMMIT" =~ ^[a-f0-9]{40}$ ]]
REPO=bambodia168-sys/bambodialaravel
SITE=/www/wwwroot/bambodia-staging-qa
PHP=/www/server/php/85/bin/php
IMAGE=sha256:d8f831bceca144aa68c299353d6f3966f5df975bed4b050c36f2d235f4bf4cc9
EVIDENCE=/var/tmp/bambodia-phase5c2.KspcLp5w/evidence
echo "53d43e8112bb6425cb2becea6aaa5e41ac3ef72ef9497c0d35c5e91b5857c4a2  $EVIDENCE/pdf-sha256.json" | sha256sum --strict -c -
docker image inspect "$IMAGE" >/dev/null
"$PHP" -r 'exit(in_array("sqlite",PDO::getAvailableDrivers(),true)?0:1);'
unshare --net -- true
RUN="$(mktemp -d /run/bambodia-invoice-renderer-XXXXXXXX)"
# Source/dependencies may be large; do not put them in /run tmpfs.
STAGE="$(mktemp -d /var/tmp/bambodia-phase5c3c.XXXXXXXX)"
NAME="bambodia-worker-$(basename "$RUN" | sed 's/.*-//')"
CREATED=0
# Retain only root-private log outside the disposable source.
LOG="$STAGE/worker.log"
cleanup() {
  if [ "$CREATED" = 1 ]; then docker rm -f "$NAME" >/dev/null || return 1; fi
  [[ "$RUN" =~ ^/run/bambodia-invoice-renderer-[A-Za-z0-9]{8}$ ]]
  [[ "$STAGE" =~ ^/var/tmp/bambodia-phase5c3c\.[A-Za-z0-9]{8}$ ]]
  umount "$RUN/fixture" 2>/dev/null || {
    if mountpoint -q "$RUN/fixture"; then return 1; fi
  }
  rm -rf --one-file-system -- "$RUN" "$STAGE/app" "$STAGE/.git"
}
trap cleanup EXIT
echo "EVIDENCE=$STAGE"
chown root:1000 "$RUN"; chmod 0710 "$RUN"
install -d -o 65532 -g 1000 -m 0710 "$RUN/ipc"
install -d -o root -g 1000 -m 0710 "$RUN/fixture"
# Pin a clean git commit, no live .env or source overlay.
git -C "$STAGE" init -q
git -C "$STAGE" fetch --quiet --depth=1 "https://github.com/$REPO.git" "$COMMIT"
test "$(git -C "$STAGE" rev-parse FETCH_HEAD)" = "$COMMIT"
mkdir "$STAGE/app"
git -C "$STAGE" archive "$COMMIT" | tar -x -C "$STAGE/app"
APP="$STAGE/app"
test ! -e "$APP/.env"
test ! -e "$APP/bootstrap/cache/config.php"
test ! -e "$APP/vendor"
cmp -s "$APP/composer.json" "$SITE/composer.json" || { echo "BLOCKER=VENDOR_COMPOSER_BASELINE_MISMATCH"; exit 1; }
if [ -f "$APP/composer.lock" ]; then cmp -s "$APP/composer.lock" "$SITE/composer.lock" || { echo "BLOCKER=VENDOR_LOCK_MISMATCH"; exit 1; }; fi
test -z "$(find "$SITE/vendor" -type l -print -quit)"
cp -a --reflink=auto "$SITE/vendor" "$APP/vendor"
test -z "$(find "$APP" -type l -print -quit)"
test "$(git hash-object --no-filters "$APP/support/invoice-pdf-v2/container/socket-broker.py")" = 2591c429e8dd569e01acc5678ff88e5fbbc47e7f
install -o root -g 1000 -m 0440 "$APP/support/invoice-pdf-v2/container/socket-broker.py" "$RUN/socket-broker.py"
for f in InvoicePdfSocketClient MultilingualInvoicePdfRenderer InvoicePdfStorage InvoicePdfService; do "$PHP" -l "$APP/app/Support/Invoices/$f.php"; done
"$PHP" -l "$APP/support/invoice-pdf-v2/container/worker-smoke.php"
# Bind a disposable disk-backed fixture into the private /run parent.
chown -R root:1000 "$APP"
chmod -R g+rX,o-rwx "$APP"
mkdir -p "$APP/storage/framework/"{cache,sessions,views} "$APP/storage/logs" "$APP/storage/app/private" "$APP/bootstrap/cache"
chown -R 1000:1000 "$APP/storage" "$APP/bootstrap/cache"
chmod -R u+rwX,go-rwx "$APP/storage" "$APP/bootstrap/cache"
mount --bind "$STAGE" "$RUN/fixture"
# The mounted parent needs traversal, not directory listing, by the test identity.
chown root:1000 "$STAGE"; chmod 0710 "$STAGE"
test -z "$(docker ps -aq --filter "name=^/$NAME$")"
docker run -d --name "$NAME" --pull=never --network=none --read-only --cap-drop=ALL \
 --security-opt=no-new-privileges --user=65532:1000 --memory=1g --memory-swap=1g \
 --cpus=1 --pids-limit=64 --tmpfs=/tmp:rw,noexec,nosuid,nodev,size=32m --log-driver=none \
 --mount "type=bind,src=$RUN/ipc,dst=/ipc" \
 --mount "type=bind,src=$RUN/socket-broker.py,dst=/socket-broker.py,readonly" \
 --entrypoint /usr/bin/python3 "$IMAGE" -I /socket-broker.py >/dev/null
CREATED=1
for i in $(seq 1 30); do test -S "$RUN/ipc/render.sock" && break; sleep .2; done
test "$(stat -c '%u:%g:%a' "$RUN/ipc/render.sock")" = 65532:1000:660
echo "PRIVATE_SOCKET_READY=PASS"
KEY="base64:$(openssl rand -base64 32)"
# No TCP network. Filesystem Unix socket remains available. No production env or DB.
unshare --net -- setpriv --reuid=1000 --regid=1000 --clear-groups --no-new-privs \
 env -i PATH=/usr/bin:/bin HOME=/tmp APP_ENV=testing APP_KEY="$KEY" APP_DEBUG=false \
 APP_URL=http://localhost DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= \
 CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync MAIL_MAILER=array \
 BROADCAST_CONNECTION=null BCRYPT_ROUNDS=4 LOG_CHANNEL=stderr \
 "$PHP" "$RUN/fixture/app/support/invoice-pdf-v2/container/worker-smoke.php" \
 "$RUN/fixture/app" "$RUN/ipc/render.sock" >"$LOG" 2>&1 || {
    echo "PHASE5C3C=FAILED"
    echo "PRIVATE_LOG=$LOG"
    # Only synthetic marker lines, not arbitrary diagnostic payloads.
    grep -E '^[A-Z0-9_]+=PASS$' "$LOG" || true
    exit 1
 }
grep -E '^[A-Z0-9_]+=PASS$' "$LOG"
grep -Fxq PHASE5C3C_WORKER=PASS "$LOG"
cleanup
trap - EXIT
chmod 0700 "$STAGE"
echo "DISPOSABLE_RUNTIME_REMOVED=PASS"
echo "PRODUCTION_FILES_MODIFIED=0"
echo "PRODUCTION_DATABASE_WRITES=0"
echo "FEATURE_FLAGS_CHANGED=0"
echo "PHASE5C3C=PASS"
