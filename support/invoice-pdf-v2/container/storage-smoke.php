<?php

declare(strict_types=1);

// Standalone framework storage integration. No application bootstrap, dotenv,
// DB manager, queue, mail, scheduler, or production storage configured.
require $argv[1];
require __DIR__.'/InvoicePdfSocketClient.php';
require __DIR__.'/MultilingualInvoicePdfRenderer.php';
require __DIR__.'/InvoicePdfStorage.php';

use App\Models\MarketplaceInvoiceDocument;
use App\Support\Invoices\{InvoicePdfSocketClient, MultilingualInvoicePdfRenderer, InvoicePdfStorage};
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Support\Facades\Facade;

function gate(bool $condition, string $label): void {
    if (!$condition) {
        throw new RuntimeException($label);
    }
}
function rejects(callable $f, string $label): void {
    try { $f(); } catch (RuntimeException $e) { echo $label."=PASS\n"; return; }
    throw new LogicException($label.' accepted unexpectedly');
}

$root = $argv[3];
gate(preg_match('#^/run/bambodia-invoice-renderer-[a-zA-Z0-9]+/fixture/storage$#D', $root) === 1, 'unsafe fixture root');
gate(!file_exists($root) && !is_link($root), 'fixture root must not exist');
$app = new Container;
Container::setInstance($app);
$app->instance('config', new Repository([
    'filesystems'=>['default'=>'invoice_private','disks'=>['invoice_private'=>[
        'driver'=>'local','root'=>$root,'visibility'=>'private','serve'=>false,'throw'=>true,
    ]]],
]));
$app->instance('filesystem',new FilesystemManager($app));
Facade::setFacadeApplication($app);
gate(!$app->bound('db') && !$app->bound('mail.manager'), 'unexpected service');
$renderer = new MultilingualInvoicePdfRenderer(new InvoicePdfSocketClient($argv[2]));
$storage = new InvoicePdfStorage;
$id = '00000000-0000-4000-8000-000000000001';
$d = [
    'template_version'=>'invoice-v1','tax_invoice'=>false,
    'invoice_number'=>'inv-1234567890','currency'=>'USD',
    'total'=>'19.95','subtotal'=>'19.95',
    'items'=>[['quantity'=>1,'line_total'=>'19.95','description'=>'សេវាកម្ម']],
    'issuer'=>['display_name'=>'សុភា'],'recipient'=>['display_name'=>'វិចិត្រ'],
    'order_reference'=>'1234567890','issued_at'=>'2026-01-01T00:00:00+00:00',
    'due_on'=>'2026-01-31',
];
$original = $renderer->render($d);
gate(hash_equals($argv[4],hash('sha256',$original)), 'original digest');
$a = $storage->publish($id,$original);
$path = $root.'/'.$a['storage_key'];
$originalStat = stat($path);
gate(($originalStat['mode'] & 0777)===0600, 'file mode');
gate((fileperms($root) & 0777)===0700 && (fileperms(dirname($path)) & 0777)===0700, 'directory mode');
gate($originalStat['uid']===1000 && realpath($path)===$path, 'storage identity');
$doc = (new MarketplaceInvoiceDocument)->forceFill([...$a,'kind'=>'original','template_version'=>'invoice-v2']);
gate($storage->verified($doc,$id)===$original, 'verified original');
echo "PRIVATE_ORIGINAL_STORAGE=PASS\n";
gate($storage->publish($id,$original)===$a, 'replay metadata');
clearstatcache(true,$path);
gate(fileinode($path)===$originalStat['ino'] && hash_file('sha256',$path)===$a['content_sha256'], 'replay replaced canonical bytes');
echo "CANONICAL_REPLAY_NO_OVERWRITE=PASS\n";
$d['void']=['reason'=>'បោះបង់','voided_at'=>'2026-01-02T00:00:00+00:00'];
$void = $renderer->render($d);
gate(hash_equals($argv[5],hash('sha256',$void)), 'void digest');
$b = $storage->publish($id,$void);
gate($a['storage_key']!==$b['storage_key'], 'void replaced original');
$voidDoc = (new MarketplaceInvoiceDocument)->forceFill([...$b,'kind'=>'void','template_version'=>'invoice-void-v1']);
gate($storage->verified($voidDoc,$id,'void')===$void && $storage->verified($doc,$id)===$original, 'independent artifacts');
echo "VOID_ARTIFACT_SEPARATION=PASS\n";
rejects(fn()=> $storage->verified($voidDoc,$id,'original'),'WRONG_KIND_REJECTION');
$bad = (clone $doc)->forceFill(['byte_size'=>1]);
rejects(fn()=> $storage->verified($bad,$id),'METADATA_MISMATCH_REJECTION');
file_put_contents($path,'tampered');
rejects(fn()=> $storage->verified($doc,$id),'CORRUPT_ARTIFACT_REJECTION');
rejects(fn()=> $storage->publish($id,$original),'CORRUPT_ARTIFACT_NO_OVERWRITE');
gate(file_get_contents($path)==='tampered','corrupt original overwritten');
unlink($path);
symlink($root.'/'.$b['storage_key'],$path);
rejects(fn()=> $storage->publish($id,$original),'SYMLINK_ARTIFACT_REJECTION');
gate(is_link($path) && $storage->verified($voidDoc,$id,'void')===$void,'symlink target modified');
unlink($path);
echo "NO_APPLICATION_BOOTSTRAP_OR_DATABASE=PASS\n";
echo "PHASE5C3B_STORAGE_INTEGRATION=PASS\n";
