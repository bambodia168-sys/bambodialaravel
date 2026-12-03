#!/usr/bin/python3
"""Phase 6A.4 authenticated invoice PDF status READ acceptance. No live bootstrap or database."""
import hashlib,json,os,pathlib,pwd,re,shutil,stat,subprocess,tempfile,zipfile
os.umask(0o077)
STAGE=pathlib.Path("/var/tmp/bambodia-phase4f7a-review.oMzjSQ8L")
MANIFEST="5f7dd732b6ec9369a87f94ebd6a5b8fd7476d2d8f9c28aaccc2db152bfeb3af0"
ARCHIVE=pathlib.Path("/var/tmp/bambodia-phase6a-source-80xbycq3.zip")
ARCHIVE_SHA="9312258e413ef3d39b64275bbe79634e06d33561d13dc1a54f0c1de2a15a0ee1"
GIT=pathlib.Path("/var/tmp/bambodia-phase6a2-git-sca1kve_")
BASE_CANDIDATE="4eef4764100c9cf83307fbf17f750fdd89c1c342"
CANDIDATE="f47bd92a1f094b5fa03ff3103a7800c0181eb7e9"
SUPPORT_CANDIDATE="bea4c369870cffbba581d368f95f06ce29b0607f"
SUPPORT_FILES={"app/Http/Controllers/Api/BambodiaMcpController.php":"2a3a02370179d2f00de33542cf0d085227eec0cf","app/Support/Mcp/OperationalSupportReader.php":"9b6744864db70b12eaabd0d167186b8ebb6dcfa4","app/Support/Mcp/OperationalSupportTools.php":"580866be1d9ef373b3fbdbf950e39e2149251d97"}
PDF_CANDIDATE="4510b2ad57d91bcccbe095fd3bec0e1e5cf1ff16"
PDF_FILES={"app/Http/Controllers/Api/BambodiaMcpController.php":"5cb3b3b7e5b7bdd0d48caaff90bcc0fa381e46fc","app/Support/Mcp/OperationalInvoicePdfStatusReader.php":"9d3fccb80193f66332e7787267e523729420684b","app/Support/Mcp/OperationalInvoicePdfStatusTools.php":"b40d490583de50e3eff7f4ea64ec697f396926ed"}
CORRECTED={"app/Support/Mcp/OperationalReviewQueueReader.php","tests/Feature/OperationalReviewQueueReaderTest.php"}
PHP="/www/server/php/85/bin/php"
PINS={
    "app/Models/MarketplaceInvoiceDocument.php": "90d0f561435a817ff12553acba9f2df1f3e02ab4",
    "app/Models/MarketplaceInvoiceNumberReservation.php": "85c6148f94ab807d251458e317c43aeb2767e3b2",
    "app/Models/MarketplaceInvoiceOutbox.php": "30b8c67fd7271ebc76cbb9881a3587202bdc0e0e",
    "app/Models/MarketplaceInvoiceSnapshot.php": "5ec390825d8b8a5361e23220e07fc832b5247a4d",
    "app/Models/MarketplaceInvoiceVoid.php": "8a15171804f557bc06acf7a28a57f6ede15bc212",
    "app/Policies/MarketplaceInvoicePolicy.php": "c1b79b339e4556e8721e748ebfc90335f66ebb1f",
    "app/Support/Invoices/InvoiceDeliveryCopy.php": "b87ed4a830c3039de2e0a750a56a67b77cc30bce",
    "app/Support/Invoices/InvoiceDeliveryService.php": "0acdea1c637faaceaabaa387bf07347a6cab5f54",
    "app/Support/Invoices/InvoiceDraftService.php": "278224028cddcc47f3bbf0e3a38fa5c167b8c0bf",
    "app/Support/Invoices/InvoiceLifecycleService.php": "cd45a576bcc9ef5e35ef4c2b7f3677210d44fe96",
    "app/Support/Invoices/InvoiceNumberAllocator.php": "d9a3e504ad376b051453938cb124ca4c69da4d8f",
    "app/Support/Invoices/InvoicePdfRecovery.php": "2fe53e836ec6a58e9b8217971752024f598328c0",
    "app/Support/Invoices/InvoicePdfRenderer.php": "b48135b6c27ea8b5d2ecb021ea9febb60c33f002",
    "app/Support/Invoices/InvoicePdfService.php": "34ced056f8389e41eb4b997dd635ed9b74320903",
    "app/Support/Invoices/InvoicePdfStorage.php": "8d5ea133e51fcfedac9d55434c0e5076305e42cc",
    "app/Support/Invoices/InvoiceSourceState.php": "9497145a212181a4df8dd60939e8fb58ed0a7289",
    "app/Support/Invoices/InvoiceVoidService.php": "c6832a16e630a4c6b4fcd4e41567955b3115cf7c",
    "app/Support/Invoices/IssuedInvoiceDocumentReader.php": "87c40423651383004773946a5ef04aac0b438ca5",
    "app/Support/Invoices/MultilingualInvoicePdfRenderer.php": "b99bf3e2e68a4a5d85955869f10cc1fdce80e4dc",
    "app/Support/Mcp/InvoiceLifecycleTools.php": "48709f9e0c25cac320f264344c539e35bc064bd2",
    "config/filesystems.php": "ae19314af819979153f836fbd482c535bba527de",
    "config/invoice_lifecycle.php": "4ec7e3abf85bf458378d2dbb63e3abd592a7a72d",
    "database/migrations/2026_11_29_120000_create_invoice_lifecycle_foundation.php": "35b6df2e55c08c78785c36e3f50d9ce48f3e1d00",
    "app/Http/Controllers/Api/BambodiaMcpController.php": "99b3d158d9686ae22dc836c907a63e87ae4f2530",
    "app/Models/AuditEvent.php": "3eef90aaa2799efffc52557af2dcb2aac662dd85",
    "app/Http/Controllers/FreelanceContractController.php": "01c304256c8bcf180a1d339f651bee8de63e8574",
    "app/Support/Mcp/ContractMilestoneWriteTools.php": "ba007af69a4a578130f5bdf6ba5bc151783dd351",
    "app/Support/Contracts/DraftMilestoneService.php": "b792b431388858518f250cc66bc1a79f9f92d75d",
    "config/mcp_contract_drafts.php": "7586add724fc88ce8d0199ceac5a8d80d2f9e5a8",
    "app/Support/Invoices/InvoicePdfSocketClient.php": "03b52818d35c5d88e3377d1744b57ba9c58878b8"
}
NEW={
    "app/Http/Controllers/Api/BambodiaMcpController.php": "6118b33efa9011ad4ba9e05e5feb79c65d1b49eb",
    "app/Support/Mcp/OperationalReadTools.php": "040bd589cf03c6d6c2d51a2fc42e9fd334ff1311",
    "app/Support/Mcp/OperationalReviewQueueReader.php": "d6aea18ad7f640dbcc10e24ec5d84333210f697b",
    "app/Support/Mcp/OperationalReviewQueueTools.php": "89ea02c0ba66b63d508a1152212d398f3e6c9756",
    "config/mcp_operational_read.php": "ce37fa2d7bf49343d0c50e7cfc29a41e3a78f86a",
    "tests/Feature/OperationalReviewQueueReaderTest.php": "97bde24369397c6fe2d1d93548b0e1c7a01a9f74"
}
FRAGMENT="    public function test_invoice_pdf_status_authenticated_registry(): void\n    {\n        $this->assertSame('sqlite',config('database.default'));\n        $this->assertSame(':memory:',config('database.connections.sqlite.database'));\n        $this->assertSame('sqlite',DB::connection()->getPdo()->getAttribute(\\PDO::ATTR_DRIVER_NAME));\n        foreach(DB::select('PRAGMA database_list') as $db)$this->assertSame('',$db->file);\n        $this->assertFalse(config('mcp_operational_read.enabled'));\n        config(['commerce.enabled'=>true,'invoices.enabled'=>true,'invoices.draft_writes_enabled'=>true,\n            'mcp.production_enabled'=>true,'mcp.production_writes_enabled'=>true,\n            'mcp_contract_drafts.milestone_writes_enabled'=>true,\n            'invoice_lifecycle.pdf_enabled'=>true,'invoice_lifecycle.pdf_multilingual_enabled'=>true,\n            'invoice_lifecycle.pdf_worker_enabled'=>false,'invoice_lifecycle.delivery_enabled'=>false,\n            'invoice_lifecycle.delivery_worker_enabled'=>false,'invoice_lifecycle.pdf_recovery_enabled'=>false,\n            'invoice_lifecycle.native_issuance_enabled'=>false]);\n        $this->lifecycleFlags(true);\n        $seller=$this->user();$buyer=$this->user();$outsider=$this->user();\n        $bearer=$this->authorizedBearer($seller,'mcp:use');$this->nextMcpRateWindow();\n        $buyerBearer=$this->authorizedBearer($buyer,'mcp:use');$this->nextMcpRateWindow();\n        $foreignBearer=$this->authorizedBearer($outsider,'mcp:use');$this->nextMcpRateWindow();\n        $name='bambodia_invoice_pdf_status';\n        $expected=['bambodia_accounts_summary','bambodia_analytics','bambodia_categories','bambodia_content_metadata','bambodia_content_summary','bambodia_contract_milestone_create','bambodia_contract_milestone_delete','bambodia_contract_milestone_update','bambodia_contracts_list','bambodia_create_draft','bambodia_delete_draft','bambodia_draft_duplicate','bambodia_draft_media','bambodia_draft_preview','bambodia_draft_validate','bambodia_email_delivery_summary','bambodia_get','bambodia_invoice_document_get','bambodia_invoice_draft_create','bambodia_invoice_draft_discard','bambodia_invoice_draft_update','bambodia_invoice_get','bambodia_invoice_issue','bambodia_invoice_issue_preview','bambodia_invoice_source_preview','bambodia_invoice_void','bambodia_invoices_list','bambodia_invoices_summary','bambodia_license_get','bambodia_licenses_list','bambodia_list','bambodia_manage_site','bambodia_media_metadata','bambodia_media_search','bambodia_milestones_list','bambodia_notifications_summary','bambodia_order_get','bambodia_orders_list','bambodia_orders_summary','bambodia_overview','bambodia_receipt_get','bambodia_review_queue','bambodia_support_summary','bambodia_tracking_comment_create','bambodia_tracking_get','bambodia_tracking_list','bambodia_tracking_task_create','bambodia_tracking_task_update','bambodia_transactions_summary','bambodia_update_draft','bambodia_update_own_profile'];\n        $off=$this->tools($bearer);$this->assertCount(51,$off);$this->assertSame($expected,array_keys($off));\n        $this->callRpc($bearer,$name,['invoice_id'=>(string)Str::uuid()])->assertJsonPath('result.isError',true);\n        config(['mcp_operational_read.enabled'=>true]);\n        require_once base_path('support/phase6a4-original-controller.php');\n        $original=new \\App\\Http\\Controllers\\Api\\Phase6A4OriginalMcpController();\n        $base=(new \\ReflectionMethod($original,'definitions'))->invoke($original,true);\n        $base=[...$base,...\\App\\Support\\Mcp\\OperationalReviewQueueTools::definitions($seller,true),\n            ...\\App\\Support\\Mcp\\OperationalSupportTools::definitions($seller,true)];\n        $base=(new \\ReflectionMethod($original,'authorizeDefinitions'))->invoke($original,$base);\n        $base=json_decode(json_encode($base,JSON_THROW_ON_ERROR),true,512,JSON_THROW_ON_ERROR);\n        $map=array_column($base,null,'name');ksort($map);\n        $this->assertCount(55,$map);$this->assertSame($off,array_intersect_key($map,$off));\n        $on=$this->tools($bearer);$this->assertCount(56,$on);\n        $this->assertSame($map,array_intersect_key($on,$map));\n        $this->assertSame([$name],array_keys(array_diff_key($on,$map)));\n        $this->assertSame(['mcp:use'],$on[$name]['securitySchemes'][0]['scopes']);\n        $this->assertSame($on[$name]['securitySchemes'],$on[$name]['_meta']['securitySchemes']);\n        $this->assertSame(['readOnlyHint'=>true,'destructiveHint'=>false,'idempotentHint'=>true,'openWorldHint'=>false],$on[$name]['annotations']);\n        $this->assertFalse($on[$name]['inputSchema']['additionalProperties']);\n        echo \"REGISTRY_56_AND_55_UNCHANGED=PASS\\n\";\n\n        // Build synthetic sealed fixtures directly in the disposable DB.\n        // No lifecycle service mutation, MCP WRITE call, renderer or storage.\n        $serial=1000000000;\n        $fixture=function($status='issued',$sealed=true,$corrupt=false,$history=true)use($seller,$buyer,&$serial){\n            $order=$this->invoiceOrder($seller,$buyer);\n            $id=(string)Str::uuid();$number='inv-'.(++$serial);\n            $issued=now()->startOfSecond();$voided=$status==='void'?$issued->copy()->addSecond():null;\n            $invoice=new \\App\\Models\\MarketplaceInvoice;\n            $invoice->forceFill(['public_id'=>$id,'marketplace_order_id'=>$order->id,\n                'issuer_id'=>$seller->id,'recipient_id'=>$buyer->id,'currency'=>'USD','subtotal'=>'25.00','total'=>'25.00',\n                'status'=>$status,'invoice_number'=>$status==='draft'?null:($sealed?$number:'LEGACY-'.$serial),\n                'issued_at'=>$status==='draft'?null:$issued,'voided_at'=>$voided,'revision'=>$status==='void'?3:2,\n                'snapshot_digest'=>str_repeat('a',64)])->save();\n            if($sealed&&$status!=='draft'){\n                DB::table('marketplace_invoice_number_reservations')->insert(['marketplace_invoice_id'=>$invoice->id,\n                    'invoice_number'=>$number,'reserved_at'=>$issued]);\n                $payload=json_encode(['schema_version'=>1,'template_version'=>'invoice-v1','document_type'=>'marketplace_invoice',\n                    'tax_invoice'=>false,'invoice_id'=>$id,'invoice_number'=>$number,'order_reference'=>$order->public_reference,\n                    'issuer_id'=>(int)$seller->id,'recipient_id'=>(int)$buyer->id,\n                    'issuer'=>['display_name'=>'PRIVATE_SEALED_SELLER'],'recipient'=>['display_name'=>'PRIVATE_SEALED_BUYER'],\n                    'currency'=>'USD','subtotal'=>'25.00','total'=>'25.00','issued_at'=>$issued->toIso8601String(),'due_on'=>null,\n                    'items'=>[['position'=>1,'quantity'=>1,'description'=>'PRIVATE_SEALED_LINE','unit_amount'=>'25.00','line_total'=>'25.00']]],JSON_THROW_ON_ERROR);\n                $snap=new \\App\\Models\\MarketplaceInvoiceSnapshot;\n                $snap->forceFill(['marketplace_invoice_id'=>$invoice->id,'issuer_id'=>$seller->id,'recipient_id'=>$buyer->id,\n                    'schema_version'=>1,'payload'=>$payload,'payload_sha256'=>$corrupt?str_repeat('0',64):hash('sha256',$payload),'sealed_at'=>$issued])->save();\n                if($status==='void'&&$history){\n                    $void=new \\App\\Models\\MarketplaceInvoiceVoid;\n                    $void->forceFill(['marketplace_invoice_id'=>$invoice->id,'actor_id'=>$seller->id,'reason'=>'PRIVATE_VOID_REASON','voided_at'=>$voided])->save();\n                }\n            }\n            return $invoice;\n        };\n        $intent=function($i,$kind,$state,$attempts,$error=null,$duplicate=false){\n            DB::table('marketplace_invoice_outbox')->insert(['marketplace_invoice_id'=>$i->id,'kind'=>'pdf.'.$kind,\n                'dedupe_key'=>$duplicate?hash('sha256',(string)Str::uuid()):hash('sha256','invoice.pdf.'.$kind.':'.$i->public_id),\n                // Deliberately unreadable payload: status must not decrypt it.\n                'payload'=>'PRIVATE_UNREADABLE_OUTBOX_PAYLOAD','state'=>$state,'attempts'=>$attempts,\n                'available_at'=>now()->addMinute(),'leased_until'=>$state==='leased'?now()->addMinute():null,\n                'lease_token'=>$state==='leased'?(string)Str::uuid():null,'completed_at'=>$state==='completed'?now():null,\n                'last_error_code'=>$error,'created_at'=>now(),'updated_at'=>now()]);\n        };\n        $document=function($i,$kind,$version){\n            DB::table('marketplace_invoice_documents')->insert(['marketplace_invoice_id'=>$i->id,'kind'=>$kind,\n                'storage_disk'=>'invoice_private','storage_key'=>'PRIVATE_NONEXISTENT_ARTIFACT',\n                'content_sha256'=>str_repeat('b',64),'byte_size'=>100,'template_version'=>$version,'generated_at'=>now()]);\n        };\n        $empty=$fixture();\n        $pending=$fixture();$intent($pending,'original','pending',2,'pdf_generation_failed');\n        $leased=$fixture();$intent($leased,'original','leased',3);\n        $failed=$fixture();$intent($failed,'original','failed',5,'retry_exhausted');\n        $complete=$fixture();$intent($complete,'original','completed',1);$document($complete,'original','invoice-v2');\n        $void=$fixture('void');$intent($void,'original','completed',1);$document($void,'original','invoice-v1');\n        $intent($void,'void','completed',2);$document($void,'void','invoice-void-v1');\n        $broken=$fixture();$intent($broken,'original','completed',1);\n        $unknown=$fixture();$intent($unknown,'original','PRIVATE_UNKNOWN_STATE',99,'PRIVATE_RAW_ERROR');\n        $duplicate=$fixture();$intent($duplicate,'original','pending',0);$intent($duplicate,'original','pending',0,null,true);\n        $corrupt=$fixture('issued',true,true);\n        $badVoid=$fixture('void',true,false,false);\n        $legacy=$fixture('issued',false);$draft=$fixture('draft',false);\n        $tables=['marketplace_invoices','marketplace_invoice_number_reservations','marketplace_invoice_snapshots',\n            'marketplace_invoice_documents','marketplace_invoice_voids','marketplace_invoice_outbox','marketplace_invoice_items','marketplace_orders'];\n        $snapshot=fn()=>array_map(fn($t)=>hash('sha256',DB::table($t)->orderBy('id')->get()->toJson()),$tables);\n        $before=$snapshot();\n        $read=function($i,$kind='current',$token=null)use($bearer,$name){\n            return $this->callRpc($token??$bearer,$name,['invoice_id'=>$i->public_id,'kind'=>$kind])\n                ->assertJsonPath('result.isError',false)->json('result.structuredContent');\n        };\n        $deny=function($i,$kind='current',$token=null)use($bearer,$name){\n            return $this->callRpc($token??$bearer,$name,['invoice_id'=>$i->public_id,'kind'=>$kind])->assertJsonPath('result.isError',true);\n        };\n        $responses=[];\n        DB::enableQueryLog();DB::flushQueryLog();\n        try{\n            foreach([[$empty,'not_queued',null],[$pending,'pending',2],[$leased,'leased',3],[$failed,'failed',5],\n                [$complete,'completed',1],[$broken,'review_required',1],[$unknown,'review_required',null],[$duplicate,'review_required',null]] as [$i,$state,$attempts]){\n                $r=$read($i);$responses[]=$r;\n                $this->assertSame($state,$r['generation_state']);$this->assertSame($attempts,$r['attempts']);\n                $this->assertSame(5,$r['maximum_attempts']);$this->assertTrue($r['sealed_snapshot_verified']);\n                $this->assertFalse($r['artifact_bytes_verified']);$this->assertFalse($r['intent_payload_verified']);\n            }\n            $this->assertSame('pdf_generation_failed',$responses[1]['error_code']);\n            $this->assertNotNull($responses[1]['available_at']);\n            $this->assertNull($responses[2]['available_at']);\n            $this->assertSame('retry_exhausted',$responses[3]['error_code']);\n            $this->assertTrue($responses[4]['document_metadata_present']);\n            $this->assertSame('invoice-v2',$responses[4]['renderer_version']);\n            $this->assertNotNull($responses[4]['generated_at']);$this->assertNotNull($responses[4]['completed_at']);\n            $this->assertSame('unknown',$responses[6]['error_code']);\n            $current=$read($void);$responses[]=$current;\n            $this->assertSame('void',$current['kind']);$this->assertSame('invoice-void-v1',$current['renderer_version']);\n            $historical=$read($void,'original');$responses[]=$historical;\n            $this->assertSame('invoice-v1',$historical['renderer_version']);\n            $this->assertSame('void',$read($void,'void')['kind']);\n            $recipient=$read($void,'current',$buyerBearer);$responses[]=$recipient;\n            $this->assertSame('recipient',$recipient['relationship']);$this->assertSame('void',$recipient['kind']);\n            $this->assertSame('original',$read($complete,'original',$buyerBearer)['kind']);\n            $deny($void,'original',$buyerBearer);$deny($complete,'void');$deny($complete,'current',$foreignBearer);\n            $deny($legacy);$deny($draft);$deny($corrupt);$deny($badVoid);\n            $sql=array_column(DB::getQueryLog(),'query');\n            $outboxSelects=array_values(array_filter($sql,fn($q)=>str_contains(strtolower($q),'marketplace_invoice_outbox')));\n            $docSelects=array_values(array_filter($sql,fn($q)=>str_contains(strtolower($q),'marketplace_invoice_documents')));\n            $this->assertNotEmpty($outboxSelects);$this->assertNotEmpty($docSelects);\n            foreach($outboxSelects as $q){\n                $q=strtolower($q);$this->assertStringNotContainsString('payload',$q);\n                $this->assertStringNotContainsString('lease_token',$q);$this->assertStringNotContainsString('leased_until',$q);\n                $this->assertStringNotContainsString('select *',$q);\n            }\n            foreach($docSelects as $q){\n                $q=strtolower($q);$this->assertStringNotContainsString('storage_key',$q);\n                $this->assertStringNotContainsString('storage_disk',$q);$this->assertStringNotContainsString('select *',$q);\n            }\n            $encoded=json_encode($responses,JSON_THROW_ON_ERROR);\n            foreach(['PRIVATE_','storage_key','storage_disk','lease_token','dedupe_key','leased_until','content_sha256','payload_sha256','issuer_id','recipient_id'] as $private)\n                $this->assertStringNotContainsString($private,$encoded);\n        }finally{DB::disableQueryLog();DB::flushQueryLog();}\n        echo \"PDF_STATES_AND_SAFE_METADATA=PASS\\n\";\n        echo \"PDF_PARTICIPANT_AND_SEALED_INTEGRITY=PASS\\n\";\n        echo \"NO_OUTBOX_PAYLOAD_LEASE_OR_STORAGE_SELECTION=PASS\\n\";\n        $this->nextMcpRateWindow();\n        foreach([['invoice_id'=>strtoupper($complete->public_id)],['invoice_id'=>1],['invoice_id'=>$complete->public_id,'kind'=>null],\n            ['invoice_id'=>$complete->public_id,'kind'=>'all'],['invoice_id'=>$complete->public_id,'retry'=>true]] as $args)\n            $this->callRpc($bearer,$name,$args)->assertJsonPath('result.isError',true);\n        foreach(['mcp_operational_read.enabled','invoice_lifecycle.mcp_read_enabled','invoice_lifecycle.pdf_enabled','commerce.enabled','invoices.enabled'] as $flag){\n            config([$flag=>false]);$this->assertArrayNotHasKey($name,$this->tools($bearer));$deny($complete);config([$flag=>true]);\n        }\n        $this->nextMcpRateWindow();\n        config(['mcp.production_writes_enabled'=>false]);$readOnly=$this->tools($bearer);\n        $this->assertCount(36,$readOnly);$this->assertSame($on[$name],$readOnly[$name]);\n        $this->assertSame('completed',$read($complete)['generation_state']);\n        config(['mcp.production_writes_enabled'=>true,'mcp_operational_read.enabled'=>false]);\n        $this->assertSame($off,$this->tools($bearer));$deny($complete);\n        config(['mcp_operational_read.enabled'=>true]);\n        $this->assertSame([], \\App\\Support\\Mcp\\OperationalInvoicePdfStatusTools::definitions($seller,false));\n        DB::table('oauth_access_tokens')->where('id',$this->claims($bearer)['jti'])->update(['revoked'=>true]);\n        $this->deny($bearer);\n        $this->assertSame($before,$snapshot());\n        \\Illuminate\\Support\\Facades\\Mail::assertNothingSent();\n        \\Illuminate\\Support\\Facades\\Queue::assertNothingPushed();\n        $this->travelBack();\n        echo \"PDF_GATE_AND_AUTHORIZATION_DENIAL=PASS\\n\";\n        echo \"PDF_SYNTHETIC_RECORDS_UNCHANGED=PASS\\n\";\n        echo \"PHASE6A4_AUTHENTICATED_READ_ACCEPTANCE=PASS\\n\";\n    }\n"
FRAGMENT_BLOB="dd1b6a903b74dae4a0f6b6f2c1b7ed437b9e0970"

