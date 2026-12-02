#!/bin/bash
# Deploy the restricted renderer ONLY, not the application worker or invoice gates.
set -Eeuo pipefail
umask 077
test "$EUID" = 0
COMMIT="$1"
[[ "$COMMIT" =~ ^[a-f0-9]{40}$ ]]
REPO=bambodia168-sys/bambodialaravel
ROOT=/opt/bambodia-invoice-renderer
UNIT=/etc/systemd/system/bambodia-invoice-renderer.service
SERVICE=bambodia-invoice-renderer.service
IMAGE=sha256:d8f831bceca144aa68c299353d6f3966f5df975bed4b050c36f2d235f4bf4cc9
E=/var/tmp/bambodia-phase5c2.KspcLp5w/evidence
PHP=/www/server/php/85/bin/php
echo "=== BAMBODIA RESTRICTED RENDERER DEPLOYMENT ==="
test ! -e "$ROOT" && test ! -L "$ROOT"
test ! -e "$UNIT" && test ! -L "$UNIT"
test ! -e /run/bambodia-invoice-renderer && test ! -L /run/bambodia-invoice-renderer
test "$(systemctl show -p LoadState --value "$SERVICE")" = not-found
test -z "$(docker ps -aq --filter 'name=^/bambodia-invoice-renderer$')"
! getent passwd 62000 >/dev/null
! getent group 62000 >/dev/null
test -z "$(ps -eo euid,egid | awk '$1==62000||$2==62000 {print}')"
test "$(docker image inspect "$IMAGE" --format '{{.Id}}')" = "$IMAGE"
test -x /usr/bin/docker
if setpriv --reuid=1000 --regid=1000 --init-groups --no-new-privs test -w /var/run/docker.sock; then
  echo "BLOCKER=PHP_DOCKER_SOCKET_WRITABLE"; exit 1
