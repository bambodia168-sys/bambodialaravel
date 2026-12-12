#!/usr/bin/env bash
set -Eeuo pipefail
set +x
umask 077
SITE=/www/wwwroot/bambodia-staging-qa
PHP=/www/server/php/85/bin/php
APPUSER=bambodia-invoice
REPO=bambodia168-sys/bambodialaravel
HEAD=34294a095f99b447c9038c194776b1fffe9fe83e
BASE=28e3ee49f9ee95dd936130f746e694750cd1d71b
QA=872c5a099f141b9f9f52d1b8a2879aa65709d3d5
PRIOR=/var/backups/bambodia-email3b-ui.ljWlISvH
NATIVE=app/Support/Invoices/InvoiceDeliveryService.php
NATIVE_OLD=0acdea1c637faaceaabaa387bf07347a6cab5f54
PATCH=6a90eb6079322643e04c8120754a893c0ef7aab6
[[ -d /root/bambodia-github-auth/gh ]] && export GH_CONFIG_DIR=/root/bambodia-github-auth/gh
export GH_PAGER=cat GH_PROMPT_DISABLED=1 GIT_OPTIONAL_LOCKS=0
fail(){ echo "BLOCKED: $*" >&2; exit 1; }
[[ $EUID == 0 ]] || fail 'Run with sudo'
cd "$SITE"
[[ -f artisan && -x "$PHP" ]] || fail 'Application root or PHP'
exec 9>/run/lock/bambodia-email3b-deploy.lock
flock -n 9 || fail 'Deployment lock busy'
[[ ! -e storage/framework/down ]] || fail 'Already in maintenance'
systemctl is-active --quiet php-fpm-85 || fail 'PHP-FPM inactive'
[[ "$(systemctl show -p CanReload --value php-fpm-85)" == yes ]] || fail 'PHP-FPM reload unavailable'
[[ "$(gh api "repos/$REPO/pulls/232" --jq '[.head.sha,.base.sha,.state]|join(" ")')" == "$HEAD $BASE open" ]] || fail 'PR 232 changed'
for id in 48965943672 48965943863 48965943678 48965943626 48965943654; do
 [[ "$(gh api "repos/$REPO/actions/runs/$id" --jq '[.head_sha,.status,.conclusion]|join(" ")')" == "$HEAD completed success" ]] || fail "CI $id"
done
for id in 48964170135 48964170175 48964170191 48964170140 48964170159 48964170158; do
 [[ "$(gh api "repos/$REPO/actions/runs/$id" --jq '[.head_sha,.status,.conclusion]|join(" ")')" == "$QA completed success" ]] || fail "QA $id"
