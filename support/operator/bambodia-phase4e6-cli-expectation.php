<?php
declare(strict_types=1);
// Configuration-only, no providers or database connections. Nonsecret expectation.
ini_set('display_errors','0');ini_set('log_errors','0');
try {
    $root='/www/wwwroot/bambodia-staging-qa';
    if(PHP_SAPI!=='cli'||realpath($root)!==$root||is_link($root.'/.env')||is_file($root.'/bootstrap/cache/config.php'))exit(90);
    require $root.'/vendor/autoload.php';
    $raw=\Dotenv\Dotenv::createArrayBacked($root)->load();
    foreach(['INVOICES_ENABLED','INVOICES_DRAFT_WRITES_ENABLED'] as $key)
        if(isset($raw[$key])&&!in_array(strtolower($raw[$key]),['false','(false)','0',''],true))exit(91);
    $app=require $root.'/bootstrap/app.php';
    (new \Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables)->bootstrap($app);
    (new \Illuminate\Foundation\Bootstrap\LoadConfiguration)->bootstrap($app);
    $c=$app['config'];$db=$c->get('database.default');$d=$c->get('database.connections.'.$db,[]);
    if(!function_exists('posix_geteuid')||posix_geteuid()!==1000)exit(93);
    foreach(['host'=>['DB_HOST','127.0.0.1'],'port'=>['DB_PORT','3306'],'database'=>['DB_DATABASE',''],'username'=>['DB_USERNAME',''],'unix_socket'=>['DB_SOCKET',''],'password'=>['DB_PASSWORD','']] as $k=>[$envKey,$default])
        if((string)($d[$k]??'')!==(string)($raw[$envKey]??$default))exit(94);
    $identity=hash('sha256',json_encode([$db,$d['host']??null,$d['port']??null,$d['database']??null,$d['username']??null,$d['unix_socket']??null],JSON_THROW_ON_ERROR));
    if($db!=='mysql'||!empty($d['url'])||$c->get('app.env')!=='production'||$c->get('app.debug')!==false||$c->get('mcp.production_enabled')!==true||$c->get('mcp.production_writes_enabled')!==true||$c->get('commerce.enabled')!==true||$c->get('invoices.enabled',false)!==false||$c->get('invoices.draft_writes_enabled',false)!==false||$app->configurationIsCached()||!is_string($c->get('app.key'))||$c->get('app.key')==='')exit(92);
    echo json_encode([
      'app_env'=>$c->get('app.env'),'debug'=>$c->get('app.debug'),'mcp_enabled'=>$c->get('mcp.production_enabled'),
      'mcp_writes'=>$c->get('mcp.production_writes_enabled'),'commerce_enabled'=>$c->get('commerce.enabled'),
      'invoices_enabled'=>$c->get('invoices.enabled',false),'invoice_writes'=>$c->get('invoices.draft_writes_enabled',false),
      'config_cached'=>$app->configurationIsCached(),'mail_driver'=>$c->get('mail.default'),'queue_driver'=>$c->get('queue.default'),
      'disk'=>$c->get('filesystems.default'),'db_identity_sha256'=>$identity,'db_url_absent'=>empty($d['url']),
      'app_key_present'=>true,'php_version_id'=>PHP_VERSION_ID,'worker_uid'=>1000
    ],JSON_THROW_ON_ERROR);
}catch(Throwable $e){fwrite(STDERR,"CONFIG_EXPECTATION_BLOCKED\n");exit(1);}
