<?php
declare(strict_types=1);

// Root-installed CLI entry point. No caller-controlled application or socket path.
use App\Support\Invoices\{InvoicePdfService,InvoicePdfSocketClient,MultilingualInvoicePdfRenderer};
use Illuminate\Support\Facades\DB;

function fail(string $code): never {
    fwrite(STDERR,$code."\n");
    exit(1);
}
function gate(bool $ok,string $code): void { if (!$ok) fail($code); }
const SITE='/www/wwwroot/bambodia-staging-qa';
const SOCKET='/run/bambodia-invoice-renderer/ipc/render.sock';
const STORAGE=SITE.'/storage/app/private/invoice-pdfs';
const WORKER_UID=62000;
gate(PHP_SAPI==='cli' && count($argv)===2 && in_array($argv[1],['--check','--run'],true),'INVALID_WORKER_INVOCATION');
gate(function_exists('posix_geteuid') && posix_geteuid()===WORKER_UID && posix_getegid()===WORKER_UID,'WORKER_IDENTITY_MISMATCH');
umask(0077);
set_exception_handler(static function(Throwable $e): void { fail('WORKER_UNEXPECTED_FAILURE'); });
gate(realpath(SITE)===SITE && realpath(STORAGE)===STORAGE && !is_link(STORAGE),'UNSAFE_APPLICATION_STORAGE');
gate(fileowner(STORAGE)===WORKER_UID && filegroup(STORAGE)===WORKER_UID && (fileperms(STORAGE)&0777)===0700,'PRIVATE_STORAGE_MODE_MISMATCH');
gate(is_readable(SITE.'/.env') && !is_writable(SITE.'/.env') && !is_writable(SITE.'/app') && !is_writable(SITE.'/vendor'),'APPLICATION_CODE_OR_CONFIG_WRITABLE');
gate(!is_writable('/var/run/docker.sock'),'DOCKER_ACCESS_REJECTED');
foreach (['/run/bambodia-invoice-renderer'=>[0,62000,0710],'/run/bambodia-invoice-renderer/ipc'=>[65532,62000,0710],SOCKET=>[65532,62000,0660]] as $path=>$expected) {
    clearstatcache(true,$path);
    gate(!is_link($path) && realpath($path)===$path,'UNSAFE_RENDERER_PATH');
    $st=@stat($path);
    gate(is_array($st) && [$st['uid'],$st['gid'],$st['mode']&0777]===$expected,'RENDERER_PERMISSION_MISMATCH');
}
gate(filetype(SOCKET)==='socket','RENDERER_NOT_READY');
chdir(SITE);
require SITE.'/vendor/autoload.php';
$app=require SITE.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(static function(Throwable $e): void { fail('WORKER_UNEXPECTED_FAILURE'); });
gate($app->basePath()===SITE && $app->environment('production'),'UNEXPECTED_APPLICATION_ENVIRONMENT');
gate(config('filesystems.disks.invoice_private.driver')==='local' && config('filesystems.disks.invoice_private.root')===STORAGE && config('filesystems.disks.invoice_private.serve')===false,'UNEXPECTED_PRIVATE_DISK');
gate(DB::connection()->getDriverName()==='mysql','UNEXPECTED_DATABASE_DRIVER');
$db=DB::connection()->getDatabaseName();
gate(is_string($db) && $db!=='' && DB::selectOne('SELECT DATABASE() AS db')->db===$db,'DATABASE_IDENTITY_MISMATCH');
// Check that ordinary dependency resolution succeeds without injecting a socket.
$app->make(InvoicePdfService::class);
// Only this fixed, explicitly composed CLI entry point injects the renderer.
$app->instance(MultilingualInvoicePdfRenderer::class,new MultilingualInvoicePdfRenderer(new InvoicePdfSocketClient(SOCKET)));
$service=$app->make(InvoicePdfService::class);
if ($argv[1]==='--check') {
    echo "WORKER_COMPOSITION=PASS\n";
    echo "PDF_ENABLED=".(InvoicePdfService::enabled()?'YES':'NO')."\n";
    echo "WORKER_GATE=".(config('invoice_lifecycle.pdf_worker_enabled')===true?'YES':'NO')."\n";
    echo "OUTBOX_NOT_PROCESSED=YES\n";
    exit(0);
}
// Do not claim an outbox row when the independently gated renderer is unavailable.
if (!InvoicePdfService::enabled() || config('invoice_lifecycle.pdf_worker_enabled')!==true) {
    echo "WORKER_RESULT=disabled\n";exit(0);
}
if (config('invoice_lifecycle.pdf_multilingual_enabled')!==true) fail('MULTILINGUAL_GATE_REQUIRED');
$stream=@stream_socket_client('unix://'.SOCKET,$errno,$error,2);
gate(is_resource($stream),'RENDERER_UNAVAILABLE');
stream_set_timeout($stream,2);
stream_socket_shutdown($stream,STREAM_SHUT_WR);
$reply='';
while(strlen($reply)<5 && !feof($stream)) {
    $chunk=fread($stream,5-strlen($reply));
    if ($chunk===false || $chunk==='') break;
    $reply.=$chunk;
}
fclose($stream);
gate($reply==="\x01\x00\x00\x00\x00",'RENDERER_NOT_READY');
$result=$service->runOne();
gate(in_array($result,['completed','idle','disabled','retry','failed','lost_lease'],true),'UNKNOWN_WORKER_RESULT');
echo 'WORKER_RESULT='.$result."\n";
exit(in_array($result,['completed','idle','disabled'],true)?0:1);
