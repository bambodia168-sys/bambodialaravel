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
  chown root:root "$STAGE"; chmod 0700 "$STAGE"
}
trap cleanup EXIT
trap 'echo "BLOCKED_AT_LINE=$LINENO" >&2' ERR
echo "EVIDENCE=$STAGE"
chown root:1000 "$RUN"; chmod 0710 "$RUN"
install -d -o 65532 -g 1000 -m 0710 "$RUN/ipc"
install -d -o root -g 1000 -m 0710 "$RUN/fixture"
# Use the previously accepted source/lock, not the repository's differing Composer baseline.
SEALED=/var/tmp/bambodia-phase4f7a-review.oMzjSQ8L
test "$(stat -c '%u:%a' "$SEALED")" = 0:700
test ! -L "$SEALED"
echo "5f7dd732b6ec9369a87f94ebd6a5b8fd7476d2d8f9c28aaccc2db152bfeb3af0  $SEALED/manifest.sha256" | sha256sum --strict -c -
test "$(wc -l < "$SEALED/manifest.sha256")" = 713
test -z "$(find "$SEALED/source" "$SEALED/candidate" "$SEALED/verified" -type l -print -quit)"
(cd "$SEALED"; find source candidate verified -type f -print0 | sort -z | xargs -0 sha256sum | cmp -s - manifest.sha256)
echo "ACCEPTED_SOURCE_MANIFEST=713/713"
git -C "$STAGE" init -q
git -C "$STAGE" fetch --quiet --depth=1 "https://github.com/$REPO.git" "$COMMIT"
test "$(git -C "$STAGE" rev-parse FETCH_HEAD)" = "$COMMIT"
APP="$STAGE/app"
mkdir "$APP"
cp -a "$SEALED/source/." "$APP/"
test ! -e "$APP/.env"
test ! -e "$APP/bootstrap/cache/config.php"
test ! -e "$APP/vendor"
test -f "$APP/composer.lock"
# Only read the 29 live files already accepted in 5B.7; exact blob required.
# This avoids relying on repository versions of the derived OAuth controller.
python3 -I - "$STAGE" "$APP" "$COMMIT" "$SITE" <<'PY'
import json,pathlib,subprocess,sys
stage,app=map(pathlib.Path,sys.argv[1:3]);commit=sys.argv[3];site=pathlib.Path(sys.argv[4])
def read(path):
    return subprocess.check_output(["git","-C",str(stage),"show",commit+":"+path])
def blob(data):
    return subprocess.check_output(["git","hash-object","--stdin"],input=data).decode().strip()
manifest=read("support/operator/phase5b4-release-manifest.json")
assert blob(manifest)=="39ef615fe75ea17b36e7de9ecc3599f7ace4f6b2"
rows=json.loads(manifest)["files"]
assert len(rows)==29
for row in rows:
    path=row["path"];src=site/path;dest=app/path
    assert src.is_file() and not src.is_symlink() and src.resolve()==src,path
    data=src.read_bytes()
    assert blob(data)==row["after"],"LIVE_ACCEPTED_BLOB_DRIFT:"+path
    assert not dest.is_symlink()
    if dest.exists():
        assert blob(dest.read_bytes()) in (row["before"],row["after"]),path
    else:
        assert row["before"]=="-",path
    dest.parent.mkdir(parents=True,exist_ok=True)
    dest.write_bytes(data)
print("ACCEPTED_OVERLAY=29/29",flush=True)
for path,expected in {
    "app/Support/Invoices/MultilingualInvoicePdfRenderer.php":"fb1a770aaf893b6830b548413cbd513fc13c38e0",
    "app/Support/Invoices/InvoicePdfSocketClient.php":"03b52818d35c5d88e3377d1744b57ba9c58878b8",
    "support/invoice-pdf-v2/container/socket-broker.py":"2591c429e8dd569e01acc5678ff88e5fbbc47e7f",
    "tests/Support/InvoiceLifecycleFixture.php":"809e3f976355179f6fd47b0c998c61daa238cd5a",
    "support/invoice-pdf-v2/container/worker-smoke.php":"1280c2a871121a21f07ac8f200dd691291aa7209",
}.items():
    data=read(path);assert blob(data)==expected,path
    dest=app/path;dest.parent.mkdir(parents=True,exist_ok=True);dest.write_bytes(data)