done
echo CI_5_OF_5_AND_QA_6_OF_6=PASS
hash(){ git hash-object --no-filters -- "$1"; }
check(){ [[ -f "$1" && ! -L "$1" && "$(hash "$1")" == "$2" ]] || fail "Fingerprint mismatch: $1"; }
verify_protected(){
 local p h old new n=0 found=0
 while IFS='|' read -r p h; do check "$p" "$h"; done <<'PROTECTED'
app/Http/Controllers/CommerceOrderController.php|37df5866fb9f7184c020719072b98fe699229f0c
app/Http/Controllers/CommercePaymentController.php|33b3899868023ac5e7b5875c0cad8852821f57ec
app/Support/OrderPaymentEmails.php|34ae26ccab62a88996547ee8fe889b330e16dc70
app/Support/EmailTemplates.php|5d5dd1d6f61b8c41c1c7e65f9cd37ce9a940a5d2
app/Models/AccountNotification.php|5b9b8c7f01d1e3894445a1869f134496e918fc61
app/Http/Controllers/Dashboard/IssuedLicenseController.php|965d062e008b046adc47f1693bb7630d7d974a83
app/Support/LicenseLifecycleEmails.php|240871c84456e6e9c8561f386769d6f46e7217a8
app/Support/ProductLicenseLifecycle.php|860ddda189d6e83ec72ec2cd479c5d47ad600aca
app/Support/ProductLicenseSupport.php|89ea6bc8cea237e225b84d0df6373021f95ec267
app/Models/MarketplaceInvoice.php|a791525667e3ab195c62bce7e42a29817680a678
app/Http/Controllers/MarketplaceInvoiceController.php|2bf546984470f632737f7466ab6808206bc77060
app/Support/Invoices/InvoiceLifecycleService.php|cd45a576bcc9ef5e35ef4c2b7f3677210d44fe96
app/Support/Invoices/InvoiceVoidService.php|c6832a16e630a4c6b4fcd4e41567955b3115cf7c
app/Support/Invoices/InvoicePdfService.php|34ced056f8389e41eb4b997dd635ed9b74320903
app/Support/Invoices/InvoiceDeliveryCopy.php|b87ed4a830c3039de2e0a750a56a67b77cc30bce
app/Policies/MarketplaceInvoicePolicy.php|c1b79b339e4556e8721e748ebfc90335f66ebb1f
config/invoice_lifecycle.php|4ec7e3abf85bf458378d2dbb63e3abd592a7a72d
routes/web.php|fb8cb1ec8dc79d19fd76206915a69f727f7e0f88
routes/console.php|2a4a7abb9c50fb0c9110d68a30f208e9a2c47cd7
PROTECTED
 while IFS='|' read -r p old new; do
  [[ $p =~ ^(app|resources|public)/[a-zA-Z0-9_./-]+$ && $p != *..* && $new =~ ^[0-9a-f]{40}$ ]] || fail 'Prior UI manifest invalid'
  if [[ $p == resources/views/dashboard/email-templates.blade.php ]]; then
   [[ $new == 4b69a5430b1ffd015cb3909598ed0dc49f42f9a8 ]] || fail 'Prior catalog mismatch'
   new=3ba058733aeba5d599141fc3ba4544fcd0a2c4c7
   found=$((found+1))
  fi
  check "$p" "$new"; n=$((n+1))
 done < "$PRIOR/manifest.txt"
 [[ $n == 20 && $found == 1 ]] || fail 'UI manifest scope mismatch'
 sha256sum --strict -c "$PRIOR/dependencies.sha256"
}
manifest=(
'app/Support/EmailTemplateLibrary.php|fcc0df7bb30a403aea59b493405ff98362fddc96|d2346d33b80f9827b033a242ba036a7c489fcd9e'
'app/Support/EmailActionLinks.php|6bad7eed29ab41ca1240fd11fc3cb2cfd19a8999|bdf7f8ce1f70457b98e9927b5859e41a7c241ffd'
'app/Support/EmailOutbox.php|319867873f770a8f2ca91202366dfe257b3f174b|19c832658bdac950a4067ed812b72777e9edec8a'
'app/Http/Controllers/Creator/CreatorApplicationController.php|c0ed7409f89cca63ca3550f022932ec0df92a028|2436fdc23dbdef079e2ac2833cdb63e927cb87ee'
'app/Http/Controllers/Dashboard/CreatorReviewController.php|8d1aefb6418d2f4fa120e1a2917d16a114f5a641|3b4dfdf1bf254a64b023fd3fcf7bc7406124b47c'
'app/Support/CreatorApplicationEmails.php|NEW|c1e90fb590e80c580604bbc50dcc118fedd58608'
)
verify_invoice(){
 local phase=$1 p old new expected n=0
 local inv=/var/backups/bambodia-email3c.L9ls0bb6
 check "$inv/original/$NATIVE" "$NATIVE_OLD"
 while IFS='|' read -r p old new; do
  case "$p" in
   app/Support/EmailTemplateLibrary.php) expected=fcc0df7bb30a403aea59b493405ff98362fddc96; [[ $phase != post ]] || expected=d2346d33b80f9827b033a242ba036a7c489fcd9e;;
   app/Support/EmailActionLinks.php) expected=6bad7eed29ab41ca1240fd11fc3cb2cfd19a8999; [[ $phase != post ]] || expected=bdf7f8ce1f70457b98e9927b5859e41a7c241ffd;;
   app/Support/EmailOutbox.php) expected=319867873f770a8f2ca91202366dfe257b3f174b; [[ $phase != post ]] || expected=19c832658bdac950a4067ed812b72777e9edec8a;;
   app/Http/Controllers/Dashboard/EmailTemplateController.php) expected=e17722beb64a554d75a053be00647d5ea78db566;;
   resources/views/dashboard/email-builder.blade.php) expected=19c76b0a02ce28d698d389a157288e822c8af07f;;
   app/Support/InvoiceEventEmails.php) expected=bdf3bb744b2a66bc3cc83a9916a6b1f7919f7463;;
   app/Support/Invoices/InvoiceDeliveryService.php) [[ $old == "$NATIVE_OLD" && $new =~ ^[0-9a-f]{40}$ ]] || fail 'Native recovery manifest'; check "$inv/staged/$NATIVE" "$new"; expected=$new;;
   *) fail 'Unexpected invoice recovery path';;
  esac
  check "$p" "$expected"
  n=$((n+1))
 done < "$inv/manifest.txt"
 [[ $n == 7 ]] || fail 'Invoice manifest scope'
}
verify_old(){
 local item p old new
 for item in "${manifest[@]}"; do
  IFS='|' read -r p old new <<< "$item"
  [[ "$(realpath -m "$p")" == "$SITE/$p" ]] || fail "Unexpected symlink: $p"
  if [[ $old == NEW ]]; then [[ ! -e "$p" && ! -L "$p" ]] || fail "New file already exists: $p"; else check "$p" "$old"; fi
 done
}
verify_protected
verify_old
verify_invoice pre
echo SOURCE_BASELINE_AND_INVOICE_BASELINE=PASS
REC=$(mktemp -d /var/backups/bambodia-email4a.XXXXXXXX)
mkdir -p "$REC/original" "$REC/staged"
echo "RECOVERY=$REC"
blob(){ gh api "repos/$REPO/git/blobs/$1" --jq .content | base64 --decode > "$2"; check "$2" "$1"; }
for item in "${manifest[@]}"; do
 IFS='|' read -r p old new <<< "$item"
 [[ "$(gh api "repos/$REPO/contents/$p?ref=$HEAD" --jq .sha)" == "$new" ]] || fail "Candidate mismatch $p"
 mkdir -p "$REC/original/$(dirname "$p")" "$REC/staged/$(dirname "$p")"
 [[ $old == NEW ]] || cp -a -- "$p" "$REC/original/$p"
 blob "$new" "$REC/staged/$p"
