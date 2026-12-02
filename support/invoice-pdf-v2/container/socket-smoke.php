<?php

declare(strict_types=1);

require __DIR__.'/InvoicePdfSocketClient.php';

$client = new \App\Support\Invoices\InvoicePdfSocketClient($argv[1]);
$d = [
    'template_version'=>'invoice-v1','tax_invoice'=>false,
    'invoice_number'=>'inv-1234567890','currency'=>'USD',
    'total'=>'19.95','subtotal'=>'19.95',
    'items'=>[['quantity'=>1,'line_total'=>'19.95','description'=>'សេវាកម្ម']],
    'issuer'=>['display_name'=>'សុភា'],
    'recipient'=>['display_name'=>'វិចិត្រ'],
    'order_reference'=>'1234567890',
    'issued_at'=>'2026-01-01T00:00:00+00:00','due_on'=>'2026-01-31',
];
$expected = [$argv[2], $argv[3]];
foreach ([false,true] as $i=>$void) {
    if ($void) {
        $d['void']=['reason'=>'បោះបង់','voided_at'=>'2026-01-02T00:00:00+00:00'];
    }
    $bytes = $client->render($d);
    if (!hash_equals($expected[$i],hash('sha256',$bytes))) {
        throw new RuntimeException('Bridge output differs from accepted direct renderer.');
    }
    echo ($void?'VOID':'ORIGINAL')."_PDF_BYTES_MATCH=PASS\n";
}
$d['issuer']['display_name']="invalid\x01name";
try {
    $client->render($d);
    throw new LogicException('Invalid input accepted.');
} catch (RuntimeException $e) {
    if ($e->getMessage()!=='Rendering rejected.') {
        throw $e;
    }
}
echo "INVALID_INPUT_REJECTED=PASS\n";
echo "PHP_SOCKET_BRIDGE=PASS\n";