fi
echo "PHP_DOCKER_SOCKET_WRITE_ACCESS=NO"
echo "53d43e8112bb6425cb2becea6aaa5e41ac3ef72ef9497c0d35c5e91b5857c4a2  $E/pdf-sha256.json" | sha256sum --strict -c -
echo "2ffa5f8e3aec2caa2c6fe3f2ed1126180e72b112f03e010fd51c908d6ea92cf6  $E/packages.tsv" | sha256sum --strict -c -
echo "b7800fb3075b6cc8b07a76fad7a134f2285aecfccad81ca4a10d9855b793e2fd  $E/fonts.json" | sha256sum --strict -c -
readarray -t DIGESTS < <(python3 -I - "$E" <<'PY'
import json,pathlib,hashlib,sys
p=pathlib.Path(sys.argv[1]); m=json.loads((p/"pdf-sha256.json").read_text())
for n in ("km-original.pdf","km-void.pdf"):
    h=hashlib.sha256((p/n).read_bytes()).hexdigest()
    assert h==m[n]
    print(h)
PY
)
test "${#DIGESTS[@]}" = 2
STAGE="$(mktemp -d /var/tmp/bambodia-renderer-install.XXXXXXXX)"
INSTALLED_ROOT=0
INSTALLED_UNIT=0
SUCCESS=0
cleanup() {
  local rc=$?
  trap - EXIT
  if [ "$SUCCESS" != 1 ]; then
    if [ "$INSTALLED_UNIT" = 1 ]; then
      systemctl stop "$SERVICE" >/dev/null 2>&1 || true
      rm -f -- "$UNIT"
      systemctl daemon-reload
    fi
    if [ "$INSTALLED_ROOT" = 1 ]; then
      rm -f -- "$ROOT/socket-broker.py" "$ROOT/InvoicePdfSocketClient.php" "$ROOT/socket-smoke.php" "$ROOT/runtime-directory.sh"
      rmdir "$ROOT" || true
    fi
    echo "RESTRICTED_RENDERER_INSTALL=FAILED_OR_BLOCKED"
    if test ! -e "$ROOT" && test ! -e "$UNIT" && test ! -e /run/bambodia-invoice-renderer && test -z "$(docker ps -aq --filter 'name=^/bambodia-invoice-renderer$')"; then
      echo "RESTRICTED_RENDERER_CLEANUP=PASS"
    else
      echo "RESTRICTED_RENDERER_CLEANUP=REVIEW_REQUIRED"
    fi
  fi
  rm -rf --one-file-system -- "$STAGE"
  exit "$rc"
}
trap cleanup EXIT
download() {
  local path="$1" file="$2" blob="$3"
  curl -fLsS --retry 3 "https://raw.githubusercontent.com/$REPO/$COMMIT/$path" -o "$STAGE/$file"
  test "$(git hash-object --no-filters "$STAGE/$file")" = "$blob"
}
download support/invoice-pdf-v2/container/socket-broker-restricted.py socket-broker.py 55dfa0c515e69c01375f926f9de8dfa952cc040d
download support/invoice-pdf-v2/container/bambodia-invoice-renderer.service bambodia-invoice-renderer.service 5a6e225bf883c5e823b3735bf345e6b38bb88a5a
download support/invoice-pdf-v2/container/runtime-directory.sh runtime-directory.sh 477974cc0f9e10a7e46c883f7e8b93769ce3c5be
bash -n "$STAGE/runtime-directory.sh"
download app/Support/Invoices/InvoicePdfSocketClient.php InvoicePdfSocketClient.php 03b52818d35c5d88e3377d1744b57ba9c58878b8
download support/invoice-pdf-v2/container/socket-smoke.php socket-smoke.php 5d652a9633a552ff354686a4143b1168537f7acb
python3 -I - "$STAGE/socket-broker.py" <<'PY'
import ast,sys,pathlib
ast.parse(pathlib.Path(sys.argv[1]).read_text())
PY
"$PHP" -l "$STAGE/InvoicePdfSocketClient.php"
"$PHP" -l "$STAGE/socket-smoke.php"
install -d -o root -g 62000 -m 0750 "$ROOT"
INSTALLED_ROOT=1
# Broker bind mount must be readable inside the container (GID 62000).
install -o root -g 62000 -m 0440 "$STAGE/socket-broker.py" "$ROOT/socket-broker.py"
install -o root -g 62000 -m 0440 "$STAGE/InvoicePdfSocketClient.php" "$ROOT/InvoicePdfSocketClient.php"
install -o root -g 62000 -m 0440 "$STAGE/socket-smoke.php" "$ROOT/socket-smoke.php"
install -o root -g root -m 0700 "$STAGE/runtime-directory.sh" "$ROOT/runtime-directory.sh"
install -o root -g root -m 0644 "$STAGE/bambodia-invoice-renderer.service" "$UNIT"
INSTALLED_UNIT=1
systemd-analyze verify "$UNIT"
systemctl daemon-reload
SOCKET=/run/bambodia-invoice-renderer/ipc/render.sock
check() {
  for i in $(seq 1 50); do
    test -S "$SOCKET" && break
    sleep .2
  done
  systemctl is-active --quiet "$SERVICE"
  # Inspect effective permissions AFTER systemd launches the main process.
  stat -c 'RUNTIME_PATH=%n UID=%u GID=%g MODE=%a' /run/bambodia-invoice-renderer /run/bambodia-invoice-renderer/ipc "$SOCKET"
  test "$(stat -c '%u:%g:%a' /run/bambodia-invoice-renderer)" = 0:62000:710
  test "$(stat -c '%u:%g:%a' /run/bambodia-invoice-renderer/ipc)" = 65532:62000:710
  test "$(stat -c '%u:%g:%a' "$SOCKET")" = 65532:62000:660
  echo "EFFECTIVE_RUNTIME_PERMISSIONS=PASS"
  setpriv --reuid=62000 --regid=62000 --clear-groups --no-new-privs \
    python3 -I - "$SOCKET" <<'PY'
import socket,sys
try:
    with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as s:
        s.settimeout(2)
        s.connect(sys.argv[1])
        s.shutdown(socket.SHUT_WR)
        with s.makefile("rb") as f:
            assert f.read(5)==b"\x01\x00\x00\x00\x00"
except OSError as e:
    print("AUTHORIZED_PEER_CONNECT_ERRNO="+str(e.errno),flush=True)
    raise SystemExit(1)
print("AUTHORIZED_PEER_CONNECT=PASS")
PY
  # A process with the socket group but wrong UID must still be rejected.
  setpriv --reuid=65534 --regid=62000 --clear-groups --no-new-privs \
    python3 -I - "$SOCKET" <<'PY'
import socket,sys
with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as s:
    s.settimeout(2)
    s.connect(sys.argv[1])
    try:
        data=s.recv(1)
    except ConnectionResetError:
        data=b""
    assert data==b""
print("WRONG_UID_REJECTED=PASS")
PY
  if setpriv --reuid=1000 --regid=1000 --init-groups --no-new-privs test -w "$SOCKET"; then
    echo "BLOCKER=SHARED_PHP_SOCKET_ACCESS"; exit 1
  fi
  setpriv --reuid=62000 --regid=62000 --clear-groups --no-new-privs \
    env -i PATH=/usr/bin:/bin HOME=/tmp "$PHP" -r '
      $s=@stream_socket_client("unix://".$argv[1],$errno,$error,2);
      if($s===false){echo "PHP_CONNECT_ERRNO=".(int)$errno."\n";exit(1);}
      stream_socket_shutdown($s,STREAM_SHUT_WR);
      stream_set_timeout($s,2);
      fclose($s);
      echo "PHP_CONNECT=PASS\n";
    ' "$SOCKET"
  setpriv --reuid=62000 --regid=62000 --clear-groups --no-new-privs \
    env -i PATH=/usr/bin:/bin HOME=/tmp "$PHP" "$ROOT/socket-smoke.php" "$SOCKET" "${DIGESTS[0]}" "${DIGESTS[1]}"
}
if ! systemctl start "$SERVICE"; then
  echo "RENDERER_STARTUP=FAILED"
  systemctl show "$SERVICE" -p Result -p ExecMainCode -p ExecMainStatus --no-pager
  journalctl -u "$SERVICE" -n 15 --no-pager -o short-iso
  exit 1
fi
check
echo "RESTRICTED_RENDERER_START=PASS"
# Restart only the newly installed renderer, not Docker or existing services.
if ! systemctl restart "$SERVICE"; then
  echo "RENDERER_RESTART=FAILED"
  systemctl show "$SERVICE" -p Result -p ExecMainCode -p ExecMainStatus --no-pager
  journalctl -u "$SERVICE" -n 15 --no-pager -o short-iso
  exit 1
fi
check
echo "RESTRICTED_RENDERER_RESTART=PASS"
echo "SHARED_PHP_RENDERER_ACCESS=DENIED"
# Deliberately leave disabled at boot until application composition is approved.
test "$(systemctl is-enabled "$SERVICE" || true)" = disabled
SUCCESS=1
echo "RENDERER_SERVICE=ACTIVE"
echo "RENDERER_BOOT_ENABLEMENT=DISABLED"
echo "PRODUCTION_APP_FILES_MODIFIED=0"
echo "DATABASE_WRITES=0"
echo "FEATURE_FLAGS_CHANGED=0"
echo "APPLICATION_WORKER_DEPLOYED=NO"
echo "PHASE5C4B_RESTRICTED_RUNTIME=PASS"
