<?php
declare(strict_types=1);
// Operator-only metadata preflight. No Laravel bootstrap, migrations or writes.
ini_set('display_errors','0');ini_set('log_errors','0');
$pdo=null;$step='identity';
function must(bool $ok,string $label): void { if(!$ok) throw new RuntimeException($label); }
try {
    $root='/www/wwwroot/bambodia-staging-qa';
    must(PHP_SAPI==='cli' && PHP_VERSION_ID>=80500 && realpath($root)===$root,'CLI_ROOT');
    must(!is_file($root.'/bootstrap/cache/config.php'),'CONFIG_CACHE');
    must(!is_link($root.'/.env') && is_file($root.'/.env'),'ENV_PATH');
    require $root.'/vendor/autoload.php';
    $env=\Dotenv\Dotenv::createArrayBacked($root)->load();
    must(($env['DB_CONNECTION']??'')==='mysql' && empty($env['DB_URL']),'DB_DRIVER_URL');
    foreach(['INVOICES_ENABLED','INVOICES_DRAFT_WRITES_ENABLED'] as $flag)
        must(!isset($env[$flag]) || in_array(strtolower($env[$flag]),['false','(false)','0',''],true),'FEATURE_FLAG');
    $db=$env['DB_DATABASE']??'';$host=$env['DB_HOST']??'127.0.0.1';$port=$env['DB_PORT']??'3306';$sock=$env['DB_SOCKET']??'';
    must(preg_match('/^[A-Za-z0-9_]+$/D',$db)===1 && in_array($host,['localhost','127.0.0.1','::1'],true) && preg_match('/^[0-9]{1,5}$/D',$port)===1,'DB_ENDPOINT');
    must($sock==='' || (preg_match('#^/[A-Za-z0-9_./-]+$#D',$sock)===1 && file_exists($sock)),'SOCKET');
    $dsn='mysql:'.($sock!==''?'unix_socket='.$sock:'host='.$host.';port='.$port).';dbname='.$db.';charset=utf8mb4';
    $options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>5,\Pdo\Mysql::ATTR_MULTI_STATEMENTS=>false];
    if(!empty($env['MYSQL_ATTR_SSL_CA'])) $options[\Pdo\Mysql::ATTR_SSL_CA]=$env['MYSQL_ATTR_SSL_CA'];
    $pdo=new PDO($dsn,$env['DB_USERNAME']??'',$env['DB_PASSWORD']??'',$options);
    $pdo->exec('START TRANSACTION READ ONLY');
    $identity=$pdo->query('SELECT DATABASE() db, VERSION() version, @@foreign_key_checks fk')->fetch(PDO::FETCH_ASSOC);
    must($identity['db']===$db && str_starts_with($identity['version'],'8.') && (int)$identity['fk']===1,'DB_IDENTITY');
    $mode=$argv[1]??'';
    if($mode==='privileges'){
        $principal=$pdo->query("SELECT CONCAT(QUOTE(SUBSTRING_INDEX(CURRENT_USER(),'@',1)),'@',QUOTE(SUBSTRING_INDEX(CURRENT_USER(),'@',-1)))")->fetchColumn();
        $q=$pdo->prepare("SELECT PRIVILEGE_TYPE FROM information_schema.USER_PRIVILEGES WHERE GRANTEE=? UNION SELECT PRIVILEGE_TYPE FROM information_schema.SCHEMA_PRIVILEGES WHERE GRANTEE=? AND TABLE_SCHEMA=DATABASE()");
        $q->execute([$principal,$principal]);$grants=$q->fetchAll(PDO::FETCH_COLUMN);
        foreach(['SELECT','INSERT','CREATE','ALTER','INDEX','REFERENCES'] as $p)must(in_array($p,$grants,true),'DIRECT_MIGRATION_PRIVILEGES');
        echo "DIRECT_MIGRATION_PRIVILEGES=PASS\n";
    }elseif($mode==='post'){
        require __DIR__.'/bambodia-phase4e6-schema-post.php';
        checkInvoiceSchema($pdo);
    }else throw new RuntimeException('MODE');
    $pdo->exec('ROLLBACK');
    echo "READ_ONLY_TRANSACTION_ROLLED_BACK=YES\n";
}catch(Throwable $e){
    if($pdo instanceof PDO){try{$pdo->exec('ROLLBACK');}catch(Throwable){}}
    $reason=$e instanceof RuntimeException&&preg_match('/^[A-Z_]+$/D',$e->getMessage())?$e->getMessage():'PRIVATE_ERROR';
    fwrite(STDERR,"RELEASE_DB_CHECK_BLOCKED=".$reason."\n");exit(1);
}
