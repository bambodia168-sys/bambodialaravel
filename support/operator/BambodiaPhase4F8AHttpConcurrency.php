<?php
namespace Tests\Feature;

use App\Models\{AuditEvent,MarketplaceInvoice,User};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/** Inserted only into a generated copy of the accepted 4F.7A test class. */
trait BambodiaPhase4F8AHttpConcurrency
{
    private array $httpServers=[];
    private array $httpPorts=[];
    private int $rpcSequence=0;

    private function startLoopbackServers():void
    {
        $this->assertSame('1',getenv('QA_PHASE4F8A_HTTP'));
        require_once base_path('support/phase4f8a-http-diagnostics.php');
        echo "HTTP_QA_PARENT_CONTEXT_BEGIN\n".\Phase4F8AHttpDiagnostics::format(\Phase4F8AHttpDiagnostics::environmentChecks())."HTTP_QA_PARENT_CONTEXT_END\n";
        for($n=0;$n<2;$n++){
            $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$errstr);
            $this->assertTrue(is_resource($socket),'Cannot allocate private loopback port');
            $address=stream_socket_get_name($socket,false);fclose($socket);
            $port=(int)substr(strrchr($address,':'),1);
            $p=new Process([PHP_BINARY,'-d','variables_order=EGPCS','-S','127.0.0.1:'.$port,base_path('support/phase4f8a-http-router.php')],base_path());
            $p->setTimeout(null);$p->disableOutput();$p->start();
            $this->httpServers[]=$p;$this->httpPorts[]=$port;
            $ready=false;$deadline=microtime(true)+8;
            do{
                if(!$p->isRunning())break;
                $s=@stream_socket_client('tcp://127.0.0.1:'.$port,$errno,$errstr,0.2);
                if(is_resource($s)){fclose($s);$ready=true;break;}
                usleep(30000);
            }while(microtime(true)<$deadline);
            $this->assertTrue($ready,'Loopback server did not start');
        }
        $this->assertNotSame($this->httpServers[0]->getPid(),$this->httpServers[1]->getPid());
        $this->assertNotSame($this->httpPorts[0],$this->httpPorts[1]);
    }
    /** Select HTTP only, with no unrestricted fallback. Booleans allow CI to exercise both APIs. */
    private static function httpProtocolOptions(bool $modern,bool $legacy):array
    {
        if($modern && defined('CURLOPT_PROTOCOLS_STR'))
            return [constant('CURLOPT_PROTOCOLS_STR')=>'HTTP'];
        if($legacy && defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTP'))
            return [constant('CURLOPT_PROTOCOLS')=>constant('CURLPROTO_HTTP')];
        throw new \RuntimeException('HTTP-only cURL protocol restriction unavailable');
    }
    private static function configureHttpHandle(\CurlHandle $ch,array $options,array $protocol):void
    {
        // Numeric cURL option keys must be preserved; security settings take precedence.
        if(!curl_setopt_array($ch,array_replace($options,$protocol,[
            CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_PROXY=>'',CURLOPT_NOPROXY=>'*',CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>35
        ])))throw new \RuntimeException('HTTP cURL option application failed');
    }
    private function httpHandle(int $server,string $token,string $name,array $args=[],bool $list=false):array
    {
        $id=++$this->rpcSequence;
        $rpc=['jsonrpc'=>'2.0','id'=>$id,'method'=>$list?'tools/list':'tools/call',
            'params'=>$list?(object)[]:['name'=>$name,'arguments'=>(object)$args]];
        $ch=curl_init('http://127.0.0.1:'.$this->httpPorts[$server].'/mcp');
        if(!$ch instanceof \CurlHandle)throw new \RuntimeException('HTTP cURL initialization failed');
        $protocol=self::httpProtocolOptions(defined('CURLOPT_PROTOCOLS_STR'),
            defined('CURLOPT_PROTOCOLS')&&defined('CURLPROTO_HTTP'));
        self::configureHttpHandle($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($rpc,JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER=>['Host: bambodia.com','Accept: application/json','Content-Type: application/json','Authorization: Bearer '.$token]],$protocol);
        return [$ch,$id];
    }
    private function decodeHttp($ch,int $id,string|false $body):array
    {
        $this->assertSame(0,curl_errno($ch),'HTTP transport failed');
        $this->assertIsString($body);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);
        if(!in_array($status,[200,401,403,500],true)){
            echo 'HTTP_QA_UNEXPECTED_STATUS='.(int)$status."\n";
            echo 'HTTP_QA_REJECTION_CLASS='.\Phase4F8AHttpDiagnostics::classify((int)$status,$body)."\n";
        }
        $this->assertContains($status,[200,401,403,500],'Unexpected HTTP status');
        if($status!==200)return ['status'=>$status];
        $v=json_decode($body,true,512,JSON_THROW_ON_ERROR);
        $this->assertTrue(($v['jsonrpc']??null)==='2.0'&&($v['id']??null)===$id,'Invalid RPC envelope');
        $this->assertIsArray($v['result']??null);
        return ['status'=>200,'result'=>$v['result']];
    }
    private function httpCall(string $token,string $name,array $args=[],bool $list=false):array
    {
        [$ch,$id]=$this->httpHandle(0,$token,$name,$args,$list);
        try{return $this->decodeHttp($ch,$id,curl_exec($ch));}finally{unset($ch);}
    }
    private function ok(array $r):array
    {
        $this->assertSame(200,$r['status']);
        $this->assertTrue(($r['result']['isError']??null)===false,'RPC mutation/read rejected');
        $this->assertIsArray($r['result']['structuredContent']??null);
        return $r['result']['structuredContent'];
    }
    private function rejected(array $r):void
    {
        $this->assertSame(200,$r['status']);$this->assertTrue(($r['result']['isError']??false)===true,'Expected RPC rejection');
    }
    private function httpDenied(string $token,string $name,array $args,bool $scope=false):void
    {
        $before=$this->lifecycleRows();$r=$this->httpCall($token,$name,$args);$this->rejected($r);
        if($scope)$this->assertStringContainsString('insufficient_scope',json_encode($r['result']['_meta']??[]));
        $this->assertSame($before,$this->lifecycleRows());
    }
    private function race(string $token,string $name,array $a,array $b,int $actor):array
    {
        // The private root observer is confined to the newly created socket-only
        // MySQL instance; no production credentials or server are used.
        $observer=new \PDO('mysql:unix_socket='.getenv('DB_SOCKET').';dbname=performance_schema','root','',
            [\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION]);
        $parent=(int)DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
        $q=$observer->prepare('SELECT COUNT(DISTINCT w.REQUESTING_THREAD_ID) FROM data_lock_waits w JOIN threads t ON t.THREAD_ID=w.BLOCKING_THREAD_ID WHERE t.PROCESSLIST_ID=?');
        $handles=[];$mh=curl_multi_init();
        DB::beginTransaction();
        try{
            User::query()->whereKey($actor)->lockForUpdate()->sole();
            foreach([$a,$b] as $n=>$args){
                [$ch,$id]=$this->httpHandle($n,$token,$name,$args);
                $handles[]=[$ch,$id];$this->assertSame(CURLM_OK,curl_multi_add_handle($mh,$ch));
            }
            $deadline=microtime(true)+10;$waiting=0;
            do{
                $rc=curl_multi_exec($mh,$running);$this->assertSame(CURLM_OK,$rc);
                $q->execute([$parent]);$waiting=(int)$q->fetchColumn();$q->closeCursor();
                if($waiting===2)break;
                $this->assertSame(2,$running,'Request finished before both row-lock waits were observed');
                curl_multi_select($mh,0.05);
            }while(microtime(true)<$deadline);
            $this->assertSame(2,$waiting,'Two independent HTTP requests did not reach held row lock');
            DB::commit();
            $deadline=microtime(true)+25;
            do{
                $this->assertSame(CURLM_OK,curl_multi_exec($mh,$running));
                if($running)curl_multi_select($mh,0.05);
            }while($running&&microtime(true)<$deadline);
            $this->assertSame(0,$running,'Concurrent HTTP response timeout');
            return array_map(fn($h)=>$this->decodeHttp($h[0],$h[1],curl_multi_getcontent($h[0])),$handles);
        }finally{
            if(DB::transactionLevel()>0)DB::rollBack();
            foreach($handles as [$ch,$id]){curl_multi_remove_handle($mh,$ch);}
            unset($mh,$handles,$ch);
        }
    }
    private function httpArgs(string $token,string $id,string $action):array
    {
        $name='bambodia_invoice_'.($action==='issue'?'issue_preview':'document_get');
        $reason='Synthetic HTTP void reason';
        $p=$this->ok($this->httpCall($token,$name,['invoice_id'=>$id,...($action==='void'?['void_reason'=>$reason]:[])]));
        return ['invoice_id'=>$id,'expected_version'=>$p[$action==='issue'?'expected_version':'void_expected_version'],
            'request_id'=>(string)Str::uuid(),'confirm'=>true,...($action==='void'?['reason'=>$reason]:[])];
    }
    private function verifyHttpMutation(string $id,string $action,array $receipt,int $actor):void
    {
        $i=MarketplaceInvoice::query()->where('public_id',$id)->sole();
        $this->assertSame($action==='issue'?'issued':'void',$i->status);
        $this->assertMatchesRegularExpression('/^inv-[1-9][0-9]{9}$/D',$i->invoice_number);
        foreach(['marketplace_invoice_number_reservations','marketplace_invoice_snapshots'] as $t)
            $this->assertSame(1,DB::table($t)->where('marketplace_invoice_id',$i->id)->count());
        $this->assertSame($action==='void'?1:0,DB::table('marketplace_invoice_voids')->where('marketplace_invoice_id',$i->id)->count());
        $this->assertSame(1,DB::table('marketplace_invoice_outbox')->where('marketplace_invoice_id',$i->id)->where('kind','pdf.original')->count());
        $this->assertSame($action==='void'?1:0,DB::table('marketplace_invoice_outbox')->where('marketplace_invoice_id',$i->id)->where('kind','pdf.void')->count());
        $this->assertSame($action==='void'?2:1,DB::table('marketplace_invoice_outbox')->where('marketplace_invoice_id',$i->id)->count());
        $this->assertSame(1,DB::table('mcp_invoice_operations')->where('resource_reference',$id)->where('tool','invoice.'.$action)->count());
        $this->assertDatabaseHas('mcp_invoice_operations',['actor_id'=>$actor,'resource_reference'=>$id,'request_id'=>$receipt['request_id'],'audit_event_id'=>$receipt['audit_id']]);
        $this->assertDatabaseHas('audit_events',['id'=>$receipt['audit_id'],'actor_id'=>$actor,'event'=>'invoice.'.$action]);
    }
    public function test_actual_concurrent_http_bearer_lifecycle():void
    {
        $this->assertSame(0,DB::transactionLevel(),'Fixtures must be committed');
        $a=$this->user();$b=$this->user();$c=$this->user();
        $read=$this->authorizedBearer($a,'mcp:use');$this->nextMcpRateWindow();
        $write=$this->authorizedBearer($a,'mcp:use mcp.write');$this->nextMcpRateWindow();
        $buyer=$this->authorizedBearer($b,'mcp:use mcp.write');$this->nextMcpRateWindow();
        $foreign=$this->authorizedBearer($c,'mcp:use mcp.write');$this->travelBack();
        $this->lifecycleFlags(true);
        config(['invoices.enabled'=>true,'invoices.draft_writes_enabled'=>true]);
        try{
            $this->startLoopbackServers();
            $list=$this->httpCall($read,'',[],true);
            $this->assertSame(200,$list['status']);
            $map=array_column($list['result']['tools'],null,'name');
            $this->assertCount(49,$map);
            $this->assertCount(49,$list['result']['tools']);
            $names=[...self::ALL_READS,...self::ALL_WRITES,...self::INVOICE_READS,...self::INVOICE_WRITES,...self::LIFE_READS,...self::LIFE_WRITES];
            sort($names);$actual=array_keys($map);sort($actual);$this->assertSame($names,$actual);
            echo "HTTP_BEARER_REGISTRY_49=PASS\n";
            $ids=[];
            foreach([0,1] as $n){
                $order=$this->invoiceOrder($a,$b);
                $p=$this->ok($this->httpCall($read,'bambodia_invoice_source_preview',['order_reference'=>$order->reference()]));
                $d=$this->ok($this->httpCall($write,'bambodia_invoice_draft_create',['order_reference'=>$order->reference(),
                    'expected_version'=>$p['source_version'],'request_id'=>(string)Str::uuid(),'confirm'=>true]));
                $ids[]=$d['invoice_id'];
                if($n===0){
                    $stale=$this->httpArgs($read,$d['invoice_id'],'issue');
                    $this->ok($this->httpCall($write,'bambodia_invoice_draft_update',['invoice_id'=>$d['invoice_id'],'expected_version'=>$d['version'],
                        'request_id'=>(string)Str::uuid(),'confirm'=>true,'due_on'=>now(config('invoices.timezone'))->addDays(2)->toDateString()]));
                    $this->httpDenied($write,'bambodia_invoice_issue',$stale);
                }
            }
            $protected=$this->invoiceSnapshot(false);
            foreach(['issue','void'] as $action){
                // Respect the real MCP 30/minute rate limit.
                if($action==='void'){
                    echo "HTTP_QA_RATE_WINDOW_BEGIN\n";
                    sleep(61);
                    echo "HTTP_QA_RATE_WINDOW_COMPLETE\n";
                }
                $name='bambodia_invoice_'.$action;$x=$this->httpArgs($read,$ids[0],$action);
                $this->httpDenied($read,$name,$x,true);$this->httpDenied($buyer,$name,$x);$this->httpDenied($foreign,$name,$x);
                $this->httpDenied($write,$name,[...$x,'confirm'=>'true']);
                $this->httpDenied($write,$name,[...$x,'expected_version'=>str_repeat('0',64)]);
                if($action==='void')$this->httpDenied($write,$name,[...$x,'reason'=>'Changed reason']);
                // Induce an audit insert failure at the DB boundary of the real
                // HTTP handler. The trigger is private and removed before racing.
                $before=$this->lifecycleRows();
                DB::unprepared("CREATE TRIGGER qa_http_audit_failure BEFORE INSERT ON audit_events FOR EACH ROW BEGIN IF NEW.event = 'mcp.invoice.".$action."' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic audit failure'; END IF; END");
                try{
                    $r=$this->httpCall($write,$name,$x);
                    $this->assertTrue($r['status']===500||($r['status']===200&&($r['result']['isError']??false)===true));
                    $this->assertSame($before,$this->lifecycleRows());
                }finally{DB::unprepared('DROP TRIGGER qa_http_audit_failure');}
                $auditBefore=AuditEvent::query()->where('actor_id',$a->id)->where('event','mcp.invoice.'.$action)->count();
                if($action==='void')$revokedReplay=$x;
                [$r,$s]=$this->race($write,$name,$x,$x,(int)$a->id);
                $p=$this->ok($r);$q=$this->ok($s);
                $this->assertNotSame($p['replayed'],$q['replayed']);
                $this->assertSame([...$p,'replayed'=>false],[...$q,'replayed'=>false]);
                $this->verifyHttpMutation($ids[0],$action,$p,(int)$a->id);
                echo 'HTTP_BEARER_'.strtoupper($action)."_SAME_REQUEST=PASS\n";
                $x=$this->httpArgs($read,$ids[1],$action);$y=[...$x,'request_id'=>(string)Str::uuid()];
                $out=$this->race($write,$name,$x,$y,(int)$a->id);
                $wins=array_values(array_filter($out,fn($r)=>($r['result']['isError']??null)===false));
                $loss=array_values(array_filter($out,fn($r)=>($r['result']['isError']??null)===true));
                $this->assertCount(1,$wins);$this->assertCount(1,$loss);
                $winner=$this->ok($wins[0]);$this->assertFalse($winner['replayed']);
                $this->assertContains($winner['request_id'],[$x['request_id'],$y['request_id']]);
                $this->verifyHttpMutation($ids[1],$action,$winner,(int)$a->id);
                $this->assertSame($auditBefore+2,AuditEvent::query()->where('actor_id',$a->id)->where('event','mcp.invoice.'.$action)->count());
                $this->assertSame($protected,$this->invoiceSnapshot(false));
                echo 'HTTP_BEARER_'.strtoupper($action)."_DISTINCT_REQUEST=PASS\n";
                $this->httpDenied($write,$name,[...$x,'request_id'=>(string)Str::uuid()]);
                $doc=$this->ok($this->httpCall($buyer,'bambodia_invoice_document_get',['invoice_id'=>$ids[0]]));
                $this->assertSame('recipient',$doc['relationship']);$this->assertSame($action==='issue'?'issued':'void',$doc['status']);
                $this->httpDenied($foreign,'bambodia_invoice_document_get',['invoice_id'=>$ids[0]]);
            }
            echo "HTTP_BEARER_SCOPE_PARTICIPANT_STALE=PASS\nHTTP_BEARER_ATOMIC_AUDIT=PASS\n";
            $before=$this->lifecycleRows();
            DB::table('oauth_access_tokens')->where('id',$this->claims($write)['jti'])->update(['revoked'=>true]);
            $this->assertContains($this->httpCall($write,'bambodia_invoice_void',$revokedReplay)['status'],[401,403]);
            $this->assertSame($before,$this->lifecycleRows());
            $this->assertSame($protected,$this->invoiceSnapshot(false));
            echo "HTTP_BEARER_REVOKED_REPLAY_DENIED=PASS\nHTTP_BEARER_PROTECTED_COMMERCE=PASS\n";
        }finally{
            foreach($this->httpServers as $p)if($p->isRunning())$p->stop(1);
            $this->travelBack();
        }
    }
}
