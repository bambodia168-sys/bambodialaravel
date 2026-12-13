#!/usr/bin/env bash
set -Eeuo pipefail
set +x
umask 077
SITE=/www/wwwroot/bambodia-staging-qa
PHP=/www/server/php/85/bin/php
APPUSER=bambodia-invoice
REPO=bambodia168-sys/bambodialaravel
HEAD=c4e8b29ba7ec862c75e8ee7c3fde7103c63251bd
BASE=38529ec562f1c2b6b865d4f40ff9169681896031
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
[[ "$(gh api "repos/$REPO/pulls/238" --jq '[.head.sha,.base.sha,.state]|join(" ")')" == "$HEAD $BASE open" ]] || fail 'PR 238 changed'
for id in 49081934705 49081934704 49081934722 49081934715 49081934736; do
 [[ "$(gh api "repos/$REPO/actions/runs/$id" --jq '[.head_sha,.status,.conclusion]|join(" ")')" == "$HEAD completed success" ]] || fail "CI $id"
done
for id in 48964170135 48964170175 48964170191 48964170140 48964170159 48964170158; do
 [[ "$(gh api "repos/$REPO/actions/runs/$id" --jq '[.head_sha,.status,.conclusion]|join(" ")')" == "$QA completed success" ]] || fail "QA $id"