print("TARGETED_WORKER_COMPONENTS=5/5",flush=True)
PY
test -z "$(find "$APP" -type l -print -quit)"
test -f /usr/bin/composer
test ! -L /usr/bin/composer
COMPOSER_SHA="$(sha256sum "$APP/composer.json" | cut -d' ' -f1)"
LOCK_SHA="$(sha256sum "$APP/composer.lock" | cut -d' ' -f1)"
mkdir -p "$APP/.composer-home" "$APP/.composer-cache" "$APP/bootstrap/cache"
CUID=62000
while getent passwd "$CUID" >/dev/null || getent group "$CUID" >/dev/null; do
  CUID=$((CUID+1)); test "$CUID" -lt 63000
done
chown root:"$CUID" "$STAGE"; chmod 0710 "$STAGE"
chown -hR "$CUID:$CUID" "$APP"
unshare --mount --pid --fork --kill-child --mount-proc bash -c '
  set -Eeuo pipefail
  mount --make-rprivate /
  for target in /www/wwwroot /tmp /www/server/data /www/server/mysql/data /run; do
    if test -d "$target"; then mount -t tmpfs -o mode=1777,nosuid,nodev tmpfs "$target"; fi
  done
  cd "$1"
  exec setpriv --reuid="$2" --regid="$2" --clear-groups --no-new-privs \
    env -i PATH=/usr/bin:/bin HOME="$1" APP_ENV=testing \
    COMPOSER_HOME="$1/.composer-home" COMPOSER_CACHE_DIR="$1/.composer-cache" COMPOSER_NO_INTERACTION=1 \
    "$3" -d include_path=/usr/share/php:. /usr/bin/composer install \
      --no-scripts --no-plugins --prefer-dist --no-interaction --no-progress
' _ "$APP" "$CUID" "$PHP" >"$STAGE/composer.log" 2>&1 || {
  echo "BLOCKER=PRIVATE_LOCKED_COMPOSER_INSTALL"
  echo "PRIVATE_LOG=$STAGE/composer.log"
  exit 1
}
test "$(sha256sum "$APP/composer.json" | cut -d' ' -f1)" = "$COMPOSER_SHA"
test "$(sha256sum "$APP/composer.lock" | cut -d' ' -f1)" = "$LOCK_SHA"
test -f "$APP/vendor/autoload.php"
test -z "$(find "$APP" -type l -print -quit)"
echo "LOCKED_PRIVATE_DEPENDENCIES=PASS"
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
unshare --mount --net --pid --fork --kill-child --mount-proc bash -c '
 mount --make-rprivate / || exit 97
 for target in /www/wwwroot /tmp /www/server/data /www/server/mysql/data /run/mysqld /run/mysql; do
   if test -d "$target"; then mount -t tmpfs -o mode=1777,nosuid,nodev tmpfs "$target" || exit 97; fi
 done
 exec "$@"
' _ setpriv --reuid=1000 --regid=1000 --clear-groups --no-new-privs \
 env -i PATH=/usr/bin:/bin HOME=/tmp APP_ENV=testing APP_KEY="$KEY" APP_DEBUG=false \
 APP_URL=http://localhost DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= \
 CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync MAIL_MAILER=array \
 BROADCAST_CONNECTION=null BCRYPT_ROUNDS=4 LOG_CHANNEL=stderr \
 "$PHP" "$RUN/fixture/app/support/invoice-pdf-v2/container/worker-smoke.php" \
 "$RUN/fixture/app" "$RUN/ipc/render.sock" >"$LOG" 2>&1 || {
    echo "PHASE5C3C=FAILED"
    echo "PRIVATE_LOG=$LOG"
    # Only synthetic marker lines, not arbitrary diagnostic payloads.
    grep -E '^[A-Z0-9_]+=PASS$|^FAILED_ASSERTION=[A-Z0-9_]+$|^RETRY_(RESULT|STATE|ATTEMPTS)=[a-z0-9_]+$|^EXCEPTION_LINE=[0-9]+$' "$LOG" || true
    exit 1
 }
grep -E '^[A-Z0-9_]+=PASS$|^RETRY_(RESULT|STATE|ATTEMPTS)=[a-z0-9_]+$' "$LOG"
grep -Fxq PHASE5C3C_WORKER=PASS "$LOG" || {
    echo "PHASE5C3C=FAILED_MISSING_SUCCESS_MARKER"
    echo "PRIVATE_LOG=$LOG"
    grep -E '^FAILED_ASSERTION=[A-Z0-9_]+$|^RETRY_(RESULT|STATE|ATTEMPTS)=[a-z0-9_]+$' "$LOG" || true
    exit 1
}
cleanup
trap - EXIT
chmod 0700 "$STAGE"
echo "DISPOSABLE_RUNTIME_REMOVED=PASS"
echo "PRODUCTION_FILES_MODIFIED=0"
echo "PRODUCTION_DATABASE_WRITES=0"
echo "FEATURE_FLAGS_CHANGED=0"
echo "PHASE5C3C=PASS"
