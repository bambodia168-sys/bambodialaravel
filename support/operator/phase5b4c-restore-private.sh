#!/usr/bin/env bash
# Private restore only. Invoked inside unshared mount, network and PID namespaces.
set -Eeuo pipefail
set +x
umask 077
stage=ENTRY
trap 'rc=$?; printf "PRIVATE_RESTORE_STAGE=%s\nPRIVATE_RESTORE_STAGE_EXIT=%s\n" "$stage" "$rc" >&2' ERR
[[ $# == 7 && $$ == 1 && $(ip -o link show | wc -l) == 1 ]]
printf 'PRIVATE_RESTORE_NAMESPACE_GUARD=PASS\n'
run=$1; uid=$2; backup=$3; key=$4; db=$5; charset=$6; collation=$7
stage=RUN_PATH
[[ "$run" =~ ^/var/tmp/bambodia-phase5b4c-restore\.[a-z0-9_]{8}$ ]]
[[ -d "$run" && ! -L "$run" && "$(realpath -- "$run")" == "$run" ]]
[[ "$(stat -c '%u:%a' -- "$run")" == "0:711" ]]
stage=ISOLATED_UID
[[ "$uid" =~ ^62[0-9]{3}$ ]]
stage=DATABASE_NAME
[[ "$db" =~ ^[A-Za-z0-9_-]+$ ]]
stage=CHARACTER_SET
[[ "$charset" =~ ^[A-Za-z0-9_]+$ ]]
stage=COLLATION
[[ "$collation" =~ ^[A-Za-z0-9_]+$ ]]
printf 'PRIVATE_RESTORE_ENTRY_VALIDATION=PASS\n'
stage=MOUNT_ISOLATION
mount --make-rprivate /
for target in /www/wwwroot /tmp /www/server/data /www/server/mysql/data /run; do
  if [[ -d "$target" ]]; then mount -t tmpfs -o mode=1777,nosuid,nodev tmpfs "$target"; fi
done
[[ $(ip -o link show | wc -l) == 1 ]]
base=/www/server/mysql
private="$run/mysql"; data="$private/data"; sock="$private/mysql.sock"
stage=PRIVATE_DATA_DIRECTORY
[[ -d "$private" && ! -L "$private" && ! -e "$data" && ! -e "$sock" ]]
[[ "$(realpath -- "$private")" == "$private" && "$(stat -c '%u:%a' -- "$private")" == "$uid:700" ]]
asqa=(setpriv --reuid="$uid" --regid="$uid" --clear-groups --no-new-privs env -i PATH=/usr/bin:/bin HOME="$data")
stage=INITIALIZE
"${asqa[@]}" mkdir -m 700 "$data"
"${asqa[@]}" "$base/bin/mysqld" --no-defaults --basedir="$base" --datadir="$data" --initialize-insecure --log-error="$private/init.log"
stage=START_SERVER
"${asqa[@]}" "$base/bin/mysqld" --no-defaults --basedir="$base" --datadir="$data" --socket="$sock" --pid-file="$data/server.pid" --log-error="$data/server.log" --skip-networking --mysqlx=OFF --skip-log-bin --event-scheduler=OFF --local-infile=OFF --secure-file-priv="$data" --tmpdir="$data" --innodb-buffer-pool-size=128M &
pid=$!
trap 'kill -TERM "$pid" 2>/dev/null || true; wait "$pid" || true' EXIT
stage=CLIENT_OPTIONS
clientenv=(env -i PATH=/usr/bin:/bin HOME="$private" MYSQL_TEST_LOGIN_FILE="$private/absent-login.cnf" LC_ALL=C)
clienthelp=$("${clientenv[@]}" "$base/bin/mysql" --no-defaults --help)
nologin=()
if [[ "$clienthelp" == *--no-login-paths* ]]; then nologin+=(--no-login-paths); fi
client=("${clientenv[@]}" "$base/bin/mysql" --no-defaults "${nologin[@]}" --protocol=SOCKET --socket="$sock" -uroot --batch --raw --skip-column-names --local-infile=0)
stage=WAIT_SERVER
ready=no
for _ in $(seq 1 60); do
  if "${client[@]}" -e 'SELECT 1' >/dev/null 2>&1; then ready=yes; break; fi
  kill -0 "$pid"; sleep 1
done
[[ "$ready" == yes ]]
printf 'PRIVATE_RESTORE_SERVER_READY=PASS\n'
stage=CREATE_PRIVATE_SCHEMA
"${client[@]}" -e "CREATE DATABASE \`$db\` CHARACTER SET $charset COLLATE $collation"
stage=IMPORT_ENCRYPTED_DUMP
openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass "file:$key" -in "$backup" |
    "${client[@]}" --binary-mode "$db"
printf 'PRIVATE_RESTORE_IMPORT=PASS\n'
stage=VERIFY_PRIVATE_SCHEMA
"${client[@]}" "$db" <"$run/verify.sql" >"$run/restored.tsv"