done
echo CI_5_OF_5_AND_QA_6_OF_6=PASS
hash(){ git hash-object --no-filters -- "$1"; }
check(){ [[ -f "$1" && ! -L "$1" && "$(hash "$1")" == "$2" ]] || fail "Fingerprint mismatch: $1"; }
verify_protected(){
 local phase=${1:-pre} p h old new n=0 found=0
 while IFS='|' read -r p h; do
  check "$p" "$h"
 done <<'PROTECTED'
app/Http/Controllers/CommerceOrderController.php|37df5866fb9f7184c020719072b98fe699229f0c
app/Http/Controllers/CommercePaymentController.php|33b3899868023ac5e7b5875c0cad8852821f57ec
app/Support/OrderPaymentEmails.php|34ae26ccab62a88996547ee8fe889b330e16dc70
app/Support/EmailTemplates.php|5d5dd1d6f61b8c41c1c7e65f9cd37ce9a940a5d2
app/Models/AccountNotification.php|eb8dcd28bbb141dda0b789ee7c5c101c0cb15020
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
app/Http/Controllers/Dashboard/AccountVerificationController.php|b04e9bd2f20a0d1bd8a1e7babe845f011f37659d
PROTECTED
 local manager_expected=6177a1959ff15f476bf790af3bb723d124316239
 [[ $phase != post ]] || manager_expected=d2febd585a660536d29db5c5a42ebcca26ec7774
 check "app/Http/Controllers/Dashboard/UserManagerController.php" "$manager_expected"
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
'app/Http/Controllers/Dashboard/UserManagerController.php|6177a1959ff15f476bf790af3bb723d124316239|d2febd585a660536d29db5c5a42ebcca26ec7774'
'app/Support/EmailTemplateLibrary.php|7a0ef6fdd9431cded28a24bece61ca0e89ac6bdb|2585fc79f5ab25e44ff1d0d29fc597dde6fb1965'
'app/Support/EmailActionLinks.php|e47a63b77ca4af1bd7a54b88c5d374f203e7b39f|753008dc93627d54ec11cd3d2ea5d7123561acfd'
'app/Support/EmailOutbox.php|987181f95255a67a809d1351cdc9d12f6327e449|9219a15aaa834974ca078170012768be5cd07406'
'app/Support/AccountSecurityEmails.php|055ecc509dd23cb35fe641ff0a1ad31118df3357|5836e6de4ae575d6fdc88b699b396b70f92fa370'
'app/Support/AdministrativeAccountEmails.php|NEW|91c6bb20d0b3c8993c29e0d7cdbddc3913a0239d'
)
verify_security(){
 local phase=$1 p old new expected n=0
 local prev=/var/backups/bambodia-email6c1.rnrR9Gvk
 while IFS='|' read -r p old new; do
  case "$p" in
   app/Support/EmailTemplateLibrary.php) [[ $new == 7a0ef6fdd9431cded28a24bece61ca0e89ac6bdb ]] || fail 'Security shared manifest'; expected=$new; [[ $phase != post ]] || expected=2585fc79f5ab25e44ff1d0d29fc597dde6fb1965;;
   app/Support/EmailActionLinks.php) [[ $new == e47a63b77ca4af1bd7a54b88c5d374f203e7b39f ]] || fail 'Security shared manifest'; expected=$new; [[ $phase != post ]] || expected=753008dc93627d54ec11cd3d2ea5d7123561acfd;;
   app/Support/EmailOutbox.php) [[ $new == 987181f95255a67a809d1351cdc9d12f6327e449 ]] || fail 'Security shared manifest'; expected=$new; [[ $phase != post ]] || expected=9219a15aaa834974ca078170012768be5cd07406;;
   app/Support/AccountSecurityEmails.php) [[ $new == 055ecc509dd23cb35fe641ff0a1ad31118df3357 ]] || fail 'Security shared manifest'; expected=$new; [[ $phase != post ]] || expected=5836e6de4ae575d6fdc88b699b396b70f92fa370;;
   app/Models/AuditEvent.php) expected=3284cdd6086884ba62eae0a230ccc14238c23173; [[ $new == "$expected" ]] || fail 'Reconciled authentication manifest';;
   app/Http/Controllers/Auth/AuthController.php) expected=36267a36853a0e9fe3454632bcaae161614e0507; [[ $new == "$expected" ]] || fail 'Reconciled authentication manifest';;
   app/Http/Controllers/Auth/TwoFactorController.php) expected=65a6bfc876459d34a3ca8c22d6dd674024c3e05a; [[ $new == "$expected" ]] || fail 'Reconciled authentication manifest';;
   app/Http/Controllers/Auth/PasskeyController.php) expected=583acb407145ce2f56b0f161840dd7f25d498cac; [[ $new == "$expected" ]] || fail 'Reconciled authentication manifest';;
   *) fail 'Unexpected security recovery path';;
  esac
  check "$prev/staged/$p" "$new"
  check "$p" "$expected"
  n=$((n+1))
 done < "$prev/manifest.txt"
 [[ $n == 8 ]] || fail 'Security manifest scope'
}
verify_transition(){
 local phase=$1 p old new expected n=0
 local prev=/var/backups/bambodia-email6b.Bvk5PfnA
 while IFS='|' read -r p old new; do
  case "$p" in
   app/Support/EmailTemplateLibrary.php) [[ $new == f96e95e73c6c6119425627aec5674e6746036ad4 ]] || fail 'Transition catalog manifest'; expected=7a0ef6fdd9431cded28a24bece61ca0e89ac6bdb; [[ $phase != post ]] || expected=2585fc79f5ab25e44ff1d0d29fc597dde6fb1965;;
   app/Support/EmailActionLinks.php) [[ $new == 8fdf809cdfae63032723f06c66c36b4714504e7f ]] || fail 'Transition links manifest'; expected=e47a63b77ca4af1bd7a54b88c5d374f203e7b39f; [[ $phase != post ]] || expected=753008dc93627d54ec11cd3d2ea5d7123561acfd;;
   app/Support/EmailOutbox.php) [[ $new == b015a920e1227906ab1a2d6364e149b4567c2d3a ]] || fail 'Transition outbox manifest'; expected=987181f95255a67a809d1351cdc9d12f6327e449; [[ $phase != post ]] || expected=9219a15aaa834974ca078170012768be5cd07406;;
   app/Models/SupportTicket.php) expected=b36dca729c7142920ce916321a87de6e07291090; [[ $new == "$expected" ]] || fail 'Ticket model manifest';;
   app/Http/Controllers/SupportController.php) expected=feba76d467461e8af51f22feb8408aab72921d0f; [[ $new == "$expected" ]] || fail 'Support owner manifest';;
   app/Http/Controllers/Dashboard/SupportCenterController.php) expected=bce117008aeff01f7d6935642bd36353eab0adcc; [[ $new == "$expected" ]] || fail 'Support staff manifest';;
   app/Support/SupportTransitionEmails.php) expected=d36974725f08131ccb63df99b55defc7a3481091; [[ $new == "$expected" ]] || fail 'Transition helper manifest';;
   *) fail 'Unexpected transition recovery path';;
  esac
  check "$prev/staged/$p" "$new"
  check "$p" "$expected"
  n=$((n+1))
 done < "$prev/manifest.txt"
 [[ $n == 7 ]] || fail 'Transition manifest scope'
}
verify_conversation(){
 local phase=$1 p old new expected n=0
 local prev=/var/backups/bambodia-email6a.3628PIXD
 while IFS='|' read -r p old new; do
  case "$p" in
   app/Support/EmailTemplateLibrary.php) [[ $new == 8a3fdad6785928aad932daea26a48879e1b89965 ]] || fail 'Support catalog manifest'; expected=7a0ef6fdd9431cded28a24bece61ca0e89ac6bdb; [[ $phase != post ]] || expected=2585fc79f5ab25e44ff1d0d29fc597dde6fb1965;;
   app/Support/EmailActionLinks.php) [[ $new == a4b15481bc6ecdf4b11ef58d7021cb946bda448e ]] || fail 'Support links manifest'; expected=e47a63b77ca4af1bd7a54b88c5d374f203e7b39f; [[ $phase != post ]] || expected=753008dc93627d54ec11cd3d2ea5d7123561acfd;;
   app/Support/EmailOutbox.php) [[ $new == 7b51f5734be67c3c2dc6317b67d58c1a21160cf5 ]] || fail 'Support outbox manifest'; expected=987181f95255a67a809d1351cdc9d12f6327e449; [[ $phase != post ]] || expected=9219a15aaa834974ca078170012768be5cd07406;;
   app/Http/Controllers/SupportController.php) [[ $new == a7c3f2c8279d2879e80d192b9dd3da211aa7e8de ]] || fail 'Support owner producer manifest'; expected=feba76d467461e8af51f22feb8408aab72921d0f;;
   app/Http/Controllers/Dashboard/SupportCenterController.php) [[ $new == a17a82924b7ad9c96d7a0b9e033926e0d9a60ed2 ]] || fail 'Support staff producer manifest'; expected=bce117008aeff01f7d6935642bd36353eab0adcc;;
   app/Support/SupportConversationEmails.php) expected=5ccc11b8b970393b102b93c915c4d0fadcf311f8; [[ $new == "$expected" ]] || fail 'Support conversation helper manifest';;
   *) fail 'Unexpected support conversation recovery path';;
  esac
  check "$prev/staged/$p" "$new"
  check "$p" "$expected"
  n=$((n+1))
 done < "$prev/manifest.txt"
 [[ $n == 6 ]] || fail 'Support conversation manifest scope'
}
verify_identity(){
 local phase=$1 p old new expected n=0
 local prev=/var/backups/bambodia-email5.CW1GJ2Yy
 while IFS='|' read -r p old new; do
  case "$p" in
   app/Support/EmailTemplateLibrary.php) [[ $new == c069fd6ee24d1a53b9c112e1ca5b82192880d4fc ]] || fail 'Identity catalog manifest'; expected=7a0ef6fdd9431cded28a24bece61ca0e89ac6bdb; [[ $phase != post ]] || expected=2585fc79f5ab25e44ff1d0d29fc597dde6fb1965;;
   app/Support/EmailActionLinks.php) [[ $new == f15d53382367965284209858091448cd51ee7bc5 ]] || fail 'Identity links manifest'; expected=e47a63b77ca4af1bd7a54b88c5d374f203e7b39f; [[ $phase != post ]] || expected=753008dc93627d54ec11cd3d2ea5d7123561acfd;;
   app/Support/EmailOutbox.php) [[ $new == b9cea1774d9b28fd6533163db8a68e8d645016e1 ]] || fail 'Identity outbox manifest'; expected=987181f95255a67a809d1351cdc9d12f6327e449; [[ $phase != post ]] || expected=9219a15aaa834974ca078170012768be5cd07406;;
   app/Support/ManualAccountReview.php) expected=82f0976ac1b22dcadb789d2917def56b6920f59b; [[ $new == "$expected" ]] || fail 'Identity producer manifest';;
   app/Support/IdentityReviewEmails.php) expected=08605583420106717655ac91dffefd87e4f28e6e; [[ $new == "$expected" ]] || fail 'Identity helper manifest';;
   *) fail 'Unexpected identity recovery path';;
  esac
  check "$prev/staged/$p" "$new"
  check "$p" "$expected"
  n=$((n+1))
 done < "$prev/manifest.txt"
 [[ $n == 5 ]] || fail 'Identity manifest scope'
}
verify_collaboration(){
 local phase=$1 p old new expected n=0
 local prev=/var/backups/bambodia-email4b.bxvxqRvw
 while IFS='|' read -r p old new; do
  case "$p" in
   app/Support/EmailTemplateLibrary.php) [[ $new == 491b726702bee78d4faa701fc5566a27579b016e ]] || fail 'Collaboration catalog manifest'; expected=7a0ef6fdd9431cded28a24bece61ca0e89ac6bdb; [[ $phase != post ]] || expected=2585fc79f5ab25e44ff1d0d29fc597dde6fb1965;;
   app/Support/EmailActionLinks.php) [[ $new == 5182458da18eb54a69b16256e6e77aaf695a1e7f ]] || fail 'Collaboration links manifest'; expected=e47a63b77ca4af1bd7a54b88c5d374f203e7b39f; [[ $phase != post ]] || expected=753008dc93627d54ec11cd3d2ea5d7123561acfd;;
   app/Support/EmailOutbox.php) [[ $new == 7114f5dc28e15d5908f14c4c6b91c96a01da3a5f ]] || fail 'Collaboration outbox manifest'; expected=987181f95255a67a809d1351cdc9d12f6327e449; [[ $phase != post ]] || expected=9219a15aaa834974ca078170012768be5cd07406;;
   app/Models/AccountNotification.php) expected=eb8dcd28bbb141dda0b789ee7c5c101c0cb15020; [[ $new == "$expected" ]] || fail 'Notification manifest';;
   app/Http/Controllers/JobBoardController.php) expected=b6dad867479127af8de2daf487efe4e8a12ed940; [[ $new == "$expected" && $old == b3170a731023030bb3c09b7ec302eda1905b6b3f ]] || fail 'Reconciled job manifest';;
   app/Http/Controllers/ServiceInquiryController.php) expected=485fd6c170a53d9d260481cd0801e7ebe11dacc3; [[ $new == "$expected" ]] || fail 'Inquiry manifest';;
   app/Http/Controllers/ContractCommunicationController.php) expected=2bb41b0e0127684a8da875959420a0fd19ed98d9; [[ $new == "$expected" ]] || fail 'Contract message manifest';;
   app/Http/Controllers/ContractMilestoneController.php) expected=324dd46e8a1bd07eb0edb1d9e776390d93f232c6; [[ $new == "$expected" ]] || fail 'Milestone manifest';;
   app/Support/CollaborationEmails.php) expected=e0a35b67d40e4fc35e13b7fd62cb4f2ed9089a4d; [[ $new == "$expected" ]] || fail 'Collaboration helper manifest';;
   *) fail 'Unexpected collaboration recovery path';;
  esac
  check "$prev/staged/$p" "$new"
  check "$p" "$expected"
  n=$((n+1))
 done < "$prev/manifest.txt"
 [[ $n == 9 ]] || fail 'Collaboration manifest scope'
}
verify_creator(){
 local phase=$1 p old new expected n=0
 local prev=/var/backups/bambodia-email4a.IsvvWyLN
 while IFS='|' read -r p old new; do
  case "$p" in
   app/Support/EmailTemplateLibrary.php) [[ $new == d2346d33b80f9827b033a242ba036a7c489fcd9e ]] || fail 'Prior catalog manifest'; expected=7a0ef6fdd9431cded28a24bece61ca0e89ac6bdb; [[ $phase != post ]] || expected=2585fc79f5ab25e44ff1d0d29fc597dde6fb1965;;
   app/Support/EmailActionLinks.php) [[ $new == bdf7f8ce1f70457b98e9927b5859e41a7c241ffd ]] || fail 'Prior links manifest'; expected=e47a63b77ca4af1bd7a54b88c5d374f203e7b39f; [[ $phase != post ]] || expected=753008dc93627d54ec11cd3d2ea5d7123561acfd;;
   app/Support/EmailOutbox.php) [[ $new == 19c832658bdac950a4067ed812b72777e9edec8a ]] || fail 'Prior outbox manifest'; expected=987181f95255a67a809d1351cdc9d12f6327e449; [[ $phase != post ]] || expected=9219a15aaa834974ca078170012768be5cd07406;;
   app/Http/Controllers/Creator/CreatorApplicationController.php) expected=2436fdc23dbdef079e2ac2833cdb63e927cb87ee; [[ $new == "$expected" ]] || fail 'Creator submission manifest';;
   app/Http/Controllers/Dashboard/CreatorReviewController.php) expected=3b4dfdf1bf254a64b023fd3fcf7bc7406124b47c; [[ $new == "$expected" ]] || fail 'Creator review manifest';;
   app/Support/CreatorApplicationEmails.php) expected=c1e90fb590e80c580604bbc50dcc118fedd58608; [[ $new == "$expected" ]] || fail 'Creator helper manifest';;
   *) fail 'Unexpected creator recovery path';;
  esac
  check "$prev/staged/$p" "$new"
  check "$p" "$expected"
  n=$((n+1))
 done < "$prev/manifest.txt"
 [[ $n == 6 ]] || fail 'Creator manifest scope'
}
verify_invoice(){
 local phase=$1 p old new expected n=0
 local inv=/var/backups/bambodia-email3c.L9ls0bb6
 check "$inv/original/$NATIVE" "$NATIVE_OLD"
 while IFS='|' read -r p old new; do
  case "$p" in
   app/Support/EmailTemplateLibrary.php) [[ $new == fcc0df7bb30a403aea59b493405ff98362fddc96 ]] || fail 'Invoice shared manifest'; expected=7a0ef6fdd9431cded28a24bece61ca0e89ac6bdb; [[ $phase != post ]] || expected=2585fc79f5ab25e44ff1d0d29fc597dde6fb1965;;
   app/Support/EmailActionLinks.php) [[ $new == 6bad7eed29ab41ca1240fd11fc3cb2cfd19a8999 ]] || fail 'Invoice shared manifest'; expected=e47a63b77ca4af1bd7a54b88c5d374f203e7b39f; [[ $phase != post ]] || expected=753008dc93627d54ec11cd3d2ea5d7123561acfd;;
   app/Support/EmailOutbox.php) [[ $new == 319867873f770a8f2ca91202366dfe257b3f174b ]] || fail 'Invoice shared manifest'; expected=987181f95255a67a809d1351cdc9d12f6327e449; [[ $phase != post ]] || expected=9219a15aaa834974ca078170012768be5cd07406;;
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
 local item p old new actual bad=0
 for item in "${manifest[@]}"; do
  IFS='|' read -r p old new <<< "$item"
  if [[ "$(realpath -m "$p")" != "$SITE/$p" ]]; then echo "UNEXPECTED_SYMLINK=$p"; bad=$((bad+1)); continue; fi
  if [[ $old == NEW ]]; then
   if [[ -e "$p" || -L "$p" ]]; then echo "NEW_FILE_ALREADY_EXISTS=$p"; bad=$((bad+1)); fi
  elif [[ ! -f "$p" || -L "$p" ]]; then echo "MISSING_OR_SYMLINK=$p"; bad=$((bad+1))
  else
   actual=$(hash "$p")
   if [[ $actual != "$old" ]]; then echo "TARGET_MISMATCH=$p EXPECTED=$old ACTUAL=$actual"; bad=$((bad+1)); fi
  fi
 done
 [[ $bad == 0 ]] || fail "Deployment target inventory: $bad mismatches"
}
verify_protected
verify_old
verify_invoice pre
verify_creator pre
verify_collaboration pre
verify_identity pre
verify_conversation pre
verify_transition pre
verify_security pre
echo SOURCE_BASELINE_INVOICE_CREATOR_COLLABORATION_IDENTITY_SUPPORT_TRANSITIONS_SECURITY=PASS
REC=$(mktemp -d /var/backups/bambodia-email6c2.XXXXXXXX)
mkdir -p "$REC/original" "$REC/staged"
echo "RECOVERY=$REC"
blob(){ gh api "repos/$REPO/git/blobs/$1" --jq .content | base64 --decode > "$2"; check "$2" "$1"; }
for item in "${manifest[@]}"; do
 IFS='|' read -r p old new <<< "$item"
 mkdir -p "$REC/original/$(dirname "$p")" "$REC/staged/$(dirname "$p")"
 if [[ $old != NEW ]]; then
  cp -a -- "$p" "$REC/original/$p"
  check "$REC/original/$p" "$old"
 fi
 [[ "$(gh api "repos/$REPO/contents/$p?ref=$HEAD" --jq .sha)" == "$new" ]] || fail "Candidate mismatch $p"
 blob "$new" "$REC/staged/$p"
