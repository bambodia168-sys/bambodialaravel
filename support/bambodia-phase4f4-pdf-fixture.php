<?php
// Pure synthetic renderer fixture; does not bootstrap Laravel or connect to a database.
declare(strict_types=1);
if(getenv('GITHUB_ACTIONS')!=='true'||getenv('APP_ENV')!=='testing'||!isset($argv[1]))exit(1);
require dirname(__DIR__).'/app/Support/Invoices/InvoicePdfRenderer.php';
$d=['template_version'=>'invoice-v1','tax_invoice'=>false,'invoice_number'=>'inv-8361925047',
    'currency'=>'USD','subtotal'=>'45.00','total'=>'45.00','issuer'=>['display_name'=>'Example Creator'],
    'recipient'=>['display_name'=>'Example Customer'],'order_reference'=>'1000000001',
    'issued_at'=>'2026-11-29T05:00:00+00:00','due_on'=>null,
    'items'=>[['quantity'=>1,'line_total'=>'45.00','description'=>'Synthetic sealed invoice item']]];
$pdf=(new \App\Support\Invoices\InvoicePdfRenderer)->render($d);
if(file_put_contents($argv[1],$pdf)!==strlen($pdf))exit(1);
