<?php
declare(strict_types=1);

// CLI-only disposable app, no production configuration, in-memory SQLite.
use App\Models\{MarketplaceInvoiceDocument, MarketplaceInvoiceOutbox, MarketplaceInvoiceSnapshot};
use App\Support\Invoices\{InvoiceLifecycleService, InvoicePdfRecovery, InvoicePdfService, InvoicePdfSocketClient, InvoicePdfStorage, InvoiceVoidService, MultilingualInvoicePdfRenderer};
use Illuminate\Support\Facades\{Artisan, DB, Http, Storage};
use Illuminate\Support\Str;
use Tests\Support\InvoiceLifecycleFixture as Fixture;

function gate(bool $ok, string $code): void {
    if (!$ok) throw new RuntimeException($code);
}
function marker(string $code): void { echo $code."=PASS\n"; }
$root = realpath($argv[1] ?? '');
gate(PHP_SAPI==='cli' && is_string($root) && preg_match('#^/run/bambodia-invoice-renderer-[A-Za-z0-9]{8}/fixture/app$#D',$root)===1,'DISPOSABLE_ROOT_REQUIRED');
gate(!file_exists($root.'/.env') && !file_exists($root.'/bootstrap/cache/config.php'),'UNSAFE_CONFIGURATION');
gate(getenv('APP_ENV')==='testing' && getenv('DB_CONNECTION')==='sqlite' && getenv('DB_DATABASE')===':memory:' && getenv('DB_URL')==='','UNSAFE_ENVIRONMENT');
chdir($root);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
// The console exception handler can return an exit-zero status for an
// uncaught exception in a standalone script. Enforce failure explicitly.
set_exception_handler(static function (Throwable $e): void {
    $m=$e->getMessage();
    $code=preg_match('/^[A-Z][A-Z0-9_]{2,80}$/D',$m)===1?$m:'UNCLASSIFIED_EXCEPTION';
    fwrite(STDERR,"FAILED_ASSERTION=".$code."\n");
    fwrite(STDERR,"EXCEPTION_TYPE=".get_class($e)."\n");
    fwrite(STDERR,"EXCEPTION_LINE=".$e->getLine()."\n");
    exit(1);
});
gate($app->environment('testing') && $app->basePath()===$root && config('database.default')==='sqlite' && config('database.connections.sqlite.database')===':memory:','UNSAFE_EFFECTIVE_DATABASE');
gate(DB::connection()->getPdo()->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite','UNSAFE_DRIVER');
foreach (DB::select('PRAGMA database_list') as $db) gate($db->file==='','DATABASE_NOT_IN_MEMORY');
gate(config('mail.default')==='array' && config('queue.default')==='sync' && config('cache.default')==='array','UNSAFE_SIDE_EFFECT_CONFIG');
Http::preventStrayRequests();
foreach ([InvoicePdfService::class, MultilingualInvoicePdfRenderer::class, InvoicePdfStorage::class] as $class) {
    gate(str_starts_with((new ReflectionClass($class))->getFileName(),$root.'/app/'),'SOURCE_ESCAPE');
}
$disk=$root.'/storage/app/private/invoice-pdfs';
gate(config('filesystems.disks.invoice_private.root')===$disk && !file_exists($disk),'UNSAFE_STORAGE');
gate(Artisan::call('migrate',['--force'=>true,'--no-interaction'=>true])===0,'DISPOSABLE_MIGRATION_FAILED');
marker('ISOLATED_SQLITE_SCHEMA');
require_once $root.'/tests/Support/InvoiceLifecycleFixture.php';
$app->instance(MultilingualInvoicePdfRenderer::class,new MultilingualInvoicePdfRenderer(new InvoicePdfSocketClient($argv[2])));
$worker=app(InvoicePdfService::class);
$storage=app(InvoicePdfStorage::class);
function issueFixture(bool $v2) {
    config(['invoice_lifecycle.pdf_multilingual_enabled'=>$v2]);
    $i=Fixture::draft();
    $i->issuer->update(['name'=>'សាកល្បង']);
    Fixture::enableAllocator();
    config(['invoice_lifecycle.billing_identity_approved'=>true]);
    $s=app(InvoiceLifecycleService::class);
    $p=$s->preview($i->issuer,$i->public_id);
    $s->issue($i->issuer,$i->public_id,$p['version'],(string)Str::uuid(),true);
    return $i->fresh();
}
$i=issueFixture(true);
$row=MarketplaceInvoiceOutbox::query()->where('marketplace_invoice_id',$i->id)->sole();
gate($worker->runOne()==='disabled' && $row->fresh()->attempts===0,'DEFAULT_GATE');
config(['invoice_lifecycle.pdf_enabled'=>true,'invoice_lifecycle.pdf_worker_enabled'=>true,'invoice_lifecycle.pdf_multilingual_enabled'=>false]);
gate($worker->runOne()==='disabled' && $row->fresh()->attempts===0,'V2_GATE');
config(['invoice_lifecycle.pdf_multilingual_enabled'=>true]);
marker('INDEPENDENT_GATES');
$before=Fixture::protectedRecords();
$sealed=MarketplaceInvoiceSnapshot::query()->where('marketplace_invoice_id',$i->id)->sole()->getRawOriginal();
MarketplaceInvoiceDocument::creating(fn()=>false);
try { gate($worker->runOne()==='retry','METADATA_FAILURE_RETRY'); }
finally { MarketplaceInvoiceDocument::flushEventListeners(); }
gate($row->fresh()->state==='pending' && $row->fresh()->attempts===1 && $row->fresh()->available_at->gt(now()),'RETRY_BACKOFF');
gate(!MarketplaceInvoiceDocument::query()->where('marketplace_invoice_id',$i->id)->exists(),'FAILED_METADATA_PERSISTED');
$keys=Storage::disk(InvoicePdfStorage::DISK)->allFiles($i->public_id);
gate(count($keys)===1,'ORPHAN_PUBLICATION');
$path=Storage::disk(InvoicePdfStorage::DISK)->path($keys[0]);
$hash=hash_file('sha256',$path);
$inode=fileinode($path);
// Advance the fixture clock past the actual persisted backoff. Never use a
// stale model to write a timestamp that may compare equal to its old value.
gate($worker->runOne()==='idle','RETRY_NOT_DUE');
$due=$row->fresh()->available_at;
\Illuminate\Support\Carbon::setTestNow($due->copy()->addSecond());
$ready=$row->fresh();
gate($ready->state==='pending' && $ready->available_at->lte(now()) && $ready->attempts===1,'RETRY_DUE_STATE');
$retryResult=$worker->runOne();
echo "RETRY_RESULT=".(in_array($retryResult,['completed','idle','retry','failed','disabled','lost_lease'],true)?$retryResult:'unexpected')."\n";
$retryState=$row->fresh();
echo "RETRY_STATE=".(in_array($retryState->state,['pending','leased','completed','failed'],true)?$retryState->state:'unexpected')."\n";
echo "RETRY_ATTEMPTS=".(int)$retryState->attempts."\n";
gate($retryResult==='completed','RETRY_COMPLETION');
$doc=MarketplaceInvoiceDocument::query()->where('marketplace_invoice_id',$i->id)->sole();
clearstatcache(true,$path);
gate($doc->template_version==='invoice-v2' && $doc->storage_key===$keys[0] && hash_file('sha256',$path)===$hash && fileinode($path)===$inode,'CANONICAL_RETRY_OVERWRITE');
gate($row->fresh()->state==='completed' && $row->fresh()->attempts===2 && $row->fresh()->lease_token===null,'OUTBOX_COMPLETION');
gate($worker->runOne()==='idle','DUPLICATE_DISPATCH');
gate($before===Fixture::protectedRecords() && $sealed===MarketplaceInvoiceSnapshot::query()->where('marketplace_invoice_id',$i->id)->sole()->getRawOriginal(),'PROTECTED_RECORD_DRIFT');
marker('OUTBOX_RETRY_AND_ATOMIC_REPLAY');
$original=$storage->verified($doc,$i->public_id);
gate($worker->download($i->recipient,false,$i->public_id)['bytes']===$original,'ORIGINAL_DOWNLOAD');
config(['invoice_lifecycle.void_enabled'=>true]);
$v=app(InvoiceVoidService::class);
$reason='បោះបង់';
$p=$v->preview($i->issuer,$i->public_id,$reason);
$v->void($i->issuer,$i->public_id,$reason,$p['version'],(string)Str::uuid(),true);
$before=Fixture::protectedRecords();
gate($worker->runOne()==='completed','VOID_WORKER');
$vd=MarketplaceInvoiceDocument::query()->where('marketplace_invoice_id',$i->id)->where('kind','void')->sole();
gate($vd->template_version==='invoice-void-v1' && $vd->storage_key!==$doc->storage_key,'VOID_SEPARATION');
$void=$storage->verified($vd,$i->public_id,'void');
gate($void!==$original && $storage->verified($doc,$i->public_id)===$original && $worker->download($i->recipient,false,$i->public_id)['bytes']===$void,'VOID_DOWNLOAD');
gate($before===Fixture::protectedRecords() && $sealed===MarketplaceInvoiceSnapshot::query()->where('marketplace_invoice_id',$i->id)->sole()->getRawOriginal(),'VOID_RECORD_DRIFT');
marker('VOID_WORKER_AND_ORIGINAL_PRESERVATION');
$j=issueFixture(false);
$r=MarketplaceInvoiceOutbox::query()->where('marketplace_invoice_id',$j->id)->sole();
$before=Fixture::protectedRecords();
for($n=1;$n<=InvoicePdfService::MAX_ATTEMPTS;$n++) {
    gate($worker->runOne()===($n===InvoicePdfService::MAX_ATTEMPTS?'failed':'retry'),'LEGACY_RETRY');
    gate($r->fresh()->attempts===$n,'ATTEMPT_COUNT');
    if($n<InvoicePdfService::MAX_ATTEMPTS) {
        gate($worker->runOne()==='idle','LEGACY_RETRY_NOT_DUE');
        $due=$r->fresh()->available_at;
        \Illuminate\Support\Carbon::setTestNow($due->copy()->addSecond());
        gate($r->fresh()->available_at->lte(now()),'LEGACY_RETRY_DUE');
    }
}
gate($r->fresh()->state==='failed' && !MarketplaceInvoiceDocument::query()->where('marketplace_invoice_id',$j->id)->exists(),'LEGACY_TERMINAL');
config(['invoice_lifecycle.pdf_multilingual_enabled'=>true,'invoice_lifecycle.pdf_recovery_enabled'=>true]);
$recovery=app(InvoicePdfRecovery::class);
$recovery->recover($j->public_id);
try { $recovery->recover($j->public_id); throw new LogicException('REPEATED_RECOVERY_ACCEPTED'); }
catch(RuntimeException $e) { gate($e->getMessage()==='Ineligible recovery.','WRONG_RECOVERY_REJECTION'); }
gate($worker->runOne()==='completed','RECOVERY_WORKER');
gate(MarketplaceInvoiceDocument::query()->where('marketplace_invoice_id',$j->id)->sole()->template_version==='invoice-v2' && $r->fresh()->state==='completed','RECOVERED_ARTIFACT');
gate($before===Fixture::protectedRecords(),'RECOVERY_RECORD_DRIFT');
marker('ONE_TIME_UNICODE_RECOVERY');
gate($worker->runOne()==='idle' && MarketplaceInvoiceDocument::query()->count()===3 && MarketplaceInvoiceOutbox::query()->where('state','completed')->count()===3,'FINAL_STATE');
gate(DB::table('marketplace_invoice_number_reservations')->count()===2,'NUMBER_RESERVATIONS');
gate(DB::table('email_deliveries')->count()===0,'EMAIL_SIDE_EFFECT');
marker('NO_DELIVERY_OR_PAYMENT_SIDE_EFFECTS');
\Illuminate\Support\Carbon::setTestNow();
marker('PHASE5C3C_WORKER');
