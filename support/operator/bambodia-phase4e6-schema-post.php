<?php
declare(strict_types=1);
// Metadata-only post-migration verification. Never run a migration here.
function checkInvoiceSchema(PDO $pdo): void {
    $q=fn($sql)=>$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    $expected=['marketplace_invoices','marketplace_invoice_items','mcp_invoice_operations'];
    $filter="('marketplace_invoices','marketplace_invoice_items','mcp_invoice_operations')";
    $tables=$q("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN $filter ORDER BY TABLE_NAME");
    $must=function($ok,$label){if(!$ok)throw new RuntimeException($label);};
    $must(count($tables)===3 && array_column($tables,'ENGINE')===['InnoDB','InnoDB','InnoDB'],'TABLE_ENGINES');
    $cols=$q("SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN $filter");
    $map=[];foreach($cols as $c)$map[$c['TABLE_NAME']][$c['COLUMN_NAME']]=$c;
    $expectedCols=[
      'marketplace_invoices'=>['id','public_id','marketplace_order_id','issuer_id','recipient_id','currency','subtotal','total','status','due_on','invoice_number','issued_at','voided_at','discarded_at','revision','snapshot_digest','created_at','updated_at'],
      'marketplace_invoice_items'=>['id','marketplace_invoice_id','position','description','quantity','unit_amount','line_total'],
      'mcp_invoice_operations'=>['id','actor_id','request_id','tool','resource_reference','payload_digest','audit_event_id','result','created_at']];
    foreach($expectedCols as $t=>$names){$actual=array_keys($map[$t]);sort($actual);sort($names);$must($actual===$names,'COLUMNS');}
    foreach(['subtotal','total'] as $n)$must($map['marketplace_invoices'][$n]['COLUMN_TYPE']==='decimal(12,2)','MONEY');
    foreach(['unit_amount','line_total'] as $n)$must($map['marketplace_invoice_items'][$n]['COLUMN_TYPE']==='decimal(12,2)','ITEM_MONEY');
    $fk=$q("SELECT k.TABLE_NAME,k.COLUMN_NAME,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME IN $filter AND k.REFERENCED_TABLE_NAME IS NOT NULL");
    $actual=[];foreach($fk as $x){$must($x['DELETE_RULE']==='RESTRICT','DELETE_RULE');$actual[]=implode(':',array_values($x));}
    $want=['marketplace_invoices:marketplace_order_id:marketplace_orders:id:RESTRICT','marketplace_invoices:issuer_id:users:id:RESTRICT','marketplace_invoices:recipient_id:users:id:RESTRICT','marketplace_invoice_items:marketplace_invoice_id:marketplace_invoices:id:RESTRICT','mcp_invoice_operations:actor_id:users:id:RESTRICT','mcp_invoice_operations:resource_reference:marketplace_invoices:public_id:RESTRICT','mcp_invoice_operations:audit_event_id:audit_events:id:RESTRICT'];
    sort($actual);sort($want);$must($actual===$want,'FOREIGN_KEYS');
    $idx=$q("SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN $filter ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX");
    $unique=[];$indexes=[];foreach($idx as $x){$indexes[$x['TABLE_NAME']][$x['INDEX_NAME']][]=$x['COLUMN_NAME'];if((int)$x['NON_UNIQUE']===0)$unique[$x['TABLE_NAME']][$x['INDEX_NAME']][]=$x['COLUMN_NAME'];}
    foreach(['marketplace_invoices'=>[['public_id'],['marketplace_order_id'],['invoice_number']],'marketplace_invoice_items'=>[['marketplace_invoice_id','position']],'mcp_invoice_operations'=>[['actor_id','request_id']]] as $t=>$sets)foreach($sets as $set)$must(in_array($set,$unique[$t],true),'UNIQUE_INDEX');
    foreach([['issuer_id','status','id'],['recipient_id','status','id'],['issued_at']] as $set)$must(in_array($set,$indexes['marketplace_invoices'],true),'QUERY_INDEX');
    $checks=$q("SELECT CONSTRAINT_NAME,ENFORCED FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME IN $filter AND CONSTRAINT_TYPE='CHECK' ORDER BY CONSTRAINT_NAME");
    $must(array_column($checks,'CONSTRAINT_NAME')===['invoice_amount_check','invoice_item_amount_check','invoice_lifecycle_check'] && array_column($checks,'ENFORCED')===['YES','YES','YES'],'CHECK_CONSTRAINTS');
    $must((int)$pdo->query("SELECT COUNT(*) FROM migrations WHERE migration='2026_11_28_120000_create_marketplace_invoice_foundation'")->fetchColumn()===1,'MIGRATION_HISTORY');
    foreach($expected as $t)$must((int)$pdo->query("SELECT COUNT(*) FROM ".$t)->fetchColumn()===0,'DISABLED_TABLE_NOT_EMPTY');
    echo "ADDITIVE_SCHEMA_TABLES=3/3\nADDITIVE_SCHEMA_FOREIGN_KEYS=7/7\nADDITIVE_SCHEMA_CHECKS=3/3\nADDITIVE_SCHEMA_INDEXES=PASS\nTARGET_MIGRATION_HISTORY=PASS\nDISABLED_INVOICE_TABLES_EMPTY=YES\n";
}
