<?php
declare(strict_types=1);
// Internal pipe only: JSON includes DB credentials. Never execute directly to a terminal.
$phase='PIPE_GUARD';
try {
    if (PHP_SAPI !== 'cli' || count($argv)!==2 || $argv[1]!=='--private-parent-pipe' || (fstat(STDOUT)['mode'] & 0170000)!==0010000) exit(90);
    $site='/www/wwwroot/bambodia-staging-qa';
    $phase='AUTOLOAD';
    require $site.'/vendor/autoload.php';
    $phase='DOTENV';
    $e=\Dotenv\Dotenv::parse(file_get_contents($site.'/.env'));
    $v=static fn($k,$d='')=>(string)($e[$k]??$d);
    $phase='CONNECTION_CONFIG';
    $db=$v('DB_DATABASE');$host=$v('DB_HOST','127.0.0.1');$port=$v('DB_PORT','3306');$sock=$v('DB_SOCKET');
    if($v('DB_CONNECTION')!=='mysql'||!in_array($v('DB_URL'),['','null'],true)||$v('DB_PREFIX')!==''
       ||!preg_match('/^[A-Za-z0-9_-]+$/D',$db)||!in_array($host,['localhost','127.0.0.1'],true)
       ||!ctype_digit($port)||($sock!==''&&!preg_match('#^/[A-Za-z0-9_./-]+$#D',$sock)))exit(91);
    $phase='CONNECT';
    $pdo=new PDO($sock!==''?"mysql:unix_socket=$sock;dbname=$db;charset=utf8mb4":"mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4",
        $v('DB_USERNAME'),$v('DB_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>5]);
    $phase='READ_ONLY_TRANSACTION';
    $pdo->exec('SET SESSION TRANSACTION READ ONLY');$pdo->beginTransaction();
    $q=static fn($s)=>$pdo->query($s);
    $phase='DATABASE_IDENTITY';
    if($q('SELECT DATABASE()')->fetchColumn()!==$db)exit(92);
    $phase='SCHEMA_DEFAULTS';
    $schema=$q('SELECT DEFAULT_CHARACTER_SET_NAME,DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=DATABASE()')->fetch(PDO::FETCH_NUM);
    $phase='TABLE_INVENTORY';
    $tables=$q("SELECT TABLE_NAME,TABLE_TYPE,COALESCE(ENGINE,'') FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_NUM);
    $phase='OBJECT_INVENTORY';
    $objects=[];
    foreach(['TRIGGER'=>['TRIGGERS','TRIGGER_SCHEMA','TRIGGER_NAME'],'ROUTINE'=>['ROUTINES','ROUTINE_SCHEMA','ROUTINE_NAME'],'EVENT'=>['EVENTS','EVENT_SCHEMA','EVENT_NAME']] as $k=>[$table,$col,$name])
        $objects[$k]=$q("SELECT $name FROM information_schema.$table WHERE $col=DATABASE() ORDER BY $name")->fetchAll(PDO::FETCH_COLUMN);
    $critical=['marketplace_invoices','marketplace_invoice_items','mcp_invoice_operations','mcp_project_operations','contract_milestones','freelance_contracts','audit_events','migrations','users'];
    $phase='CRITICAL_COUNTS';
    $counts=[];
    foreach($critical as $t)$counts[$t]=(int)$q("SELECT COUNT(*) FROM `$t`")->fetchColumn();
    $absent=['marketplace_invoice_number_reservations','marketplace_invoice_snapshots','marketplace_invoice_documents','marketplace_invoice_voids','marketplace_invoice_outbox'];
    $names=array_column($tables,0);
    $phase='MIGRATION_RECORD';
    $migration=(int)$q("SELECT COUNT(*) FROM migrations WHERE migration='2026_11_29_120000_create_invoice_lifecycle_foundation'")->fetchColumn();
    $phase='PRINCIPAL';
    $principal=(string)$q('SELECT CURRENT_USER()')->fetchColumn();
    $at=strrpos($principal,'@');if($at===false)exit(93);
    $grantee=$pdo->quote(substr($principal,0,$at)).'@'.$pdo->quote(substr($principal,$at+1));
    $phase='DIRECT_GRANTS';
    $st=$pdo->prepare("SELECT PRIVILEGE_TYPE FROM information_schema.USER_PRIVILEGES WHERE GRANTEE=?");
    $st->execute([$grantee]);$priv=$st->fetchAll(PDO::FETCH_COLUMN);$st->closeCursor();
    $phase='SCHEMA_GRANTS';
    $st=$pdo->prepare("SELECT PRIVILEGE_TYPE FROM information_schema.SCHEMA_PRIVILEGES WHERE GRANTEE=? AND TABLE_SCHEMA=DATABASE()");
    $st->execute([$grantee]);$priv=array_unique(array_merge($priv,$st->fetchAll(PDO::FETCH_COLUMN)));$st->closeCursor();
    $required=['SELECT','INSERT','CREATE','REFERENCES','TRIGGER','ALTER','INDEX'];
    $phase='FEATURE_FLAGS';
    $flags=[];
    foreach(['MCP_CONTRACT_MILESTONE_WRITES_ENABLED','MCP_INVOICE_LIFECYCLE_READ_ENABLED','MCP_INVOICE_LIFECYCLE_WRITE_ENABLED','INVOICES_NATIVE_ISSUANCE_ENABLED','INVOICES_ISSUANCE_ENABLED','INVOICES_BILLING_IDENTITY_APPROVED','INVOICES_NUMBERING_RECONCILED','INVOICES_VOID_ENABLED','INVOICES_PDF_ENABLED','INVOICES_PDF_MULTILINGUAL_ENABLED','INVOICES_PDF_RECOVERY_ENABLED','INVOICES_PDF_WORKER_ENABLED','INVOICES_DELIVERY_ENABLED','INVOICES_DELIVERY_WORKER_ENABLED'] as $k)
        if(array_key_exists($k,$e))$flags[$k]=strtolower(trim((string)$e[$k]));
    $phase='BINLOG';
    $bin=(int)$q('SELECT @@global.log_bin')->fetchColumn();
    $phase='ROLLBACK';
    $pdo->rollBack();
    $phase='ENCODE';
    echo json_encode(['db'=>$db,'host'=>$host,'port'=>$port,'socket'=>$sock,'user'=>$v('DB_USERNAME'),'password'=>$v('DB_PASSWORD'),
      'schema'=>$schema,'tables'=>$tables,'objects'=>$objects,'counts'=>$counts,'missing_privileges'=>array_values(array_diff($required,$priv)),
      'lifecycle_present'=>count(array_intersect($absent,$names)),'migration'=>$migration,'binlog'=>$bin,'flags'=>(object)$flags],JSON_THROW_ON_ERROR);
} catch(Throwable $e){
    fwrite(STDERR,'DB_CAPTURE_STAGE='.$phase."\n");
    if($e instanceof PDOException){
        $state=(string)($e->errorInfo[0]??$e->getCode());
        $native=(string)($e->errorInfo[1]??'');
        if(preg_match('/^[A-Z0-9]{5}$/D',$state))fwrite(STDERR,'DB_CAPTURE_SQLSTATE='.$state."\n");
        if(preg_match('/^[0-9]{1,6}$/D',$native))fwrite(STDERR,'DB_CAPTURE_NATIVE_CODE='.$native."\n");
    }
    exit(94);
}