done
manager=app/Http/Controllers/Dashboard/UserManagerController.php
[[ "$(gh api "repos/$REPO/contents/$manager?ref=$BASE" --jq .sha)" == 0ed2f8f471703147fcedf43d16e7d7e124baded9 ]] || fail 'User Manager repository parent'
check "$REC/original/$manager" 6177a1959ff15f476bf790af3bb723d124316239
python3 -I - "$REC/original/$manager" "$REC/staged/$manager" <<'PY'
import sys
from pathlib import Path
guard = b"            if (in_array($key, ['social_media_manager','social_media_publish'], true) && ! array_key_exists($key, $permissions)) {\n                continue;\n            }\n"
for filename in sys.argv[1:]:
    if Path(filename).read_bytes().count(guard) != 1:
        raise SystemExit("BLOCKED: User Manager social permission guard missing or duplicated")
print("USER_MANAGER_SOCIAL_PERMISSION_GUARD=PASS")
PY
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
function verifyAuditRecordContract(string $expectedFile): void {
    $record = new ReflectionMethod(App\Models\AuditEvent::class, 'record');
    $type = $record->getReturnType();
    $name = $type instanceof ReflectionNamedType ? $type->getName() : null;
    $declaring = $record->getDeclaringClass()->getName();
    $resolved = $name === 'self' ? $declaring : ltrim((string) $name, '\\');
    echo 'AUDIT_RECORD_RETURN_TYPE='.($name ?? 'missing_or_non_named').PHP_EOL;
    echo 'AUDIT_RECORD_PUBLIC_STATIC='.($record->isPublic() && $record->isStatic() ? 'YES' : 'NO').PHP_EOL;
    gate($record->isPublic() && $record->isStatic()
        && $declaring === App\Models\AuditEvent::class
        && $type instanceof ReflectionNamedType && !$type->isBuiltin() && !$type->allowsNull()
        && strcasecmp($resolved, App\Models\AuditEvent::class) === 0
        && realpath((string) $record->getFileName()) === realpath($expectedFile),
        'audit persisted return contract');
    echo "AUDIT_PERSISTED_RETURN_CONTRACT=PASS\n";
}
$post=getenv('EMAIL6C2_PHASE')==='post';
gate(parse_url(config('app.url'),PHP_URL_HOST)==='bambodia.com','application host');
gate(config('app.maintenance.driver','file')==='file','maintenance driver');
gate(route('account.invoices.index',absolute:false)==='/account/invoices','invoice collection route');
$id='11111111-1111-4111-8111-111111111111';
gate(route('account.invoices.show',['invoice'=>$id],absolute:false)==='/account/invoices/'.$id,'invoice detail route');
gate(route('account.licenses.index',absolute:false)==='/account/licenses','license route');
$catalog=App\Support\EmailTemplates::catalog();
$disconnected=count(array_filter($catalog,fn($t)=>($t['connection']??null)==='not_connected'));
gate(count($catalog)===149 && $disconnected===($post?28:30),'catalog counts');
$prior=[...App\Support\OrderPaymentEmails::EVENTS,...App\Support\LicenseLifecycleEmails::EVENTS,...App\Support\InvoiceEventEmails::EVENTS];
$creator=['creator.application.submitted','creator.application.review_requested','creator.application.approved','creator.application.rejected'];
$collab=['job.proposal.submitted','job.proposal.shortlisted','job.proposal.declined','inquiry.customer_message','inquiry.freelancer_message','contract.customer_message','contract.freelancer_message','contract.milestone.accepted','contract.milestone.revision_requested'];
$identity=['account.identity.verified','account.identity.revoked'];
$support=['support.created','support.customer_reply','support.staff_reply'];
$transitions=['support.assigned','support.pending','support.in_progress','support.resolved','support.closed','support.reopened'];
$security=['account.password.changed','account.two_factor.enabled','account.two_factor.disabled','account.passkey.added','account.passkey.removed'];
$administrative=['account.suspended','account.restored'];
gate(count(array_unique([...$prior,...$creator,...$collab,...$identity,...$support,...$transitions,...$security]))===46,'prior disabled scope');
gate(count(array_unique([...$prior,...$creator,...$collab,...$identity,...$support,...$transitions,...$security,...$administrative]))===48,'new disabled scope');
foreach ([...$prior,...$creator,...$collab,...$identity,...$support,...$transitions,...$security,...$administrative] as $event) {
 $raw=App\Models\EmailTemplate::query()->find($event);
 gate($raw===null||$raw->enabled!==true,'raw enabled override: '.$event);
 $effective=App\Support\EmailOutbox::template($event);
 gate(($catalog[$event]['enabled']??null)===false && ($effective['enabled']??null)===false,'disabled: '.$event);
 $expected=in_array($event,$administrative,true)&&!$post?'not_connected':'connected';
 gate(($catalog[$event]['connection']??null)===$expected,'connection: '.$event);
}
foreach (['freelancer.application.submitted','freelancer.application.approved','freelancer.application.rejected','freelancer.resume.submitted','freelancer.resume.approved','freelancer.resume.rejected','commerce.invoice.payment_due','account.kyc.requested','account.kyc.submitted','account.kyc.review_requested','account.kyc.additional_documents','account.kyc.approved','account.kyc.rejected','staff.approval.requested','staff.approved','staff.rejected','admin.approval.requested','account.password.reset','account.security.suspicious_login','account.security.failed_login'] as $event) {
 gate(($catalog[$event]['connection']??null)==='not_connected' && (App\Support\EmailOutbox::template($event)['enabled']??null)===false,'unsupported workflow: '.$event);
}
gate(!App\Models\MarketplaceInvoiceOutbox::query()->whereIn('kind',['delivery.original','delivery.void'])->whereIn('state',['pending','leased','sending'])->exists(),'pending or active native invoice delivery');
gate(!App\Models\EmailDelivery::query()->whereIn('event',[...$creator,...$collab,...$identity,...$support,...$transitions,...$security,...$administrative,'account.details_changed','account.two_factor_changed','support.replied','support.status_changed','account.profile_verified',...App\Support\InvoiceEventEmails::EVENTS,'commerce.invoice.payment_due','job.proposal.received','job.proposal.decision','inquiry.received','inquiry.replied','contract.message.received','contract.milestone.reviewed','contract.milestone.submitted'])->whereIn('status',['queued','sending'])->exists(),'affected email delivery active');
gate(!App\Models\EmailDelivery::query()->where('status','sending')->exists(),'platform mail delivery active');
foreach (['creator.apply'=>'/creator/apply','creator'=>'/creator','dashboard.creator-applications'=>'/dashboard/creator-applications','resume.edit'=>'/resume-builder'] as $name=>$path) {
 gate(route($name,absolute:false)===$path,'creator route: '.$name);
}
$routes=Illuminate\Support\Facades\Route::getRoutes();
gate(is_callable([App\Support\MarketplaceLifecycle::class,'assertAvailable']),'live lifecycle dependency');
gate(is_callable([App\Support\BuilderGallery::class,'attachedImages']),'live gallery dependency');
gate(method_exists(App\Http\Controllers\JobBoardController::class,'changeStatus'),'live job status action');
$jobStatusRoutes=[];
foreach ($routes as $r) {
 if ($r->getActionName() === App\Http\Controllers\JobBoardController::class.'@changeStatus'
     && array_intersect(['POST','PUT','PATCH'],$r->methods())) {
  $jobStatusRoutes[]=$r;
 }
}
gate(count($jobStatusRoutes)>0,'live job status route');
echo "JOB_CUSTOMIZATION_DEPENDENCIES_AND_ROUTE=PASS\n";
foreach (['dashboard.creator-applications','dashboard.creator-applications.decide'] as $name) {
 $r=$routes->getByName($name);
 gate($r!==null && (in_array('role:super_admin,admin',$r->gatherMiddleware(),true)||in_array('role:admin,super_admin',$r->gatherMiddleware(),true)),'review role parity: '.$name);
}
gate($routes->getByName('creator.apply.store')!==null,'submission route');
foreach (['jobs.apply','jobs.proposals.decide','inquiries.store','inquiries.reply','contracts.messages.store','contracts.milestones.deliver','contracts.milestones.review'] as $name) {
 gate($routes->getByName($name)!==null,'business route: '.$name);
}
foreach (['jobs.applied'=>'/my-proposals','account.inquiries'=>'/account/inquiries','studio.inquiries'=>'/studio/inquiries','contracts.index'=>'/contracts'] as $name=>$path) {
 gate(route($name,absolute:false)===$path,'collaboration collection: '.$name);
}
gate(route('inquiries.show',['inquiry'=>123],absolute:false)==='/inquiries/123','inquiry detail route');
gate(route('contracts.show',['contract'=>'123456789'],absolute:false)==='/contracts/123456789','contract detail route');
$legacy=['job.proposal.received','job.proposal.decision','inquiry.received','inquiry.replied','contract.message.received','contract.milestone.reviewed','contract.milestone.submitted'];
$legacyStates=[];
foreach($legacy as $event) {
 $legacyStates[$event]=App\Support\EmailOutbox::template($event)['enabled']??null;
}
echo 'LEGACY_STATES_FINGERPRINT='.hash('sha256',serialize($legacyStates)).PHP_EOL;
echo 'IDENTITY_LEGACY_STATE_FINGERPRINT='.hash('sha256',serialize(App\Support\EmailOutbox::template('account.profile_verified')['enabled']??null)).PHP_EOL;
gate(($catalog['account.kyc_update']['connection']??null)==='workflow_required','legacy KYC workflow state');
gate(Illuminate\Support\Facades\Schema::hasColumns('user_account_review_events',['id','user_id','reviewer_id','decision','method','note','created_at']),'review history schema');
foreach (['index','show','verify','revoke'] as $action) {
 $r=$routes->getByName('dashboard.account-verifications.'.$action);
 gate($r!==null && $r->getActionName()===App\Http\Controllers\Dashboard\AccountVerificationController::class.'@'.$action,'identity route: '.$action);
 gate(in_array('role:super_admin,admin',$r->gatherMiddleware(),true)||in_array('role:admin,super_admin',$r->gatherMiddleware(),true),'identity review role: '.$action);
}
gate(route('account',absolute:false)==='/account','identity account route');
echo "IDENTITY_REVIEW_SCHEMA_AND_AUTHORIZED_ROUTES=PASS\n";
gate(Illuminate\Support\Facades\Schema::hasColumns('support_tickets',['id','public_id','user_id','assigned_to','status','deleted_at']),'support ticket schema');
gate(Illuminate\Support\Facades\Schema::hasColumns('support_messages',['id','support_ticket_id','user_id']),'support message schema');
foreach (['account.support','studio.support-tickets','dashboard.support-tickets'] as $prefix) {
 foreach (['index','show','store','reply'] as $action) {
  $r=$routes->getByName($prefix.'.'.$action);
  gate($r!==null && $r->getActionName()===App\Http\Controllers\SupportController::class.'@'.$action,'support owner route: '.$prefix.'.'.$action);
 }
}
foreach (['index'=>'dashboard.support','show'=>'dashboard.support.show','reply'=>'dashboard.support.reply','assign'=>'dashboard.support.assign','status'=>'dashboard.support.status'] as $action=>$name) {
 $r=$routes->getByName($name);
 gate($r!==null && $r->getActionName()===App\Http\Controllers\Dashboard\SupportCenterController::class.'@'.$action && in_array('capability:support_center',$r->gatherMiddleware(),true),'support staff route: '.$name);
}
gate(is_callable([App\Support\UserManagementAccess::class,'allows']),'support capability static dependency');
gate(method_exists(App\Models\User::class,'supportTicketRoutePrefix'),'support workspace method exists');
$workspaceMethod=new ReflectionMethod(App\Models\User::class,'supportTicketRoutePrefix');
gate($workspaceMethod->isPublic() && !$workspaceMethod->isStatic() && $workspaceMethod->getNumberOfRequiredParameters()===0,'support workspace method signature');
// Unsaved synthetic models only: no user records, permission edits, ticket writes or mail.
foreach (['customer'=>'account.support','subscriber'=>'account.support','freelancer'=>'studio.support-tickets','staff'=>'dashboard.support-tickets','admin'=>'dashboard.support-tickets','super_admin'=>'dashboard.support-tickets'] as $role=>$prefix) {
 $probe=new App\Models\User();
 $probe->forceFill(['role'=>$role]);
 gate(is_callable([$probe,'supportTicketRoutePrefix']),'support workspace instance callable: '.$role);
 gate($probe->supportTicketRoutePrefix()===$prefix,'support workspace role mapping: '.$role);
 $collection=match($prefix){'account.support'=>'/account/support-tickets','studio.support-tickets'=>'/studio/support-tickets','dashboard.support-tickets'=>'/dashboard/support-tickets'};
 gate(route($prefix.'.index',absolute:false)===$collection,'support collection route: '.$role);
 gate(route($prefix.'.show',123456789,false)===$collection.'/123456789','support detail route: '.$role);
}
echo "SUPPORT_ACCESS_STATIC_AND_INSTANCE_CONTRACT=PASS\n";
echo "SUPPORT_WORKSPACE_ROLE_MAPPING=6/6_PASS\n";
echo "SUPPORT_SCHEMA_AND_AUTHORIZED_ROUTES=PASS\n";
gate(App\Models\SupportTicket::STATUSES===['open'=>'Open','pending'=>'Pending','in_progress'=>'In Progress','resolved'=>'Resolved','closed'=>'Closed'],'ticket status domain');
gate(Illuminate\Support\Facades\Schema::hasColumns('email_deliveries',['id','event','user_id','context','status','email_campaign_id']),'transition outbox schema');
// Read-only JSON selector compatibility with the actual database engine.
App\Models\EmailDelivery::query()->whereIn('event',$transitions)->where('context->source_id',0)->whereIn('status',['queued','failed'])->exists();
echo "SUPPORT_TRANSITION_SCHEMA_AND_JSON_QUERY=PASS\n";
gate(Illuminate\Support\Facades\Schema::hasColumns('audit_events',['id','actor_id','event','ip_fingerprint','created_at']),'security audit schema');
gate(Illuminate\Support\Facades\Schema::hasColumns('users',['id','email','email_verified_at','account_status','password','remember_token']),'security recipient schema');
foreach ([
 'password.request'=>[App\Http\Controllers\Auth\AuthController::class,'forgotPassword','GET','/forgot-password',null],
 'password.email'=>[App\Http\Controllers\Auth\AuthController::class,'sendResetLink','POST','/forgot-password','throttle:3,1'],
 'password.reset'=>[App\Http\Controllers\Auth\AuthController::class,'resetPassword','GET','/reset-password/{token}',null],
 'password.update'=>[App\Http\Controllers\Auth\AuthController::class,'updatePassword','POST','/reset-password','throttle:5,1'],
 'account.security'=>[App\Http\Controllers\Auth\TwoFactorController::class,'settings','GET','/account/security',null],
 'account.security.enable'=>[App\Http\Controllers\Auth\TwoFactorController::class,'enable','POST','/account/security/two-factor/enable','throttle:5,1,two-factor-verify:'],
 'account.security.disable'=>[App\Http\Controllers\Auth\TwoFactorController::class,'disable','POST','/account/security/two-factor/disable','throttle:5,1,two-factor-disable:'],
] as $name=>[$controller,$action,$method,$uri,$throttle]) {
 $r=$routes->getByName($name);
 gate($r!==null && $r->getActionName()===$controller.'@'.$action && in_array($method,$r->methods(),true) && '/'.ltrim($r->uri(),'/')===$uri,'auth route: '.$name);
 if($throttle!==null) gate(in_array($throttle,$r->gatherMiddleware(),true),'auth throttle: '.$name);
}
foreach (['account.passkeys.register'=>['register','POST','throttle:6,1,passkey-enroll:'],'account.passkeys.destroy'=>['destroy','DELETE','throttle:6,1,passkey-remove:']] as $name=>[$action,$method,$throttle]) {
 $r=$routes->getByName($name);
 gate($r!==null && $r->getActionName()===App\Http\Controllers\Auth\PasskeyController::class.'@'.$action && in_array($method,$r->methods(),true) && in_array($throttle,$r->gatherMiddleware(),true),'passkey route: '.$name);
}
gate(Illuminate\Support\Facades\Password::broker() instanceof Illuminate\Contracts\Auth\PasswordBroker,'native broker contract');
gate(App\Support\EmailActionLinks::previewPath('account.password.reset')===null && App\Support\EmailActionLinks::resolve('account.password.reset','/account/security')===null,'native reset request excluded');
echo "NATIVE_PASSWORD_BROKER_AND_SECURITY_ROUTES=PASS\n";
$preservedEvents=['listing.review.archived','listing.review.deleted','social_media.publication.confirmed','social_media.publication.rescheduled','social_media.publication.cancelled','social_media.publication.checked','social_media.page.connected','social_media.page.disconnected','social_media.attachment.added','social_media.attachment.removed','social_media.draft.created','social_media.draft.updated','social_media.draft.deleted','social_media.draft.duplicated','social_media.short_link.created','social_media.short_link.disabled','social_media.short_link.restored','license.definition.archived','license.definition.deleted','job.review.archived','job.review.deleted','job.owner.archived','job.owner.deleted','job.owner.draft','contract.milestone.updated','mcp.phase5a.contract_milestone_update','mcp.phase5a.contract_milestone_delete','mcp.draft.created','mcp.draft.updated','mcp.draft.deleted','mcp.media.attached','mcp.media.detached','invoice.draft.create','invoice.draft.update','invoice.draft.discard','mcp.invoice.draft.create','mcp.invoice.draft.update','mcp.invoice.draft.discard','invoice.issue','invoice.void','mcp.invoice.issue','mcp.invoice.void','invoice.delivery.requested','invoice.delivery.accepted'];
gate(count($preservedEvents)===44 && count(array_diff($preservedEvents,App\Models\AuditEvent::EVENTS))===0,'all 44 production-specific audit events');
$events=App\Models\AuditEvent::EVENTS;
gate(count(array_keys($events,'auth.password.reset.completed',true))===1,'reset completion event scope');
$originalEvents=array_values(array_filter($events,fn($event)=>$event!=='auth.password.reset.completed'));
echo 'ORIGINAL_AUDIT_EVENTS_FINGERPRINT='.hash('sha256',serialize($originalEvents)).PHP_EOL;
gate(count(array_unique($events))===count($events),'duplicate audit event definition');
gate(route('login.two-factor',absolute:false)==='/two-factor-challenge','existing two-factor challenge route');
gate($routes->getByName('login.two-factor')->getActionName()===App\Http\Controllers\Auth\TwoFactorController::class.'@challenge','two-factor challenge action');
gate(defined(App\Support\CheckoutCart::class.'::SESSION') && defined(App\Support\CheckoutCart::class.'::INTENT'),'preserved checkout session dependencies');
echo "CUSTOM_AUDIT_EVENTS=44/44_PASS\n";
echo "LIVE_TWO_FACTOR_CHECKOUT_DEPENDENCIES=PASS\n";
$authLegacy=[];
foreach(['account.sign_in','account.social_sign_in','account.two_factor_changed','account.details_changed','security.alert.detected'] as $event) $authLegacy[$event]=App\Support\EmailOutbox::template($event)['enabled']??null;
echo 'AUTH_LEGACY_STATE_FINGERPRINT='.hash('sha256',serialize($authLegacy)).PHP_EOL;
$supportLegacy=[];
foreach(['support.replied','support.status_changed','security.alert.detected'] as $event) $supportLegacy[$event]=App\Support\EmailOutbox::template($event)['enabled']??null;
echo 'SUPPORT_SECURITY_LEGACY_STATE_FINGERPRINT='.hash('sha256',serialize($supportLegacy)).PHP_EOL;
$settings=App\Models\SiteSetting::query()->whereIn('key',['mail.layout.header','mail.layout.footer'])->orderBy('key')->pluck('value','key')->all();
$overrides=App\Models\EmailTemplate::query()->orderBy('event')->get()->map(fn($r)=>$r->getAttributes())->all();
echo 'SETTINGS_FINGERPRINT='.hash('sha256',serialize([$settings,$overrides])).PHP_EOL;
gate(App\Support\Invoices\InvoiceDeliveryService::EMAIL3C_TEMPLATE_BRIDGE===1,'native bridge marker');
foreach (App\Support\InvoiceEventEmails::EVENTS as $event) {
 gate(App\Support\InvoiceEventEmails::connected($event),'bridge connection');
 gate(App\Support\EmailActionLinks::previewPath($event)==='/account/invoices','invoice preview path');
 gate(App\Support\EmailActionLinks::resolve($event,'/account/orders')===null,'invalid invoice path rejection');
}
foreach (array_combine($creator,['/creator/apply','/dashboard/creator-applications','/creator','/creator/apply']) as $event=>$path) {
  gate(App\Support\EmailActionLinks::previewPath($event)===$path,'creator preview: '.$event);
}
if(true){
 gate(App\Support\CollaborationEmails::EVENTS===$collab,'collaboration event scope');
 foreach(array_combine($collab,['/my-proposals','/my-proposals','/my-proposals','/studio/inquiries','/account/inquiries','/contracts','/contracts','/contracts','/contracts']) as $event=>$path) {
  gate(App\Support\CollaborationEmails::select($event)===null,'legacy fallback: '.$event);
  gate(App\Support\EmailActionLinks::previewPath($event)===$path,'collaboration preview: '.$event);
  gate(App\Support\EmailActionLinks::resolve($event,'/account')===null,'unrelated link rejected: '.$event);
 }
}
if(true){
 gate(App\Support\IdentityReviewEmails::EVENTS===$identity,'identity event scope');
 foreach($identity as $event) {
  gate(App\Support\EmailActionLinks::previewPath($event)==='/account','identity preview: '.$event);
 }
 foreach(['verified','revoked'] as $decision) gate(App\Support\IdentityReviewEmails::select($decision)===null,'identity legacy fallback: '.$decision);
}
if(true){
 gate(App\Support\SupportConversationEmails::EVENTS===$support,'support event scope');
 foreach(array_combine($support,['/support-center/tickets','/dashboard/support-center','/support-center/tickets']) as $event=>$path) {
  gate(App\Support\SupportConversationEmails::select($event)===null,'support default disabled: '.$event);
  gate(App\Support\EmailActionLinks::previewPath($event)===$path,'support preview: '.$event);
  gate(App\Support\EmailActionLinks::resolve($event,'/account')===null,'support unrelated link: '.$event);
 }
}
if(true){
 gate(App\Support\SupportTransitionEmails::EVENTS===$transitions,'transition event scope');
 gate(App\Support\SupportTransitionEmails::STATUS_EVENTS===array_slice($transitions,1),'status event scope');
 foreach($transitions as $event) {
  $path=$event==='support.assigned'?'/dashboard/support-center':'/support-center/tickets';
  gate(App\Support\EmailActionLinks::previewPath($event)===$path,'transition preview: '.$event);
  gate(App\Support\EmailActionLinks::resolve($event,'/account')===null,'transition unrelated link: '.$event);
  $other=$event==='support.assigned'?'/support-center/tickets':'/dashboard/support-center';
  gate(App\Support\EmailActionLinks::resolve($event,$other)===null,'transition opposite workspace: '.$event);
 }
 foreach(array_keys(App\Models\SupportTicket::STATUSES) as $from) {
  foreach(array_keys(App\Models\SupportTicket::STATUSES) as $to) {
   gate(App\Support\SupportTransitionEmails::selectStatus($from,$to)===null,'transition disabled: '.$from.'-'.$to);
  }
 }
 // Register model hooks on an unsaved instance. No lifecycle event is dispatched.
 $ticketProbe=new App\Models\SupportTicket();
 $dispatcher=$ticketProbe->getEventDispatcher();
 gate($dispatcher!==null && $dispatcher->hasListeners('eloquent.updated: '.App\Models\SupportTicket::class) && $dispatcher->hasListeners('eloquent.deleted: '.App\Models\SupportTicket::class),'ticket lifecycle hooks registered');
 echo "SUPPORT_TRANSITION_HOOKS_AND_DISABLED_PREVIEWS=PASS\n";
}
if(true){
 $auditMap=['auth.password.reset.completed'=>'account.password.changed','auth.two_factor.enabled'=>'account.two_factor.enabled','auth.two_factor.disabled'=>'account.two_factor.disabled','auth.passkey.registered'=>'account.passkey.added','auth.passkey.removed'=>'account.passkey.removed'];
 gate(App\Support\AccountSecurityEmails::EVENTS===$security && App\Support\AccountSecurityEmails::AUDIT_EVENTS===$auditMap,'security event scope');
 foreach($auditMap as $source=>$event) {
  gate(in_array($source,App\Models\AuditEvent::EVENTS,true),'security audit event: '.$source);
  gate(App\Support\EmailActionLinks::previewPath($event)==='/account/security','security preview: '.$event);
  gate(App\Support\EmailActionLinks::resolve($event,'/account/security')==='/account/security','security destination: '.$event);
  gate(App\Support\EmailActionLinks::resolve($event,'/account')===null && App\Support\EmailActionLinks::resolve($event,'https://example.test/')===null,'security unrelated destination: '.$event);
 }
 verifyAuditRecordContract(base_path('app/Models/AuditEvent.php'));
 echo "SECURITY_AUDIT_MAPPING_AND_DISABLED_PREVIEWS=PASS\n";
}
gate(Illuminate\Support\Facades\Schema::hasColumns('user_management_events',['id','actor_id','user_id','action','changed_fields','reason','created_at']),'administrative management ledger schema');
Illuminate\Support\Facades\DB::table('user_management_events')->where('user_id',0)->whereIn('action',['security.suspended','security.restored','security.archived'])->max('id');
foreach (['update'=>['PATCH','throttle:20,1'],'archive'=>['DELETE','throttle:5,1'],'restore'=>['POST','throttle:5,1']] as $action=>[$method,$throttle]) {
 $r=$routes->getByName('dashboard.users.'.$action);
 gate($r!==null && $r->getActionName()===App\Http\Controllers\Dashboard\UserManagerController::class.'@'.$action && in_array($method,$r->methods(),true),'user management route: '.$action);
 gate(in_array('role:super_admin',$r->gatherMiddleware(),true) && in_array($throttle,$r->gatherMiddleware(),true),'user management authorization and throttle: '.$action);
}
gate(route('support',absolute:false)==='/support-center' && route('account',absolute:false)==='/account','administrative notification destinations');
echo "ADMINISTRATIVE_LEDGER_AND_AUTHORIZED_ROUTES=PASS\n";
if($post){
 gate(App\Support\AdministrativeAccountEmails::STATUS_EVENTS===$administrative,'administrative status scope');
 foreach(array_combine($administrative,['/support-center','/account']) as $event=>$path){
  gate(App\Support\EmailActionLinks::previewPath($event)===$path,'administrative preview: '.$event);
  gate(App\Support\EmailActionLinks::resolve($event,$path)===$path,'administrative link: '.$event);
  gate(App\Support\EmailActionLinks::resolve($event,'/account/security')===null && App\Support\EmailActionLinks::resolve($event,'https://example.test/')===null,'administrative wrong destination: '.$event);
 }
 $probe=new App\Models\User();
 $probe->forceFill(['id'=>0,'account_status'=>'suspended','email_verified_at'=>null]);
 $unbound=new App\Models\EmailDelivery();
 $unbound->forceFill(['event'=>'account.suspended','user_id'=>0,'context'=>['target_path'=>'/support-center']]);
 gate(!App\Support\AdministrativeAccountEmails::stillApplies($unbound,$probe),'unbound suspension rejected');
 $probe->forceFill(['email_verified_at'=>now()]);
 gate(!App\Support\AdministrativeAccountEmails::stillApplies($unbound,$probe),'verified but unbound suspension rejected');
 $probe->forceFill(['account_status'=>'archived']);
 gate(!App\Support\AdministrativeAccountEmails::stillApplies($unbound,$probe),'archived suspension rejected');
 $record=new ReflectionMethod(App\Http\Controllers\Dashboard\UserManagerController::class,'recordAction');
 $type=$record->getReturnType();
 gate($record->isPrivate() && $type instanceof ReflectionNamedType && $type->getName()==='int' && !$type->allowsNull(),'management record identity contract');
 echo "ADMINISTRATIVE_DISABLED_PREVIEWS_AND_NEGATIVE_GUARDS=PASS\n";
}
echo 'CATALOG=149 DISCONNECTED='.$disconnected.' DISABLED_CHECKS=48/48_PASS ADMINISTRATIVE_SECURITY_SUPPORT_IDENTITY_COLLABORATION_CREATOR_INVOICE_ROUTES=PASS'.PHP_EOL;
echo "NO_ACTIVE_AFFECTED_DELIVERIES=PASS\n";
PHP
appcheck(){ runuser -u "$APPUSER" -- env -i PATH=/usr/bin:/bin HOME=/var/tmp EMAIL6C2_PHASE="$1" "$PHP" -d opcache.enable_cli=0 -d display_errors=0 < "$REC/check.php"; }
no_worker(){ if pgrep -f '[a]rtisan[[:space:]]+(invoices:deliver|mail:deliver-platform|mail:queue-reminders)' >/dev/null; then fail 'Affected mail worker is running'; fi; }
no_worker
appcheck pre | tee "$REC/preflight.txt"
curl -fsS --max-time 20 -o /dev/null https://bambodia.com/
echo PRODUCTION_PREFLIGHT=PASS
[[ "${1:-}" == deploy ]] || { echo READ_ONLY_PREFLIGHT_COMPLETE; exit 0; }
replace(){ local src=$1 dst=$2 ref=$3 tmp; tmp=$(mktemp "$(dirname "$dst")/.email6c2.XXXXXXXX"); if ! cp --preserve=mode,ownership -- "$ref" "$tmp" || ! cat "$src" > "$tmp" || ! mv -fT -- "$tmp" "$dst"; then rm -f -- "$tmp"; return 1; fi; }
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
verify_creator pre
verify_collaboration pre
verify_identity pre
verify_conversation pre
verify_transition pre
verify_security pre
no_worker
appcheck pre | tee "$REC/pre-switch.txt"
changed=1
for p in app/Support/AdministrativeAccountEmails.php app/Support/AccountSecurityEmails.php app/Support/EmailActionLinks.php app/Support/EmailOutbox.php app/Support/EmailTemplateLibrary.php app/Http/Controllers/Dashboard/UserManagerController.php; do
 ref="$REC/original/$p"
 [[ $p != app/Support/AdministrativeAccountEmails.php ]] || ref="$REC/original/app/Support/EmailOutbox.php"
 replace "$REC/staged/$p" "$p" "$ref"
