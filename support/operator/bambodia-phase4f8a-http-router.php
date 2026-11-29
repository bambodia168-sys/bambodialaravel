<?php
/** QA-only loopback HTTP front controller; never install into a webroot. */
declare(strict_types=1);
$root=dirname(__DIR__);
if(PHP_SAPI!=='cli-server'||getenv('QA_PHASE4F8A_HTTP')!=='1'||getenv('APP_ENV')!=='testing'
    ||!preg_match('#^/var/tmp/bambodia-phase4f8a-runtime\.[A-Za-z0-9]+$#D',$root)
    ||getenv('DB_SOCKET')!==$root.'/mysql/mysql.sock'||getenv('DB_DATABASE')!=='bambodia_invoice_oauthqa'
    ||getenv('DB_URL')!==''||($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1'
    ||($_SERVER['HTTP_HOST']??'')!=='bambodia.com'||($_SERVER['REQUEST_URI']??'')!=='/mcp'
    ||($_SERVER['REQUEST_METHOD']??'')!=='POST'){
    http_response_code(403);exit;
}
// Model the HTTPS reverse-proxy request context on an isolated cleartext
// loopback socket. This is not a TLS or live FPM parity test.
$_SERVER['HTTPS']='on';$_SERVER['SERVER_PORT']='443';
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!$app->environment('testing')||config('database.default')!=='mysql'
    ||config('database.connections.mysql.unix_socket')!==getenv('DB_SOCKET')
    ||config('database.connections.mysql.database')!=='bambodia_invoice_oauthqa'
    ||config('database.connections.mysql.url')||config('mail.default')!=='array'
    ||\Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS db')->db!=='bambodia_invoice_oauthqa'){
    http_response_code(503);exit;
}
config(['app.url'=>'https://bambodia.com','commerce.enabled'=>true,'invoices.enabled'=>true,'invoices.draft_writes_enabled'=>true,
    'mcp.production_enabled'=>true,'mcp.production_writes_enabled'=>true,'cache.default'=>'file','session.driver'=>'array',
    'invoice_lifecycle.issuance_enabled'=>true,'invoice_lifecycle.numbering_reconciled'=>true,
    'invoice_lifecycle.billing_identity_approved'=>true,'invoice_lifecycle.void_enabled'=>true,
    'invoice_lifecycle.mcp_read_enabled'=>true,'invoice_lifecycle.mcp_write_enabled'=>true,
    'invoice_lifecycle.pdf_enabled'=>true,'invoice_lifecycle.pdf_multilingual_enabled'=>false,
    'invoice_lifecycle.pdf_worker_enabled'=>false,'invoice_lifecycle.delivery_enabled'=>false,'invoice_lifecycle.delivery_worker_enabled'=>false]);
\Illuminate\Support\Facades\Http::preventStrayRequests();
\Illuminate\Support\Facades\Mail::fake();
\Illuminate\Support\Facades\Queue::fake();
\Illuminate\Support\Facades\DB::statement('SET SESSION innodb_lock_wait_timeout=20');
$kernel=$app->make(\Illuminate\Contracts\Http\Kernel::class);
$request=\Illuminate\Http\Request::capture();
$response=$kernel->handle($request);
$response->send();
$kernel->terminate($request,$response);
