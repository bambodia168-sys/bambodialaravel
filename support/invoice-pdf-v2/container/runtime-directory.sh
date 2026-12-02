#!/bin/bash
# Root-managed volatile socket directory. Never rely on systemd resolving GID62000.
set -Eeuo pipefail
umask 077
test "$EUID" = 0
ROOT=/run/bambodia-invoice-renderer
IPC="$ROOT/ipc"
SOCK="$IPC/render.sock"
MARKER="$ROOT/.restricted-service"
case "${1:-}" in
 start)
   test ! -e "$ROOT" && test ! -L "$ROOT"
   test -z "$(docker ps -aq --filter 'name=^/bambodia-invoice-renderer$')"
   mkdir -m 0700 "$ROOT"
   # Mark only a directory created by this service, before exposing traversal.
   printf '%s\n' 'bambodia-restricted-renderer-v1' >"$MARKER"
   chown root:62000 "$ROOT"
   chmod 0710 "$ROOT"
   install -d -o 65532 -g 62000 -m 0710 "$IPC"
   test "$(stat -c '%u:%g:%a' "$ROOT")" = 0:62000:710
   test "$(stat -c '%u:%g:%a' "$IPC")" = 65532:62000:710
   ;;
 stop)
   if test ! -e "$ROOT" && test ! -L "$ROOT"; then exit 0; fi
   test -d "$ROOT" && test ! -L "$ROOT"
   test -f "$MARKER" && test ! -L "$MARKER"
   test "$(stat -c '%u:%a' "$MARKER")" = 0:600
   grep -Fxq bambodia-restricted-renderer-v1 "$MARKER"
   # --rm may take a moment after the container's foreground process exits.
   for n in $(seq 1 50); do
     test -z "$(docker ps -aq --filter 'name=^/bambodia-invoice-renderer$')" && break
     sleep .1
   done
   test -z "$(docker ps -aq --filter 'name=^/bambodia-invoice-renderer$')"
   if test -e "$IPC" || test -L "$IPC"; then
     test -d "$IPC" && test ! -L "$IPC"
     if test -e "$SOCK" || test -L "$SOCK"; then
       test -S "$SOCK" && test ! -L "$SOCK"
       test "$(stat -c '%u:%g:%a' "$SOCK")" = 65532:62000:660
       rm -- "$SOCK"
     fi
     rmdir -- "$IPC"
   fi
   rm -- "$MARKER"
   rmdir -- "$ROOT"
   ;;
 *) exit 2;;
esac