done
printf '%s\n' "${manifest[@]}" > "$REC/manifest.txt"
for item in "${manifest[@]}"; do
 IFS='|' read -r p old new <<< "$item"
 check "$REC/staged/$p" "$new"
 "$PHP" -l "$REC/staged/$p"
done
echo STAGED_6_OF_6_AND_LINT=PASS
cat > "$REC/check.php" <<'PHP'
<?php
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
function gate(bool $ok,string $name):void { if(!$ok){fwrite(STDERR,"BLOCKED: ".$name.PHP_EOL);exit(1);} }
$post=getenv('EMAIL4A_PHASE')==='post';
gate(parse_url(config('app.url'),PHP_URL_HOST)==='bambodia.com','application host');
gate(config('app.maintenance.driver','file')==='file','maintenance driver');
gate(route('account.invoices.index',absolute:false)==='/account/invoices','invoice collection route');
$id='11111111-1111-4111-8111-111111111111';
gate(route('account.invoices.show',['invoice'=>$id],absolute:false)==='/account/invoices/'.$id,'invoice detail route');
gate(route('account.licenses.index',absolute:false)==='/account/licenses','license route');
$catalog=App\Support\EmailTemplates::catalog();
$disconnected=count(array_filter($catalog,fn($t)=>($t['connection']??null)==='not_connected'));
gate(count($catalog)===149 && $disconnected===($post?55:59),'catalog counts');
$prior=[...App\Support\OrderPaymentEmails::EVENTS,...App\Support\LicenseLifecycleEmails::EVENTS,...App\Support\InvoiceEventEmails::EVENTS];
$creator=['creator.application.submitted','creator.application.review_requested','creator.application.approved','creator.application.rejected'];
gate(count($prior)===17,'prior disabled scope');
foreach ([...$prior,...$creator] as $event) {
 $raw=App\Models\EmailTemplate::query()->find($event);
 gate($raw===null||$raw->enabled!==true,'raw enabled override: '.$event);
 $effective=App\Support\EmailOutbox::template($event);
 gate(($catalog[$event]['enabled']??null)===false && ($effective['enabled']??null)===false,'disabled: '.$event);
 $expected=in_array($event,$creator,true)&&!$post?'not_connected':'connected';
 gate(($catalog[$event]['connection']??null)===$expected,'connection: '.$event);
}
foreach (['freelancer.application.submitted','freelancer.application.approved','freelancer.application.rejected','freelancer.resume.submitted','freelancer.resume.approved','freelancer.resume.rejected','commerce.invoice.payment_due'] as $event) {
 gate(($catalog[$event]['connection']??null)==='not_connected' && (App\Support\EmailOutbox::template($event)['enabled']??null)===false,'unsupported workflow: '.$event);
}
gate(!App\Models\MarketplaceInvoiceOutbox::query()->whereIn('kind',['delivery.original','delivery.void'])->whereIn('state',['pending','leased','sending'])->exists(),'pending or active native invoice delivery');
gate(!App\Models\EmailDelivery::query()->whereIn('event',[...$creator,...App\Support\InvoiceEventEmails::EVENTS,'commerce.invoice.payment_due'])->whereIn('status',['queued','sending'])->exists(),'affected email delivery active');
gate(!App\Models\EmailDelivery::query()->where('status','sending')->exists(),'platform mail delivery active');
foreach (['creator.apply'=>'/creator/apply','creator'=>'/creator','dashboard.creator-applications'=>'/dashboard/creator-applications','resume.edit'=>'/resume-builder'] as $name=>$path) {
 gate(route($name,absolute:false)===$path,'creator route: '.$name);
}
$routes=Illuminate\Support\Facades\Route::getRoutes();
foreach (['dashboard.creator-applications','dashboard.creator-applications.decide'] as $name) {
 $r=$routes->getByName($name);
 gate($r!==null && (in_array('role:super_admin,admin',$r->gatherMiddleware(),true)||in_array('role:admin,super_admin',$r->gatherMiddleware(),true)),'review role parity: '.$name);
}
gate($routes->getByName('creator.apply.store')!==null,'submission route');
$settings=App\Models\SiteSetting::query()->whereIn('key',['mail.layout.header','mail.layout.footer'])->orderBy('key')->pluck('value','key')->all();
$overrides=App\Models\EmailTemplate::query()->orderBy('event')->get()->map(fn($r)=>$r->getAttributes())->all();
echo 'SETTINGS_FINGERPRINT='.hash('sha256',serialize([$settings,$overrides])).PHP_EOL;
gate(App\Support\Invoices\InvoiceDeliveryService::EMAIL3C_TEMPLATE_BRIDGE===1,'native bridge marker');
foreach (App\Support\InvoiceEventEmails::EVENTS as $event) {
 gate(App\Support\InvoiceEventEmails::connected($event),'bridge connection');
 gate(App\Support\EmailActionLinks::previewPath($event)==='/account/invoices','invoice preview path');
 gate(App\Support\EmailActionLinks::resolve($event,'/account/orders')===null,'invalid invoice path rejection');
}
if($post){
 foreach (array_combine($creator,['/creator/apply','/dashboard/creator-applications','/creator','/creator/apply']) as $event=>$path) {
  gate(App\Support\EmailActionLinks::previewPath($event)===$path,'creator preview: '.$event);
 }
}
echo 'CATALOG=149 DISCONNECTED='.$disconnected.' DISABLED_CHECKS=21/21_PASS CREATOR_AND_INVOICE_ROUTES=PASS'.PHP_EOL;
echo "NO_ACTIVE_AFFECTED_DELIVERIES=PASS\n";
PHP
appcheck(){ runuser -u "$APPUSER" -- env -i PATH=/usr/bin:/bin HOME=/var/tmp EMAIL4A_PHASE="$1" "$PHP" -d display_errors=0 < "$REC/check.php"; }
no_worker(){ if pgrep -f '[a]rtisan[[:space:]]+(invoices:deliver|mail:deliver-platform|mail:queue-reminders)' >/dev/null; then fail 'Affected mail worker is running'; fi; }
no_worker
appcheck pre | tee "$REC/preflight.txt"
curl -fsS --max-time 20 -o /dev/null https://bambodia.com/
echo PRODUCTION_PREFLIGHT=PASS
[[ "${1:-}" == deploy ]] || { echo READ_ONLY_PREFLIGHT_COMPLETE; exit 0; }
replace(){ local src=$1 dst=$2 ref=$3 tmp; tmp=$(mktemp "$(dirname "$dst")/.email4a.XXXXXXXX"); if ! cp --preserve=mode,ownership -- "$ref" "$tmp" || ! cat "$src" > "$tmp" || ! mv -fT -- "$tmp" "$dst"; then rm -f -- "$tmp"; return 1; fi; }
artisan(){ runuser -u "$APPUSER" -- env -i PATH=/usr/bin:/bin HOME=/var/tmp "$PHP" artisan "$@" --no-interaction; }
maintenance=0; changed=0; committed=0
cleanup(){
 local rc=$? item p old new ok=1
 trap - EXIT INT TERM HUP
 set +e
 if (( changed && ! committed )); then
  for item in "${manifest[@]}"; do
   IFS='|' read -r p old new <<< "$item"
   if [[ $old == NEW ]]; then rm -f -- "$p" || ok=0; else replace "$REC/original/$p" "$p" "$REC/original/$p" || ok=0; fi
  done
  systemctl reload php-fpm-85 || ok=0
  for item in "${manifest[@]}"; do
   IFS='|' read -r p old new <<< "$item"
   if [[ $old == NEW ]]; then [[ ! -e "$p" ]] || ok=0; else [[ -f "$p" && "$(hash "$p")" == "$old" ]] || ok=0; fi
  done
  if (( ok )); then echo ROLLBACK=PASS; else echo "ROLLBACK_INCOMPLETE: $REC" >&2; exit 1; fi
 fi
 if (( maintenance )); then artisan up || exit 1; fi
 exit "$rc"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM HUP
maintenance=1
artisan down --retry=60
verify_protected
verify_old
verify_invoice pre
no_worker
appcheck pre | tee "$REC/pre-switch.txt"
changed=1
for p in app/Support/CreatorApplicationEmails.php app/Support/EmailActionLinks.php app/Support/EmailOutbox.php app/Support/EmailTemplateLibrary.php app/Http/Controllers/Creator/CreatorApplicationController.php app/Http/Controllers/Dashboard/CreatorReviewController.php; do
 ref="$REC/original/$p"
 [[ $p != app/Support/CreatorApplicationEmails.php ]] || ref="$REC/original/app/Support/EmailOutbox.php"
 replace "$REC/staged/$p" "$p" "$ref"
done
for item in "${manifest[@]}"; do IFS='|' read -r p old new <<< "$item"; check "$p" "$new"; done
verify_protected
verify_invoice post
no_worker
appcheck post | tee "$REC/post-switch.txt"
[[ "$(grep '^SETTINGS_FINGERPRINT=' "$REC/pre-switch.txt")" == "$(grep '^SETTINGS_FINGERPRINT=' "$REC/post-switch.txt")" ]] || fail 'Saved email settings changed'
echo SAVED_EMAIL_SETTINGS=PRESERVED
systemctl reload php-fpm-85
systemctl is-active --quiet php-fpm-85
artisan up
maintenance=0
if ! curl -fsS --max-time 20 -o /dev/null https://bambodia.com/; then maintenance=1; artisan down --retry=60; fail 'HTTP health'; fi
committed=1
echo EMAIL4A_DEPLOYMENT=PASS
echo RUNTIME_FINGERPRINTS=6/6_PASS
echo PRIOR_INVOICE_BASELINE=4_UNCHANGED_3_ACCEPTED_SUCCESSORS
echo PRIOR_UI_FINGERPRINTS=20/20_PRESERVED
echo TEMPLATE_DISABLED_CHECKS=21/21_PASS
echo NATIVE_CONTROLLER_ROUTES_AND_PRIOR_EVIDENCE=PRESERVED
echo NO_MERGE_NO_MIGRATION_NO_MAIL_DISPATCH=YES
echo "RECOVERY=$REC"