done
for item in "${manifest[@]}"; do IFS='|' read -r p old new <<< "$item"; check "$p" "$new"; done
verify_protected post
verify_invoice post
verify_creator post
verify_collaboration post
verify_identity post
verify_conversation post
verify_transition post
verify_security post
no_worker
appcheck post | tee "$REC/post-switch.txt"
[[ "$(grep '^SETTINGS_FINGERPRINT=' "$REC/pre-switch.txt")" == "$(grep '^SETTINGS_FINGERPRINT=' "$REC/post-switch.txt")" ]] || fail 'Saved email settings changed'
[[ "$(grep '^LEGACY_STATES_FINGERPRINT=' "$REC/pre-switch.txt")" == "$(grep '^LEGACY_STATES_FINGERPRINT=' "$REC/post-switch.txt")" ]] || fail 'Legacy email state changed'
[[ "$(grep '^IDENTITY_LEGACY_STATE_FINGERPRINT=' "$REC/pre-switch.txt")" == "$(grep '^IDENTITY_LEGACY_STATE_FINGERPRINT=' "$REC/post-switch.txt")" ]] || fail 'Identity legacy email state changed'
[[ "$(grep '^SUPPORT_SECURITY_LEGACY_STATE_FINGERPRINT=' "$REC/pre-switch.txt")" == "$(grep '^SUPPORT_SECURITY_LEGACY_STATE_FINGERPRINT=' "$REC/post-switch.txt")" ]] || fail 'Support/security legacy email state changed'
[[ "$(grep '^AUTH_LEGACY_STATE_FINGERPRINT=' "$REC/pre-switch.txt")" == "$(grep '^AUTH_LEGACY_STATE_FINGERPRINT=' "$REC/post-switch.txt")" ]] || fail 'Authentication legacy email state changed'
[[ "$(grep '^ORIGINAL_AUDIT_EVENTS_FINGERPRINT=' "$REC/pre-switch.txt")" == "$(grep '^ORIGINAL_AUDIT_EVENTS_FINGERPRINT=' "$REC/post-switch.txt")" ]] || fail 'Original audit event definitions changed'
echo ORIGINAL_AUDIT_EVENTS=PRESERVED
echo LIVE_AUTHENTICATION_CUSTOMIZATIONS=PRESERVED
echo AUTH_LEGACY_STATE=PRESERVED
echo SUPPORT_SECURITY_LEGACY_STATE=PRESERVED
echo IDENTITY_LEGACY_STATE=PRESERVED
echo LEGACY_TEMPLATE_STATES=PRESERVED
echo SAVED_EMAIL_SETTINGS=PRESERVED
systemctl reload php-fpm-85
systemctl is-active --quiet php-fpm-85
artisan up
maintenance=0
if ! curl -fsS --max-time 20 -o /dev/null https://bambodia.com/; then maintenance=1; artisan down --retry=60; fail 'HTTP health'; fi
committed=1
echo EMAIL6C2_DEPLOYMENT=PASS
echo PRIOR_SECURITY_BASELINE=4_UNCHANGED_4_ACCEPTED_SUCCESSORS
echo AUDIT_RETURN_CONTRACT_PRE_AND_POST=PASS
echo RUNTIME_FINGERPRINTS=6/6_PASS
echo PRIOR_SUPPORT_TRANSITION_BASELINE=4_UNCHANGED_3_ACCEPTED_SUCCESSORS
echo PRIOR_SUPPORT_CONVERSATION_BASELINE=1_UNCHANGED_5_ACCEPTED_SUCCESSORS
echo PRIOR_IDENTITY_BASELINE=2_UNCHANGED_3_ACCEPTED_SUCCESSORS
echo PRIOR_COLLABORATION_BASELINE=6_UNCHANGED_3_ACCEPTED_SUCCESSORS
echo PRIOR_CREATOR_BASELINE=3_UNCHANGED_3_ACCEPTED_SUCCESSORS
echo ACCOUNT_NOTIFICATION=PRESERVED
echo USER_MANAGER_SOCIAL_PERMISSIONS_PRESERVED=PASS
echo JOB_CUSTOMIZATIONS_PRESERVED=PASS
echo PRIOR_INVOICE_BASELINE=4_UNCHANGED_3_ACCEPTED_SUCCESSORS
echo PRIOR_UI_FINGERPRINTS=20/20_PRESERVED
echo TEMPLATE_DISABLED_CHECKS=48/48_PASS
echo NATIVE_CONTROLLER_ROUTES_AND_PRIOR_EVIDENCE=PRESERVED
echo NO_MERGE_NO_MIGRATION_NO_MAIL_DISPATCH=YES
echo "RECOVERY=$REC"
