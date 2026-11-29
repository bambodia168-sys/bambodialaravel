#!/usr/bin/env bash
# Actual loopback HTTP concurrency; disposable runtime only. No deployment.
set -Eeuo pipefail
set +x
umask 077
LIVE=/www/wwwroot/bambodia-staging-qa
PHP=/www/server/php/85/bin/php
REPO=bambodia168-sys/bambodialaravel
RELEASE=f0821d8a4f9fc048861ad8070c2fae9fa5e0c10a
BASE_RELEASE=fe0293d18f10472b1b94aead5c155024de420fbc
CONTROLLER=app/Http/Controllers/Api/BambodiaMcpController.php
CONTROLLER_BLOB=97996e712c04b1cabe2647aecedd56e64f5dcd8c
AUDIT=app/Models/AuditEvent.php
AUDIT_LIVE=39b2103391358fcb8bf03af677beb08840fb3cab
AUDIT_BASE=4812c5d412c4711e37237d4e2f83bf0daf98657a
AUDIT_CANDIDATE=222c062af9d8b3860d6abf3e321fcc563b6ede20
HARNESS_BLOB=23354ffe46971819cf442d2bf977fe0ebeab7465
RACE_BLOB=abdf60b655f949bb00fbe81434c08c66fcc67d19
AUDIT_PATCH_BLOB=953dcdb83558a20889f74f33fab16b4db5aa84fd
MYSQL_BASE=/www/server/mysql
TRAIT_BLOB=d499a147f1c670a90456c1aa36f6bd18207cf311
DIAGNOSTICS_BLOB=d398a384edf331c58fb928531d1a6abc6e51cefd
CURL_CHECK_BLOB=2b73864366b7ee30df24f617e4a9477f63fa4cdf
ROUTER_BLOB=ba0780f9b82671c6b35f9ca5a5de49f0347fe44b
GENERATOR_BLOB=cdc9bde1eaa4bae7b2ef0d29da510d7a11c9db4b
APPROVED_STAGE=/var/tmp/bambodia-phase4f7a-review.oMzjSQ8L
APPROVED_MANIFEST=5f7dd732b6ec9369a87f94ebd6a5b8fd7476d2d8f9c28aaccc2db152bfeb3af0
APPROVED_CONTROLLER=ac5287b70324c7489118e673e2bd423321ae482f
APPROVED_AUDIT=0810fe806acb82e010994eeb76f95c8103281c5c
FILES=(
  'app/Models/MarketplaceInvoiceDocument.php|-|90d0f561435a817ff12553acba9f2df1f3e02ab4'
  'app/Models/MarketplaceInvoiceNumberReservation.php|-|85c6148f94ab807d251458e317c43aeb2767e3b2'
  'app/Models/MarketplaceInvoiceOutbox.php|-|30b8c67fd7271ebc76cbb9881a3587202bdc0e0e'
  'app/Models/MarketplaceInvoiceSnapshot.php|-|5ec390825d8b8a5361e23220e07fc832b5247a4d'
  'app/Models/MarketplaceInvoiceVoid.php|-|8a15171804f557bc06acf7a28a57f6ede15bc212'
  'app/Policies/MarketplaceInvoicePolicy.php|3f16123ee1794933dbca1a7ada4a54fb2e052fad|c1b79b339e4556e8721e748ebfc90335f66ebb1f'
  'app/Support/Invoices/InvoiceDeliveryCopy.php|-|b87ed4a830c3039de2e0a750a56a67b77cc30bce'
  'app/Support/Invoices/InvoiceDeliveryService.php|-|0acdea1c637faaceaabaa387bf07347a6cab5f54'
  'app/Support/Invoices/InvoiceDraftService.php|86e043a56bf764952f7d6cf1988b3b7088fc3b09|278224028cddcc47f3bbf0e3a38fa5c167b8c0bf'
  'app/Support/Invoices/InvoiceLifecycleService.php|-|cd45a576bcc9ef5e35ef4c2b7f3677210d44fe96'
  'app/Support/Invoices/InvoiceNumberAllocator.php|-|d9a3e504ad376b051453938cb124ca4c69da4d8f'
  'app/Support/Invoices/InvoicePdfRecovery.php|-|2fe53e836ec6a58e9b8217971752024f598328c0'
  'app/Support/Invoices/InvoicePdfRenderer.php|-|b48135b6c27ea8b5d2ecb021ea9febb60c33f002'
  'app/Support/Invoices/InvoicePdfService.php|-|34ced056f8389e41eb4b997dd635ed9b74320903'
  'app/Support/Invoices/InvoicePdfStorage.php|-|8d5ea133e51fcfedac9d55434c0e5076305e42cc'
  'app/Support/Invoices/InvoiceSourceState.php|-|9497145a212181a4df8dd60939e8fb58ed0a7289'
  'app/Support/Invoices/InvoiceVoidService.php|-|c6832a16e630a4c6b4fcd4e41567955b3115cf7c'
  'app/Support/Invoices/IssuedInvoiceDocumentReader.php|-|87c40423651383004773946a5ef04aac0b438ca5'
  'app/Support/Invoices/MultilingualInvoicePdfRenderer.php|-|63dc3476d6e9942efb6c28c856f921f1d6e40f2a'
  'app/Support/Mcp/InvoiceLifecycleTools.php|-|48709f9e0c25cac320f264344c539e35bc064bd2'
  'config/filesystems.php|ae9bb28d58c640b1048e4edfcdeb2e7d5706124e|ae19314af819979153f836fbd482c535bba527de'
  'config/invoice_lifecycle.php|-|4ec7e3abf85bf458378d2dbb63e3abd592a7a72d'
  'database/migrations/2026_11_29_120000_create_invoice_lifecycle_foundation.php|-|35b6df2e55c08c78785c36e3f50d9ce48f3e1d00'
)
PATCHES=(
  'support/bambodia-mcp-stage-advanced-content.py|3576045f430e59b61e88870c33e80e3d448f1343'
  'support/bambodia-mcp-stage-commerce-read.py|f3da978caeef2f94ea3fa5b7718d5f1a2f1969f2'
  'support/bambodia-mcp-stage-invoice-lifecycle.py|43305124f84e22c2b2c24f9f1e9256f885ad0788'
  'support/bambodia-mcp-stage-invoice-read.py|f609302a172c8bd2bb23a92706e10b47adfe8f9c'
  'support/bambodia-mcp-stage-invoice-write.py|e546fd64a5b21f8ef8aa596c9f0796b3cdd2ef2f'
  'support/bambodia-mcp-stage-operational-tools.py|f56df5d0a9752480adf5e43be5524bba79b46d1a'
  'support/bambodia-mcp-stage-project-read.py|d3eb5e727c8357a320d48c27279ff1af4b09cc80'
  'support/bambodia-mcp-stage-project-write.py|b987de1ae5e3c7986df16abb66d4d4315eeafd4c'
)
fail(){ echo "PHASE4F8A_BLOCKED=$*" >&2; exit 1; }
[[ $(id -u) == 0 ]] || fail ROOT_REQUIRED
[[ -x "$PHP" ]] || fail PHP85_MISSING
for cmd in git curl python3 sha256sum realpath stat find openssl unshare mount setpriv getent cmp; do command -v "$cmd" >/dev/null || fail "MISSING_$cmd"; done
check_blob(){
  local file=$1 expected=$2 got
  [[ -f "$file" && ! -L "$file" ]] || fail "MISSING_OR_SYMLINK_$file"
  got=$(git hash-object --no-filters "$file")
  if [[ "$got" != "$expected" ]]; then
    echo "SOURCE_DRIFT=$file expected=$expected actual=$got" >&2
    fail SOURCE_DRIFT_REVIEW_REQUIRED
  fi
}
download(){
  local path=$1 blob=$2 dest=$3
  mkdir -p "$(dirname "$dest")"
  curl -fLsS --retry 3 --connect-timeout 15 --max-time 120 "https://raw.githubusercontent.com/$REPO/$RELEASE/$path" -o "$dest"
  check_blob "$dest" "$blob"
}
verify_live(){
  [[ -d "$LIVE" && ! -L "$LIVE" && $(realpath "$LIVE") == "$LIVE" && -f "$LIVE/artisan" ]] || fail LIVE_PATH_CHANGED
  check_blob "$LIVE/$CONTROLLER" "$CONTROLLER_BLOB"
  check_blob "$LIVE/app/Support/Mcp/OperationalReadTools.php" 040bd589cf03c6d6c2d51a2fc42e9fd334ff1311
  check_blob "$LIVE/app/Support/Mcp/AdvancedContentTools.php" 96ba1240af97e557d9345847b3b58d1ecf2b788a
  check_blob "$LIVE/database/migrations/2026_11_28_080000_add_description_to_media_assets.php" b96cedca6729eaf36c1d30d0a598c589410955be
  check_blob "$LIVE/app/Support/Mcp/CommerceReadTools.php" a9e5cf8e596769ca0cc90f9ca6ee4721710b9d5c
  check_blob "$LIVE/app/Support/Mcp/ProjectReadTools.php" 84036ebe85a7c906911a343720dc8b5e43b6e1b2
  check_blob "$LIVE/app/Support/Mcp/ProjectStateVersion.php" 40159625dff463d6911e9f61cfe542dd61b05497
  check_blob "$LIVE/app/Support/Mcp/ProjectWriteTools.php" 7c31cf5acd15669a2fbf5b718d13298fdb34ca4c
  check_blob "$LIVE/database/migrations/2026_11_28_100000_create_mcp_project_operations.php" 982b0ca4816ffe5ae69b1961c34c18fa276bc08f
  check_blob "$LIVE/$AUDIT" "$AUDIT_LIVE"
  local record path base candidate
  for record in "${FILES[@]}"; do
    IFS='|' read -r path base candidate <<< "$record"
    if [[ "$base" == - ]]; then
      [[ ! -e "$LIVE/$path" && ! -L "$LIVE/$path" ]] || fail "UNEXPECTED_LIVE_ADDITION_$path"
    else check_blob "$LIVE/$path" "$base"; fi
  done
  check_blob "$LIVE/app/Support/Mcp/InvoiceReadTools.php" 3a1830746923cc7a78a20970143a57ec87119e05
  check_blob "$LIVE/app/Support/Mcp/InvoiceWriteTools.php" 259f8cfe1c60d261584199cf6483c57fa5636ccc
  check_blob "$LIVE/routes/web.php" d622b26ff1dffaee4620f1c3ed59432d4d5384f3
  check_blob "$LIVE/database/migrations/2026_11_28_120000_create_marketplace_invoice_foundation.php" c70ab314663276fa5a715513f7576068835461df
  check_blob "$LIVE/app/Http/Middleware/AuthenticateMcpToken.php" a1121c7c33e04a854dee24f12673d773b6caaaba
  check_blob "$LIVE/app/Support/Mcp/McpAccessGrant.php" f2aad9c181ad83557a07931f1a2c720a7f7c588a
  check_blob "$LIVE/app/Support/Mcp/McpResource.php" cc44dc7a22f2eb0e780f4c568bc01578c7dbf479
  check_blob "$LIVE/app/Support/Mcp/BambodiaPassportAccessToken.php" efe76294baf83b71cd477943bec261d617703306
  check_blob "$LIVE/app/Http/Middleware/RequireMcpOAuthResource.php" ae8922d4a1a82a5dabf11df4877d5aab8fb8093d
  check_blob "$LIVE/app/Http/Middleware/EnsureMcpOAuthConsentAdmin.php" 641e625f4a12765a3e8da54916235ccb7b337835
  check_blob "$LIVE/app/Http/Controllers/Api/BambodiaOAuthRegisterController.php" 290f3d66998315235c9c6350e3b878d458344331
  check_blob "$LIVE/config/mcp.php" 215d9b15714e0a6b687191bdab44af54ace10450

}
accept(){
  [[ $# == 1 ]] || fail ACCEPT_REQUIRES_PINNED_PACKAGE_DIRECTORY
  local stage="$APPROVED_STAGE" reviewed="$APPROVED_MANIFEST" pkg evidence run uid key composer_hash lock_hash record path base candidate reproduced
  pkg=$(realpath "$1")
  [[ "$pkg" =~ ^/var/tmp/bambodia-phase4f8a-package\.[A-Za-z0-9]+$ && $(stat -c "%u:%a" "$pkg") == 0:700 ]] || fail UNSAFE_PACKAGE
  check_blob "$pkg/support/operator/BambodiaPhase4F8AHttpConcurrency.php" "$TRAIT_BLOB"
  check_blob "$pkg/support/operator/bambodia-phase4f8a-curl-check.php" "$CURL_CHECK_BLOB"
  check_blob "$pkg/support/operator/bambodia-phase4f8a-http-router.php" "$ROUTER_BLOB"
  check_blob "$pkg/support/operator/bambodia-phase4f8a-http-diagnostics.php" "$DIAGNOSTICS_BLOB"
  check_blob "$pkg/support/operator/bambodia-phase4f8a-generate.py" "$GENERATOR_BLOB"
  evidence=$(mktemp -d /var/tmp/bambodia-phase4f8a-evidence.XXXXXXXX)
  echo "EVIDENCE=$evidence"
  [[ "$stage" =~ ^/var/tmp/bambodia-phase4f7a-review\.[A-Za-z0-9]+$ && -d "$stage" && ! -L "$stage" && $(stat -c '%u:%a' "$stage") == 0:700 ]] || fail UNSAFE_STAGE
  [[ "$reviewed" =~ ^[a-f0-9]{64}$ && $(sha256sum "$stage/manifest.sha256"|cut -d' ' -f1) == "$reviewed" ]] || fail REVIEWED_MANIFEST_MISMATCH
  [[ -z $(find "$stage/source" "$stage/candidate" "$stage/verified" -type l -print -quit) ]] || fail STAGED_SYMLINK
  (cd "$stage"; find source candidate verified -type f -print0 | sort -z | xargs -0 sha256sum | cmp -s - manifest.sha256) || fail STAGED_FILE_SET_OR_CONTENT_DRIFT
  [[ $(wc -l < "$stage/manifest.sha256") == 713 ]] || fail MANIFEST_COUNT
  check_blob "$stage/candidate/$CONTROLLER" "$APPROVED_CONTROLLER"
  check_blob "$stage/candidate/$AUDIT" "$APPROVED_AUDIT"
  verify_live
  (cd "$LIVE"; sha256sum --check --status "$stage/verified/live-source.sha256") || fail LIVE_SOURCE_DRIFT
  check_blob "$stage/source/$CONTROLLER" "$CONTROLLER_BLOB"
  check_blob "$stage/source/$AUDIT" "$AUDIT_LIVE"
  check_blob "$stage/source/tests/Feature/BambodiaPhase4F7AIsolatedOAuthTest.php" "$HARNESS_BLOB"
  check_blob "$stage/source/support/phase4f7a-adapter-races.php" "$RACE_BLOB"
  check_blob "$stage/verified/audit.py" "$AUDIT_PATCH_BLOB"
  for record in "${FILES[@]}"; do
    IFS='|' read -r path base candidate <<< "$record"
    check_blob "$stage/candidate/$path" "$candidate"
    if [[ "$base" == - ]]; then [[ ! -e "$stage/source/$path" ]] || fail BASELINE_ADDITION; else check_blob "$stage/source/$path" "$base"; fi
  done
  for record in "${PATCHES[@]}"; do
    IFS='|' read -r path candidate <<< "$record"; check_blob "$stage/verified/$(basename "$path")" "$candidate"
  done
  reproduced=$(mktemp -d "$evidence/recheck.XXXXXXXX")
  PYTHONDONTWRITEBYTECODE=1 python3 "$stage/verified/bambodia-mcp-stage-invoice-lifecycle.py" --source "$stage/source/$CONTROLLER" --output "$reproduced/controller.php"
  python3 "$stage/verified/audit.py" "$stage/verified/audit-base.php" "$stage/source/$AUDIT" "$stage/verified/audit-candidate.php" "$reproduced/audit.php"
  cmp -s "$reproduced/controller.php" "$stage/candidate/$CONTROLLER" || fail CONTROLLER_REPRODUCTION_MISMATCH
  cmp -s "$reproduced/audit.php" "$stage/candidate/$AUDIT" || fail AUDIT_REPRODUCTION_MISMATCH
  rm -- "$reproduced/controller.php" "$reproduced/audit.php"; rmdir "$reproduced"
  [[ -x "$MYSQL_BASE/bin/mysqld" && -x "$MYSQL_BASE/bin/mysql" ]] || fail PRIVATE_MYSQL_BINARY_MISSING
  "$PHP" -r 'exit(PHP_VERSION_ID>=80500 && extension_loaded("pdo_sqlite") && extension_loaded("pdo_mysql") && extension_loaded("openssl") && extension_loaded("curl") ? 0 : 1);' || fail PHP_EXTENSIONS
  "$PHP" "$pkg/support/operator/bambodia-phase4f8a-curl-check.php" || fail HTTP_CURL_COMPATIBILITY
  [[ -f /usr/bin/composer && ! -L /usr/bin/composer ]] || fail COMPOSER_PHP_ENTRY_MISSING
  "$PHP" -r 'exit(preg_match("/(?:\A|\n)<\?php\b/",file_get_contents("/usr/bin/composer",false,null,0,1024))?0:1);' || fail COMPOSER_NOT_PHP
  command -v ip >/dev/null || fail IP_COMMAND_MISSING
  # Use a numeric ephemeral UID/GID without creating a host account.
  uid=62000
  while getent passwd "$uid" >/dev/null || getent group "$uid" >/dev/null; do uid=$((uid+1)); [[ "$uid" -lt 63000 ]] || fail NO_UNUSED_UID; done
  run=$(mktemp -d /var/tmp/bambodia-phase4f8a-runtime.XXXXXXXX)
  cleanup(){
    local rc=$1 runtime=$2
    trap - EXIT
    if [[ ! "$runtime" =~ ^/var/tmp/bambodia-phase4f8a-runtime\.[A-Za-z0-9]+$ || -L "$runtime" ]]; then
      echo "ISOLATED_RUNTIME_AND_EPHEMERAL_KEYS_REMOVED=NO" >&2
      exit 1
    fi
    if [[ -e "$runtime" ]]; then
      if ! rm -rf --one-file-system -- "$runtime"; then
        echo "ISOLATED_RUNTIME_AND_EPHEMERAL_KEYS_REMOVED=NO" >&2
        exit 1
      fi
    fi
    if [[ -e "$runtime" || -L "$runtime" ]]; then
      echo "ISOLATED_RUNTIME_AND_EPHEMERAL_KEYS_REMOVED=NO" >&2
      exit 1
    fi
    if [[ "$rc" != 0 ]]; then echo "HTTP_BEARER_ACCEPTANCE=FAILED_OR_BLOCKED"; fi
    echo "ISOLATED_RUNTIME_AND_EPHEMERAL_KEYS_REMOVED=YES"
    exit "$rc"
  }
  # Capture the path now; accept() locals are out of scope at shell EXIT.
  trap 'cleanup "$?" '"$(printf '%q' "$run")" EXIT
  echo "ISOLATED_RUNTIME=$run"
  cp -a "$stage/source/." "$run/"
  mkdir -p "$run"/{bootstrap/cache,storage/app/private,storage/app/public,storage/framework/cache/data,storage/framework/sessions,storage/framework/views,storage/logs,public,.composer-home,.composer-cache,.mask,mysql}
  key="base64:$(openssl rand -base64 32)"
  composer_hash=$(git hash-object "$run/composer.json")
  lock_hash=$(sha256sum "$run/composer.lock"|cut -d' ' -f1)
  chown -hR "$uid:$uid" "$run"
  # Always mount-isolate live webroot and common database sockets. PHP tests
  # additionally run without network. No weaker fallback if unshare fails.
  isolated(){
    local network=$1 mode=$2 db=$3; shift 3
    local flags=(--mount --pid --fork --kill-child --mount-proc)
    [[ "$network" == off ]] && flags+=(--net)
    unshare "${flags[@]}" bash -c '
      set -Eeuo pipefail
      run=$1; uid=$2; key=$3; mode=$4; php=$5; db=$6; mysqlbase=$7; shift 7
      mount --make-rprivate /
      if [[ "$mode" == candidate && "$db" == mysql ]]; then
        [[ $(ip -o link show | wc -l) == 1 ]] || exit 96
        ip link set lo up
        [[ $(ip -o link show | wc -l) == 1 && -z $(ip route show default) ]] || exit 97
      fi
      for target in /www/wwwroot /tmp /www/server/data /www/server/mysql/data /run; do
        if [[ -d "$target" ]]; then mount -t tmpfs -o mode=1777,nosuid,nodev tmpfs "$target"; fi
      done
      cd "$run"
      exec setpriv --reuid="$uid" --regid="$uid" --clear-groups --no-new-privs env -i PATH=/usr/bin:/bin HOME="$run" \
       APP_ENV=testing APP_DEBUG=false APP_URL=https://bambodia.com APP_KEY="$key" \
       BAMBODIA_MCP_ENABLED=false BAMBODIA_MCP_WRITES_ENABLED=false DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= \
       CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync MAIL_MAILER=array FILESYSTEM_DISK=local LOG_CHANNEL=stderr \
       COMPOSER_HOME="$run/.composer-home" COMPOSER_CACHE_DIR="$run/.composer-cache" COMPOSER_NO_INTERACTION=1 QA_PHASE4_MODE="$mode" \
       QA_PHASE4F7A_ISOLATED=1 QA_PHASE4F7A_DB="$db" QA_PHASE4F8A_HTTP=1 INVOICES_ENABLED=false INVOICES_DRAFT_WRITES_ENABLED=false \
       bash "$run/qa-isolated-db.sh" "$db" "$mysqlbase" "$php" "$@"
    ' _ "$run" "$uid" "$key" "$mode" "$PHP" "$db" "$MYSQL_BASE" "$@"
  }
  cat >"$run/qa-isolated-db.sh" <<'DBSH'
#!/usr/bin/env bash
set -Eeuo pipefail
set +x
umask 077
db=$1; mysqlbase=$2; php=$3; shift 3
if [[ "$db" == sqlite ]]; then exec "$php" "$@"; fi
[[ "$db" == mysql && "$QA_PHASE4F7A_ISOLATED" == 1 && "$APP_ENV" == testing ]] || exit 91
[[ "$PWD" =~ ^/var/tmp/bambodia-phase4f8a-runtime\.[A-Za-z0-9]+$ ]] || exit 92
# A completely new private InnoDB instance for every PHPUnit invocation.
# No default config, network listener, shared data, password or production socket.
base="$PWD/mysql"; data="$base/data"; sock="$base/mysql.sock"
[[ -d "$base" && ! -L "$base" && ! -e "$data" && ! -e "$sock" ]] || exit 93
mkdir -m 700 "$data"
pid=
cleanup_db(){
  rc=$?
  trap - EXIT
  if [[ -n "$pid" ]]; then kill -TERM "$pid" 2>/dev/null || true; wait "$pid" || true; fi
  rm -rf --one-file-system -- "$data"
  rm -f -- "$sock" "$base/mysqld.pid" "$base/mysqlx.sock" "$base/mysql.sock.lock" "$base/mysqlx.sock.lock"
  exit "$rc"
}
trap cleanup_db EXIT
"$mysqlbase/bin/mysqld" --no-defaults --basedir="$mysqlbase" --datadir="$data" --initialize-insecure --log-error="$base/init.log"
"$mysqlbase/bin/mysqld" --no-defaults --basedir="$mysqlbase" --datadir="$data" --socket="$sock" \
  --pid-file="$base/mysqld.pid" --log-error="$base/server.log" --skip-networking --mysqlx=OFF --skip-log-bin \
  --tmpdir="$base" --innodb-buffer-pool-size=128M --performance-schema=ON &
pid=$!
ready=no
for _ in $(seq 1 60); do
  if "$mysqlbase/bin/mysql" --no-defaults --protocol=SOCKET --socket="$sock" -uroot -Nse 'SELECT 1' >/dev/null 2>&1; then ready=yes; break; fi
  kill -0 "$pid" || exit 94
  sleep 1
done
[[ "$ready" == yes ]] || exit 95
"$mysqlbase/bin/mysql" --no-defaults --protocol=SOCKET --socket="$sock" -uroot <<'SQL'
CREATE DATABASE bambodia_invoice_oauthqa CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'invoice_qa'@'localhost' IDENTIFIED BY '';
GRANT ALL PRIVILEGES ON bambodia_invoice_oauthqa.* TO 'invoice_qa'@'localhost';
SQL
export DB_CONNECTION=mysql DB_DATABASE=bambodia_invoice_oauthqa DB_HOST=localhost DB_SOCKET="$sock" DB_USERNAME=invoice_qa DB_PASSWORD= DB_URL=
"$php" "$@"
DBSH
  chmod 700 "$run/qa-isolated-db.sh"
  chown "$uid:$uid" "$run/qa-isolated-db.sh"
  echo "=== Install locked dev dependencies in private runtime ==="
  isolated on baseline sqlite -d include_path=/usr/share/php:. /usr/bin/composer install --no-scripts --no-plugins --prefer-dist --no-interaction --no-progress >"$evidence/composer-qa.log" 2>&1 || fail PRIVATE_COMPOSER_INSTALL
  [[ $(git hash-object "$run/composer.json") == "$composer_hash" && $(sha256sum "$run/composer.lock"|cut -d' ' -f1) == "$lock_hash" ]] || fail COMPOSER_LOCK_DRIFT
  [[ -f "$run/vendor/bin/phpunit" ]] || fail PHPUNIT_MISSING
  echo "=== Check isolated runtime before generating keys ==="
  isolated off baseline sqlite -r '
    require "vendor/autoload.php"; $app=require "bootstrap/app.php";
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if (config("database.default")!=="sqlite" || config("database.connections.sqlite.database")!==":memory:" ||
        app()->environment()!=="testing" || config("mcp.production_enabled")!==false ||
        config("mcp.production_writes_enabled")!==false || config("mail.default")!=="array" ||
        \App\Support\Mcp\McpResource::uri()!=="https://bambodia.com/mcp") exit(9);
    echo "ISOLATED_SQLITE_MEMORY_AND_DISABLED_MCP=PASS\n";
  '
  isolated off baseline sqlite artisan passport:keys --no-interaction --no-ansi >"$evidence/keys-qa.log" 2>&1 || fail EPHEMERAL_PASSPORT_KEYS
  [[ -s "$run/storage/oauth-private.key" && -s "$run/storage/oauth-public.key" ]] || fail QA_KEYS_MISSING
  chmod 600 "$run/storage/oauth-private.key" "$run/storage/oauth-public.key"
  for path in "$CONTROLLER" "$AUDIT"; do
    install -o "$uid" -g "$uid" -m 600 "$stage/candidate/$path" "$run/$path"
  done
  for record in "${FILES[@]}"; do
    IFS='|' read -r path base candidate <<< "$record"
    install -d -o "$uid" -g "$uid" -m 700 "$run/$(dirname "$path")"
    install -o "$uid" -g "$uid" -m 600 "$stage/candidate/$path" "$run/$path"
  done
  install -o "$uid" -g "$uid" -m 600 "$pkg/support/operator/BambodiaPhase4F8AHttpConcurrency.php" "$run/tests/Feature/BambodiaPhase4F8AHttpConcurrency.php"
  install -o "$uid" -g "$uid" -m 600 "$pkg/support/operator/bambodia-phase4f8a-http-router.php" "$run/support/phase4f8a-http-router.php"
  install -o "$uid" -g "$uid" -m 600 "$pkg/support/operator/bambodia-phase4f8a-http-diagnostics.php" "$run/support/phase4f8a-http-diagnostics.php"
  [[ ! -e "$run/storage/logs/phase4f8a-http-context.log" && ! -L "$run/storage/logs/phase4f8a-http-context.log" ]] || fail DIAGNOSTIC_FILE_COLLISION
  install -o "$uid" -g "$uid" -m 600 /dev/null "$run/storage/logs/phase4f8a-http-context.log"
  python3 "$pkg/support/operator/bambodia-phase4f8a-generate.py" "$run/tests/Feature/BambodiaPhase4F7AIsolatedOAuthTest.php" "$run/tests/Feature/BambodiaPhase4F8AIsolatedOAuthTest.php"
  chown "$uid:$uid" "$run/tests/Feature/BambodiaPhase4F8AIsolatedOAuthTest.php"
  chmod 600 "$run/tests/Feature/BambodiaPhase4F8AIsolatedOAuthTest.php"
  for path in "$run/tests/Feature/BambodiaPhase4F8AHttpConcurrency.php" "$run/tests/Feature/BambodiaPhase4F8AIsolatedOAuthTest.php" "$run/support/phase4f8a-http-router.php" "$run/support/phase4f8a-http-diagnostics.php"; do "$PHP" -l "$path"; done
  log="$evidence/http-bearer-qa.log"
  local http_rc=0
  isolated off candidate mysql vendor/bin/phpunit --colors=never tests/Feature/BambodiaPhase4F8AIsolatedOAuthTest.php --filter=test_actual_concurrent_http_bearer_lifecycle >"$log" 2>&1 || http_rc=$?
  # Retain only fixed-vocabulary diagnostics from the disposable uid-owned file.
  # No request bodies, server stderr, cookies, keys, environment values or tokens.
  python3 - "$run/storage/logs/phase4f8a-http-context.log" "$evidence/http-context-qa.log" "$uid" <<'PYDIAG'
import os,sys,stat,re
src,dst,uid=sys.argv[1:]
allowed=set("ROOT SAPI HTTP_FLAG ENV_APP ENV_SOCKET ENV_DATABASE ENV_DB_URL REMOTE HOST URI METHOD ENV_DRIVER ENV_MAIL SERVER_DRIVER SERVER_DATABASE SERVER_MAIL SUPERGLOBAL_DRIVER SUPERGLOBAL_DATABASE SUPERGLOBAL_MAIL BOOTSTRAP APP_ENV DB_DRIVER DB_SOCKET DB_DATABASE DB_URL_EMPTY MAIL_ARRAY DB_IDENTITY MCP_ENABLED MCP_WRITES_ENABLED CANONICAL_ISSUER INVOICE_FLAGS WORKERS_DISABLED MAINTENANCE_CLEAR REQUEST_SECURE REQUEST_HOST REQUEST_PATH BEARER_PRESENT KERNEL_DISPATCH".split())
fd=os.open(src,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
with os.fdopen(fd,"rb") as f:
    st=os.fstat(f.fileno())
    if not stat.S_ISREG(st.st_mode) or st.st_uid!=int(uid) or st.st_nlink!=1 or st.st_size>524288:
        raise SystemExit("UNSAFE_HTTP_CONTEXT_EVIDENCE")
    data=f.read(524289)
if len(data)>524288:raise SystemExit("HTTP_CONTEXT_EVIDENCE_TOO_LARGE")
for line in data.splitlines():
    m=re.fullmatch(rb"HTTP_QA_([A-Z_]+)=(PASS|FAIL|NOT_RUN)",line)
    if not m or m[1].decode() not in allowed:
        raise SystemExit("INVALID_HTTP_CONTEXT_MARKER")
with open(dst,"xb") as f:f.write(data)
print("HTTP_QA_CONTEXT_RECORDS="+str(len(data.splitlines())))
print("PRIVATE_HTTP_CONTEXT_LOG="+dst)
PYDIAG
  if [[ "$http_rc" != 0 ]]; then echo "PRIVATE_FAILURE_LOG=$log"; fail HTTP_BEARER_TESTS; fi
  grep -E '^OK \(1 test, [0-9]+ assertions\)' "$log" || fail TEST_SUMMARY_MISSING
  for marker in HTTP_BEARER_REGISTRY_49 HTTP_BEARER_ISSUE_SAME_REQUEST HTTP_BEARER_ISSUE_DISTINCT_REQUEST HTTP_BEARER_VOID_SAME_REQUEST HTTP_BEARER_VOID_DISTINCT_REQUEST HTTP_BEARER_SCOPE_PARTICIPANT_STALE HTTP_BEARER_ATOMIC_AUDIT HTTP_BEARER_REVOKED_REPLAY_DENIED HTTP_BEARER_PROTECTED_COMMERCE; do
    [[ $(grep -Fxc "$marker=PASS" "$log") == 1 ]] || fail "MISSING_$marker"
    echo "$marker=PASS"
  done
  (cd "$stage"; find source candidate verified -type f -print0 | sort -z | xargs -0 sha256sum | cmp -s - manifest.sha256) || fail SEALED_SOURCE_DRIFT
  (cd "$LIVE"; sha256sum --check --status "$stage/verified/live-source.sha256") || fail LIVE_SOURCE_DRIFT
  verify_live
  echo "PHASE4F8A_HTTP_BEARER_ACCEPTANCE=PASS"
  echo "HTTP_BEARER_CONCURRENT_LOCK_WAITS=4/4"
  echo "IN_FLIGHT_REVOCATION=NOT_TESTED"
  echo "TLS_AND_FPM_PARITY=NOT_TESTED"
  echo "PRODUCTION_FILES_MODIFIED=0"
  echo "PRODUCTION_DATABASE_ACCESSED=NO"
  echo "PRODUCTION_DEPLOYMENT=NOT_STARTED"
}
case "${1:-}" in
  --accept) shift; accept "$@";;
  *) fail USAGE_ACCEPT_PINNED_PACKAGE_DIRECTORY;;
esac