def need(ok,msg):
    if not ok:raise SystemExit(msg)
def blob(raw):
    return hashlib.sha1(b"blob "+str(len(raw)).encode()+b"\0"+raw).hexdigest()
def regular(p):
    return p.is_file() and not p.is_symlink() and p.resolve()==p
def main():
    need(os.geteuid()==0 and os.environ.get("SUDO_USER") not in (None,"root"),"RUN_FROM_OPERATOR_WITH_SUDO")
    user=pwd.getpwnam(os.environ["SUDO_USER"])
    m=STAGE/"manifest.sha256"
    need(regular(m) and hashlib.sha256(m.read_bytes()).hexdigest()==MANIFEST,"SEALED_MANIFEST_DRIFT")
    entries={}
    for line in m.read_text().splitlines():
        match=re.fullmatch(r"([a-f0-9]{64})  ((?:source|candidate|verified)/[^\r\n]+)",line)
        need(match is not None,"MANIFEST_ENTRY_UNEXPECTED")
        h,name=match.groups()
        parts=pathlib.PurePosixPath(name).parts
        need(".." not in parts and name not in entries,"MANIFEST_PATH_UNSAFE")
        entries[name]=h
    need(len(entries)==713,"MANIFEST_COUNT_DRIFT")
    actual=[]
    for sub in ("source","candidate","verified"):
        root=STAGE/sub
        need(root.is_dir() and root.resolve()==root,"UNSAFE_SEALED_ROOT")
        for p in root.rglob("*"):
            need(not p.is_symlink() and (p.is_dir() or p.is_file()),"UNSAFE_SEALED_ENTRY")
            if p.is_file():actual.append(p.relative_to(STAGE).as_posix())
    need(set(actual)==set(entries),"SEALED_FILESET_DRIFT")
    for name,h in entries.items():
        need(hashlib.sha256((STAGE/name).read_bytes()).hexdigest()==h,"SEALED_SOURCE_DRIFT="+name)
    print("SEALED_SOURCE_713=PASS",flush=True)
    need(regular(ARCHIVE) and hashlib.sha256(ARCHIVE.read_bytes()).hexdigest()==ARCHIVE_SHA,"ARCHIVE_DRIFT")
    with zipfile.ZipFile(ARCHIVE) as z:
        need(len(z.namelist())==31 and set(z.namelist())==set(PINS)|{"source-manifest.json"},"ARCHIVE_MEMBERS_DRIFT")
        need(json.loads(z.read("source-manifest.json"))["git_blobs"]==PINS,"ARCHIVE_MANIFEST_DRIFT")
        overlay={rel:z.read(rel) for rel in PINS}
        for rel,raw in overlay.items():need(blob(raw)==PINS[rel],"OVERLAY_DRIFT="+rel)
    print("ACCEPTED_OVERLAY_30=PASS",flush=True)
    need(GIT.is_dir() and GIT.resolve()==GIT,"ISOLATED_GIT_MISSING")
    git=["runuser","-u",user.pw_name,"--","env","-i","PATH=/usr/bin:/bin","HOME="+user.pw_dir,"git","--git-dir="+str(GIT)]
    candidate={}
    for rel,h in NEW.items():
        if rel in CORRECTED:
            # Only the two changed sources are fetched from the immutable new
            # commit; existing local Git objects remain untouched.
            url="https://raw.githubusercontent.com/bambodia168-sys/bambodialaravel/"+CANDIDATE+"/"+rel
            raw=subprocess.check_output(["runuser","-u",user.pw_name,"--","env","-i","PATH=/usr/bin:/bin","curl","-q","-fLsS","--proto","=https","--proto-redir","=https","--retry","3","--max-time","60","--max-filesize","1048576",url],cwd="/var/tmp")
        else:
            raw=subprocess.check_output([*git,"show",BASE_CANDIDATE+":"+rel],cwd="/var/tmp")
        need(blob(raw)==h,"CANDIDATE_DRIFT="+rel)
        candidate[rel]=raw
    print("CANDIDATE_6_SOURCE_PINS=PASS",flush=True)
    print("ACCEPTED_6A2_CANDIDATE="+CANDIDATE,flush=True)
    original_controller=candidate["app/Http/Controllers/Api/BambodiaMcpController.php"]
    for rel,h in SUPPORT_FILES.items():
        url="https://raw.githubusercontent.com/bambodia168-sys/bambodialaravel/"+SUPPORT_CANDIDATE+"/"+rel
        raw=subprocess.check_output(["runuser","-u",user.pw_name,"--","env","-i","PATH=/usr/bin:/bin","curl","-q","-fLsS","--proto","=https","--proto-redir","=https","--retry","3","--max-time","60","--max-filesize","1048576",url],cwd="/var/tmp")
        need(blob(raw)==h,"SUPPORT_CANDIDATE_DRIFT="+rel)
        candidate[rel]=raw
    print("SUPPORT_CANDIDATE_3_SOURCE_PINS=PASS",flush=True)
    original_controller=candidate["app/Http/Controllers/Api/BambodiaMcpController.php"]
    for rel,h in PDF_FILES.items():
        url="https://raw.githubusercontent.com/bambodia168-sys/bambodialaravel/"+PDF_CANDIDATE+"/"+rel
        raw=subprocess.check_output(["runuser","-u",user.pw_name,"--","env","-i","PATH=/usr/bin:/bin","curl","-q","-fLsS","--proto","=https","--proto-redir","=https","--retry","3","--max-time","60","--max-filesize","1048576",url],cwd="/var/tmp")
        need(blob(raw)==h,"PDF_CANDIDATE_DRIFT="+rel)
        candidate[rel]=raw
    print("PDF_CANDIDATE_3_SOURCE_PINS=PASS",flush=True)
    work=pathlib.Path(tempfile.mkdtemp(prefix="bambodia-phase6a4-test-",dir="/var/tmp"))
    app=work/"app"
    print("ISOLATED_TEST_WORKSPACE="+str(work),flush=True)
    try:
        shutil.copytree(STAGE/"source",app,symlinks=False)
        for rel,raw in {**overlay,**candidate}.items():
            p=app/rel;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)
        # Reuse exact host-accepted OAuth registration/PKCE/consent harness.
        harness=app/"tests/Feature/BambodiaPhase4F7AIsolatedOAuthTest.php"
        need(regular(harness) and blob(harness.read_bytes())=="23354ffe46971819cf442d2bf977fe0ebeab7465","OAUTH_HARNESS_DRIFT")
        raw=harness.read_bytes()
        need(raw.endswith(b"}\n"),"OAUTH_HARNESS_END_DRIFT")
        name=b"final class BambodiaPhase4F7AIsolatedOAuthTest extends TestCase"
        need(raw.count(name)==1,"OAUTH_HARNESS_CLASS_DRIFT")
        fragment=FRAGMENT.encode()
        need(blob(fragment)==FRAGMENT_BLOB,"REGISTRY_FRAGMENT_DRIFT")
        derived=app/"tests/Feature/Phase6A4AuthenticatedPdfStatusTest.php"
        need(not derived.exists(),"DERIVED_TEST_COLLISION")
        derived.write_bytes(raw[:-2].replace(name,b"final class Phase6A4AuthenticatedPdfStatusTest extends TestCase")+fragment+b"}\n")
        controller=original_controller
        original_anchor=b"final class BambodiaMcpController extends Controller"
        need(controller.count(original_anchor)==1,"ORIGINAL_CONTROLLER_CLASS_DRIFT")
        original=app/"support/phase6a4-original-controller.php"
        need(not original.exists(),"ORIGINAL_CONTROLLER_COLLISION")
        original.write_bytes(controller.replace(original_anchor,b"final class Phase6A4OriginalMcpController extends Controller"))
        print("ACCEPTED_OAUTH_HARNESS_AND_ORIGINAL_CONTROLLER=PASS",flush=True)
        # Never carry an environment file, cached configuration, or secrets into the test.
        need(not any(p.name==".env" or p.name.startswith(".env.") and p.name!=".env.example" or p.name in ("oauth-private.key","oauth-public.key","auth.json") for p in app.rglob("*")),"UNEXPECTED_PRIVATE_CONFIGURATION")
        need(not (app/"vendor").exists(),"UNEXPECTED_VENDOR_IN_SEALED_SOURCE")
        for p in (app/"bootstrap/cache").glob("*.php"):p.unlink()
        for rel in ("bootstrap/cache","storage/framework/cache/data","storage/framework/sessions","storage/framework/views","storage/logs"):
            (app/rel).mkdir(parents=True,exist_ok=True)
        need(regular(app/"composer.json") and regular(app/"composer.lock"),"LOCKED_COMPOSER_SOURCE_MISSING")
        composerhash=hashlib.sha256((app/"composer.json").read_bytes()).hexdigest()
        lockhash=hashlib.sha256((app/"composer.lock").read_bytes()).hexdigest()
        composer_spec=json.loads((app/"composer.json").read_bytes())
        locked=json.loads((app/"composer.lock").read_bytes())
        need("phpunit/phpunit" in composer_spec.get("require-dev",{}),"SEALED_COMPOSER_PHPUNIT_DEV_REQUIREMENT_MISSING")
        phpunit_lock=[p for p in locked.get("packages-dev",[]) if p.get("name")=="phpunit/phpunit"]
        need(len(phpunit_lock)==1,"SEALED_LOCK_PHPUNIT_DEV_PACKAGE_MISSING")
        version=phpunit_lock[0].get("version","")
        need(re.fullmatch(r"v?\d+\.\d+\.\d+(?:[-+][A-Za-z0-9.-]+)?",version) is not None,"UNEXPECTED_LOCKED_PHPUNIT_VERSION")
        print("LOCKED_PHPUNIT_VERSION="+version,flush=True)
        for rel in candidate:
            need(subprocess.run([PHP,"-n","-l",str(app/rel)],stdout=subprocess.DEVNULL).returncode==0,"PHP_LINT_FAILED="+rel)
        for p in (derived,original):need(subprocess.run([PHP,"-n","-l",str(p)],stdout=subprocess.DEVNULL).returncode==0,"DERIVED_PHP_LINT_FAILED="+p.name)
        print("CANDIDATE_SYNTAX=PASS",flush=True)
        # Match the host-accepted Phase 5B.2D/5C.3C Composer entry and include path.
        composer=pathlib.Path("/usr/bin/composer")
        need(regular(composer),"COMPOSER_PHP_ENTRY_MISSING")
        need(re.search(rb"(?:\A|\n)<\?php\b",composer.read_bytes()[:1024]) is not None,"COMPOSER_NOT_PHP")
        print("COMPOSER_PHP_ENTRY=PASS",flush=True)
        home=work/"home";home.mkdir()
        for p in [work,*work.rglob("*")]:
            os.chown(p,user.pw_uid,user.pw_gid)
            if p.is_dir():p.chmod(0o700)
        env=["env","-i","PATH=/www/server/php/85/bin:/usr/local/bin:/usr/bin:/bin","HOME="+str(home),"COMPOSER_HOME="+str(home/"composer"),"COMPOSER_NO_INTERACTION=1","COMPOSER_NO_DEV=0","APP_ENV=testing","APP_DEBUG=false","APP_URL=https://bambodia.com","BAMBODIA_MCP_ENABLED=false","BAMBODIA_MCP_WRITES_ENABLED=false","MCP_OPERATIONAL_READ_ENABLED=false","INVOICES_ENABLED=false","INVOICES_DRAFT_WRITES_ENABLED=false","QA_PHASE4F7A_ISOLATED=1","QA_PHASE4F7A_DB=sqlite","QA_PHASE4_MODE=candidate","DB_CONNECTION=sqlite","DB_DATABASE=:memory:","DB_URL=","CACHE_STORE=array","SESSION_DRIVER=array","QUEUE_CONNECTION=sync","MAIL_MAILER=array","LOG_CHANNEL=stderr","APP_KEY=base64:"+__import__("base64").b64encode(os.urandom(32)).decode()]
        run=["runuser","-u",user.pw_name,"--",*env]
        composer_cmd=[*run,PHP,"-d","include_path=/usr/share/php:.",str(composer)]
        version_log=work/"composer-version.log"
        with version_log.open("wb") as out:
            rc=subprocess.run([*composer_cmd,"--version","--no-ansi"],cwd=app,stdout=out,stderr=subprocess.STDOUT).returncode
        print("COMPOSER_VERSION_EXIT_CODE="+str(rc),flush=True)
        banner=re.search(r"(?m)^Composer (?:version )?(\d+\.\d+\.\d+)\b",version_log.read_text(errors="replace"))
        need(rc==0 and banner is not None,"COMPOSER_EXECUTION_NOT_CONFIRMED; PRIVATE_LOG="+str(version_log))
        print("COMPOSER_RUNTIME_VERSION="+banner.group(1),flush=True)
        print("COMPOSER_EXECUTION=PASS",flush=True)
        log=work/"composer.log"
        with log.open("wb") as out:
            rc=subprocess.run([*composer_cmd,"install","--working-dir="+str(app),"--no-scripts","--no-plugins","--prefer-dist","--no-progress","--no-interaction","--no-ansi"],cwd=app,stdout=out,stderr=subprocess.STDOUT).returncode
        need(rc==0,"LOCKED_DEPENDENCY_INSTALL_FAILED; PRIVATE_LOG="+str(log))
        need(hashlib.sha256((app/"composer.json").read_bytes()).hexdigest()==composerhash,"COMPOSER_SPEC_CHANGED")
        need(hashlib.sha256((app/"composer.lock").read_bytes()).hexdigest()==lockhash,"LOCKFILE_CHANGED")
        installed_file=app/"vendor/composer/installed.json"
        need(regular(installed_file),"COMPOSER_INSTALLED_METADATA_MISSING; PRIVATE_LOG="+str(log))
        installed=json.loads(installed_file.read_bytes())
        need(isinstance(installed,dict) and installed.get("dev") is True,"COMPOSER_DEV_INSTALL_NOT_CONFIRMED; PRIVATE_LOG="+str(log))
        package=[p for p in installed.get("packages",[]) if p.get("name")=="phpunit/phpunit"]
        need(len(package)==1 and package[0].get("version")==version,"LOCKED_PHPUNIT_NOT_INSTALLED; PRIVATE_LOG="+str(log))
        need((app/"vendor/bin/phpunit").is_file() and regular(app/"vendor/autoload.php"),"PHPUNIT_BINARY_OR_AUTOLOAD_MISSING; PRIVATE_LOG="+str(log))
        print("LOCKED_DEPENDENCIES=PASS",flush=True)
        print("LOCKED_PHPUNIT_INSTALLED=PASS",flush=True)
        # Prove actual executable availability with the same isolated test environment.
        v_log=work/"phpunit-version.log"
        with v_log.open("wb") as out:
            rc=subprocess.run(["unshare","--net","--pid","--fork","--kill-child",*run,PHP,str(app/"vendor/bin/phpunit"),"--version"],cwd=app,stdout=out,stderr=subprocess.STDOUT).returncode
        need(rc==0 and re.search(r"(?m)^PHPUnit "+re.escape(version.lstrip("v"))+r"\b",v_log.read_text(errors="replace")) is not None,"PHPUNIT_VERSION_CHECK_FAILED; PRIVATE_LOG="+str(v_log))
        print("PHPUNIT_RUNTIME_VERSION=PASS",flush=True)
        # Private ephemeral signing keys, never copied from the live site.
        keylog=work/"passport-keys.log"
        with keylog.open("wb") as out:
            rc=subprocess.run(["unshare","--net","--pid","--fork","--kill-child",*run,PHP,str(app/"artisan"),"passport:keys","--no-interaction","--no-ansi"],cwd=app,stdout=out,stderr=subprocess.STDOUT).returncode
        need(rc==0 and all(regular(app/"storage"/n) and (app/"storage"/n).stat().st_size>0 for n in ("oauth-private.key","oauth-public.key")),"EPHEMERAL_KEYS_FAILED; PRIVATE_LOG="+str(keylog))
        for n in ("oauth-private.key","oauth-public.key"):(app/"storage"/n).chmod(0o600)
        print("EPHEMERAL_PASSPORT_KEYS=PASS",flush=True)
        log=work/"phpunit.log"
        # No network; no live DB credentials; test itself asserts in-memory SQLite.
        with log.open("wb") as out:
            rc=subprocess.run(["unshare","--net","--pid","--fork","--kill-child",*run,PHP,str(app/"vendor/bin/phpunit"),"--colors=never","--configuration",str(app/"phpunit.xml"),str(derived),"--filter=test_invoice_pdf_status_authenticated_registry"],cwd=app,stdout=out,stderr=subprocess.STDOUT).returncode
        print("PHPUNIT_EXIT_CODE="+str(rc))
        for line in log.read_text(errors="replace").splitlines():
            if re.fullmatch(r"(?:OK \(\d+ tests?, \d+ assertions?\)|Tests: \d+.*|PHPUnit [0-9.]+.*|FAILURES!|ERRORS!)",line):
                print(line)
        need(rc==0,"TARGETED_TEST_FAILED; PRIVATE_LOG="+str(log))
        evidence=log.read_text(errors="replace")
        need(re.search(r"OK \(1 test, \d+ assertions\)",evidence) is not None,"EXPECTED_ONE_TEST_SUCCESS_MARKER_MISSING")
        markers=["REGISTRY_56_AND_55_UNCHANGED","PDF_STATES_AND_SAFE_METADATA","PDF_PARTICIPANT_AND_SEALED_INTEGRITY","NO_OUTBOX_PAYLOAD_LEASE_OR_STORAGE_SELECTION","PDF_GATE_AND_AUTHORIZATION_DENIAL","PDF_SYNTHETIC_RECORDS_UNCHANGED","PHASE6A4_AUTHENTICATED_READ_ACCEPTANCE"]
        for marker in markers:
            need(re.search(r"(?m)^"+marker+r"=PASS$",evidence) is not None,"MISSING_ACCEPTANCE_MARKER="+marker)
            print(marker+"=PASS")
        print("PRIOR_638_ASSERTIONS_RERUN=NO")
        print("PRODUCTION_APPLICATION_CHANGES=0")
        print("PRODUCTION_DATABASE_CONNECTIONS=0")
        print("NO_MERGE_DEPLOY_OR_WRITE_CALLS=YES")
    finally:
        # Keep only private diagnostic logs and remove disposable source/dependencies.
        shutil.rmtree(app,ignore_errors=True)
        shutil.rmtree(work/"home",ignore_errors=True)
        os.chown(work,0,0);work.chmod(0o700)
if __name__=="__main__":main()
