<?php
/** QA-only loopback HTTP front controller; never install into a webroot. */
declare(strict_types=1);
$root=dirname(__DIR__);
require __DIR__.'/phase4f8a-http-diagnostics.php';
$checks=[
    'ROOT'=>preg_match('#^/var/tmp/bambodia-phase4f8a-runtime\.[A-Za-z0-9]+$#D',$root)===1,
    'SAPI'=>PHP_SAPI==='cli-server','HTTP_FLAG'=>getenv('QA_PHASE4F8A_HTTP')==='1',
    'ENV_APP'=>getenv('APP_ENV')==='testing',
    'ENV_SOCKET'=>getenv('DB_SOCKET')===$root.'/mysql/mysql.sock',
    'ENV_DATABASE'=>getenv('DB_DATABASE')==='bambodia_invoice_oauthqa',
    'ENV_DB_URL'=>getenv('DB_URL')==='','REMOTE'=>($_SERVER['REMOTE_ADDR']??'')==='127.0.0.1',
    'HOST'=>($_SERVER['HTTP_HOST']??'')==='bambodia.com',
    'URI'=>($_SERVER['REQUEST_URI']??'')==='/mcp','METHOD'=>($_SERVER['REQUEST_METHOD']??'')==='POST',
];
if($checks['ROOT']&&$checks['SAPI']&&$checks['HTTP_FLAG']){
    Phase4F8AHttpDiagnostics::record($root,$checks+Phase4F8AHttpDiagnostics::environmentChecks());
}
if(!Phase4F8AHttpDiagnostics::allPass($checks))Phase4F8AHttpDiagnostics::reject('REQUEST_GUARD',403);
// Model the HTTPS reverse-proxy request context on an isolated cleartext
// loopback socket. This is not a TLS or live FPM parity test.
$_SERVER['HTTPS']='on';$_SERVER['SERVER_PORT']='443';
try{
    require $root.'/vendor/autoload.php';
    $app=require $root.'/bootstrap/app.php';
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
}catch(\Throwable $e){
    Phase4F8AHttpDiagnostics::record($root,['BOOTSTRAP'=>false]);throw $e;
}
Phase4F8AHttpDiagnostics::record($root,['BOOTSTRAP'=>true]);
$checks=[
    'APP_ENV'=>$app->environment('testing'),
    'DB_DRIVER'=>config('database.default')==='mysql',
    'DB_SOCKET'=>config('database.connections.mysql.unix_socket')===getenv('DB_SOCKET'),
    'DB_DATABASE'=>config('database.connections.mysql.database')==='bambodia_invoice_oauthqa',
    'DB_URL_EMPTY'=>!config('database.connections.mysql.url'),
    'MAIL_ARRAY'=>config('mail.default')==='array',
];
Phase4F8AHttpDiagnostics::record($root,$checks);
if(!Phase4F8AHttpDiagnostics::allPass($checks)){
    Phase4F8AHttpDiagnostics::record($root,['DB_IDENTITY'=>null]);
    Phase4F8AHttpDiagnostics::reject('CONFIG_GUARD',503);
}
try{
    $identity=\Illuminate\Support\Facades\DB::selectOne('SELECT DATABASE() AS db')->db==='bambodia_invoice_oauthqa';
}catch(\Throwable $e){
    Phase4F8AHttpDiagnostics::record($root,['DB_IDENTITY'=>false]);throw $e;
}
Phase4F8AHttpDiagnostics::record($root,['DB_IDENTITY'=>$identity]);
if(!$identity)Phase4F8AHttpDiagnostics::reject('CONFIG_GUARD',503);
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
Phase4F8AHttpDiagnostics::record($root,[
    'MCP_ENABLED'=>config('mcp.production_enabled')===true,
    'MCP_WRITES_ENABLED'=>config('mcp.production_writes_enabled')===true,
    'CANONICAL_ISSUER'=>\App\Support\Mcp\McpResource::issuer()==='https://bambodia.com',
    'INVOICE_FLAGS'=>config('commerce.enabled')===true&&config('invoices.enabled')===true&&config('invoices.draft_writes_enabled')===true
        &&config('invoice_lifecycle.issuance_enabled')===true&&config('invoice_lifecycle.void_enabled')===true
        &&config('invoice_lifecycle.mcp_read_enabled')===true&&config('invoice_lifecycle.mcp_write_enabled')===true,
    'WORKERS_DISABLED'=>config('invoice_lifecycle.pdf_worker_enabled')===false&&config('invoice_lifecycle.delivery_worker_enabled')===false&&config('invoice_lifecycle.delivery_enabled')===false,
    'MAINTENANCE_CLEAR'=>!$app->isDownForMaintenance(),
    'REQUEST_SECURE'=>$request->isSecure(),'REQUEST_HOST'=>$request->getHost()==='bambodia.com',
    'REQUEST_PATH'=>$request->is('mcp'),'BEARER_PRESENT'=>is_string($request->bearerToken())&&$request->bearerToken()!=='',
]);
try{$response=$kernel->handle($request);}
catch(\Throwable $e){Phase4F8AHttpDiagnostics::record($root,['KERNEL_DISPATCH'=>false]);throw $e;}
Phase4F8AHttpDiagnostics::record($root,['KERNEL_DISPATCH'=>true]);
$response->send();
$kernel->terminate($request,$response);
