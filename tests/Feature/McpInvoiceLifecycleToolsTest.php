<?php
namespace Tests\Feature;

use App\Models\{AuditEvent,MarketplaceInvoice,MarketplaceInvoiceDocument,User};
use App\Support\Invoices\{InvoiceLifecycleService,InvoiceVoidService,InvoicePdfService,InvoicePdfStorage};
use App\Support\Mcp\{InvoiceLifecycleTools as Tools,InvoiceReadTools,InvoiceWriteTools};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http,Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\InvoiceLifecycleFixture as Fixture;
use Tests\TestCase;

final class McpInvoiceLifecycleToolsTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp():void
    {
        parent::setUp();Http::preventStrayRequests();Storage::fake(InvoicePdfStorage::DISK);
        Fixture::enableAllocator();
        config(['invoice_lifecycle.billing_identity_approved'=>true,'invoice_lifecycle.void_enabled'=>true,
            'invoice_lifecycle.pdf_enabled'=>true,'invoice_lifecycle.pdf_worker_enabled'=>true,
            'invoice_lifecycle.pdf_multilingual_enabled'=>true,'mcp.production_writes_enabled'=>true]);
    }
    private function fixture():MarketplaceInvoice
    {
        $i=Fixture::draft();$i->issuer->update(['role'=>'super_admin']);$i->recipient->update(['role'=>'super_admin']);
        return $i->fresh();
    }
    private function enable():void
    {config(['invoice_lifecycle.mcp_read_enabled'=>true,'invoice_lifecycle.mcp_write_enabled'=>true]);}
    private function invoke(string $name,User $actor,array $args,bool $read=true,bool $write=true):array
    {return app(Tools::class)->call('bambodia_invoice_'.$name,$args,$actor,$read,$write);}
    private function reject(callable $fn,string $field):void
    {
        try{$fn();$this->fail('Expected rejection: '.$field);}
        catch(ValidationException $e){$this->assertArrayHasKey($field,$e->errors());}
    }
    private function issueArgs(MarketplaceInvoice $i):array
    {
        $p=$this->invoke('issue_preview',$i->issuer,['invoice_id'=>$i->public_id],true,false);
        return ['invoice_id'=>$i->public_id,'expected_version'=>$p['expected_version'],'request_id'=>(string)Str::uuid(),'confirm'=>true];
    }
    private function allRows():array
    {
        $r=Fixture::protectedRecords();
        foreach(['marketplace_invoice_number_reservations','marketplace_invoice_snapshots','marketplace_invoice_documents','marketplace_invoice_voids','marketplace_invoice_outbox'] as $t)
            $r[$t]=hash('sha256',DB::table($t)->orderBy('id')->get()->toJson());
        return $r;
    }
    public function test_registry_gates_schemas_and_direct_scope_denials():void
    {
        $i=$this->fixture();$id=['invoice_id'=>$i->public_id];$a=$i->issuer;
        $old=[InvoiceReadTools::definitions(),InvoiceWriteTools::definitions(true)];
        $this->assertSame([],Tools::definitions(true));
        $this->reject(fn()=>$this->invoke('issue_preview',$a,$id),'access');
        $this->enable();
        $defs=Tools::definitions(true);$this->assertSame([...Tools::READ,...Tools::WRITE],array_column($defs,'name'));
        $this->assertSame(Tools::READ,array_column(Tools::definitions(false),'name'));
        foreach($defs as $d){
            $write=in_array($d['name'],Tools::WRITE,true);
            $this->assertFalse($d['inputSchema']['additionalProperties']);
            $this->assertSame(!$write,$d['annotations']['readOnlyHint']);
            if($write)$this->assertSame(['type'=>'boolean','const'=>true],$d['inputSchema']['properties']['confirm']);
        }
        $this->assertSame($old,[InvoiceReadTools::definitions(),InvoiceWriteTools::definitions(true)]);
        $args=$this->issueArgs($i);$before=$this->allRows();
        foreach([false,0,1,'true','1',null] as $bad)$this->reject(fn()=>$this->invoke('issue',$a,[...$args,'confirm'=>$bad]),'confirm');
        $this->reject(fn()=>$this->invoke('issue',$a,$args,true,false),'access');
        $this->reject(fn()=>$this->invoke('issue',$a,$args,false,true),'access');
        $this->reject(fn()=>$this->invoke('issue_preview',$a,$id,false,true),'access');
        $this->reject(fn()=>$this->invoke('issue',$a,[...$args,'total'=>'1.00']),'arguments');
        $this->reject(fn()=>$this->invoke('issue',$a,[...$args,'invoice_id'=>1]),'invoice_id');
        config(['invoice_lifecycle.mcp_write_enabled'=>false]);
        $this->assertSame(Tools::READ,array_column(Tools::definitions(true),'name'));
        $this->reject(fn()=>$this->invoke('issue',$a,$args),'access');
        config(['invoice_lifecycle.mcp_write_enabled'=>true,'mcp.production_writes_enabled'=>false]);
        $this->reject(fn()=>$this->invoke('issue',$a,$args),'access');
        config(['mcp.production_writes_enabled'=>true,'invoice_lifecycle.issuance_enabled'=>false]);
        $this->assertSame([Tools::READ[1],Tools::WRITE[1]],array_column(Tools::definitions(true),'name'));
        $this->reject(fn()=>$this->invoke('issue_preview',$a,$id),'access');
        $this->assertSame($before,$this->allRows());
        $a->update(['role'=>'freelancer']);$this->reject(fn()=>$this->invoke('document_get',$a,$id),'access');
        $a->update(['role'=>'super_admin','account_status'=>'suspended']);$this->reject(fn()=>$this->invoke('document_get',$a,$id),'access');
    }
    public function test_sealed_document_void_preview_and_cross_channel_replay():void
    {
        $i=$this->fixture();$this->enable();$id=['invoice_id'=>$i->public_id];$a=$i->issuer;$buyer=$i->recipient;
        $other=User::query()->create(['name'=>'Unrelated','email'=>Str::uuid().'@example.test','password'=>'FixtureOnly123!','role'=>'super_admin','account_status'=>'active']);
        $before=$this->allRows();$args=$this->issueArgs($i);
        $this->assertSame($before,$this->allRows());
        foreach([$buyer,$other] as $u)$this->reject(fn()=>$this->invoke('issue',$u,$args),'resource');
        $this->reject(fn()=>$this->invoke('document_get',$buyer,$id),'resource');
        $issued=$this->invoke('issue',$a,$args);
        $this->assertMatchesRegularExpression('/^inv-[1-9][0-9]{9}$/D',$issued['invoice_number']);
        $this->assertSame([...$issued,'replayed'=>true],$this->invoke('issue',$a,$args));
        $native=app(InvoiceLifecycleService::class)->issue($a,$i->public_id,$args['expected_version'],$args['request_id'],true);
        $this->assertTrue($native['replayed']);$this->assertSame($issued['audit_id'],$native['audit_id']);
        $this->reject(fn()=>$this->invoke('issue',$a,[...$args,'request_id'=>(string)Str::uuid()]),'conflict');
        $this->assertSame('completed',app(InvoicePdfService::class)->runOne());
        $readBefore=$this->allRows();$doc=$this->invoke('document_get',$buyer,$id,true,false);
        $this->assertSame('recipient',$doc['relationship']);$this->assertSame('25.00',$doc['document']['total']);
        $this->assertSame($issued['snapshot_sha256'],$doc['snapshot_sha256']);$this->assertNotNull($doc['pdf']);
        foreach(['storage_key','storage_disk','issuer_id','recipient_id','payload','email','download_url'] as $key)
            $this->assertStringNotContainsString('"'.$key.'"',json_encode($doc));
        $this->reject(fn()=>$this->invoke('document_get',$other,$id),'resource');
        $reason='Synthetic void សេវាកម្ម';
        $this->reject(fn()=>$this->invoke('document_get',$buyer,[...$id,'void_reason'=>$reason]),'resource');
        $p=$this->invoke('document_get',$a,[...$id,'void_reason'=>$reason],true,false);
        $this->assertSame($readBefore,$this->allRows());
        $v=[...$id,'reason'=>$reason,'expected_version'=>$p['void_expected_version'],'request_id'=>(string)Str::uuid(),'confirm'=>true];
        $this->reject(fn()=>$this->invoke('void',$a,[...$v,'reason'=>'Changed reason']),'conflict');
        $this->reject(fn()=>$this->invoke('void',$buyer,$v),'resource');
        $r=$this->invoke('void',$a,$v);$this->assertSame('void',$r['status']);$this->assertSame($issued['invoice_number'],$r['invoice_number']);
        $this->assertSame([...$r,'replayed'=>true],$this->invoke('void',$a,$v));
        $this->assertNull($this->invoke('document_get',$buyer,$id)['pdf']);
        $this->assertSame('completed',app(InvoicePdfService::class)->runOne());
        $final=$this->invoke('document_get',$buyer,$id);
        $this->assertSame($reason,$final['void']['reason']);$this->assertSame('void',$final['pdf']['kind']);
        $original=MarketplaceInvoiceDocument::query()->where('kind','original')->sole();
        $this->assertSame($doc['pdf']['sha256'],hash('sha256',app(InvoicePdfStorage::class)->verified($original,$i->public_id)));
        $this->assertDatabaseCount('marketplace_invoice_number_reservations',1);$this->assertDatabaseCount('marketplace_invoice_snapshots',1);
        foreach(['invoice.issue','invoice.void','mcp.invoice.issue','mcp.invoice.void'] as $event)
            $this->assertSame(1,AuditEvent::query()->where('event',$event)->count());
        $this->assertSame(array_diff_key($before,array_flip(['marketplace_invoices','mcp_invoice_operations','audit_events','marketplace_invoice_number_reservations','marketplace_invoice_snapshots','marketplace_invoice_documents','marketplace_invoice_voids','marketplace_invoice_outbox'])),
            array_diff_key($this->allRows(),array_flip(['marketplace_invoices','mcp_invoice_operations','audit_events','marketplace_invoice_number_reservations','marketplace_invoice_snapshots','marketplace_invoice_documents','marketplace_invoice_voids','marketplace_invoice_outbox'])));
        $marked=MarketplaceInvoiceDocument::query()->where('kind','void')->sole();
        Storage::disk(InvoicePdfStorage::DISK)->put($marked->storage_key,'corrupt');
        $this->reject(fn()=>$this->invoke('document_get',$buyer,$id),'conflict');
    }
    public function test_late_audit_rollback_and_native_to_mcp_replay():void
    {
        $i=$this->fixture();$this->enable();$args=$this->issueArgs($i);$before=$this->allRows();
        AuditEvent::creating(function($e){if($e->event==='mcp.invoice.issue')throw new \RuntimeException('Synthetic MCP audit failure');});
        try{
            try{$this->invoke('issue',$i->issuer,$args);$this->fail('Expected rollback');}
            catch(\RuntimeException $e){$this->assertSame('Synthetic MCP audit failure',$e->getMessage());}
            $this->assertSame($before,$this->allRows());
        }finally{AuditEvent::flushEventListeners();}
        app(InvoiceLifecycleService::class)->issue($i->issuer,$i->public_id,$args['expected_version'],$args['request_id'],true);
        $this->assertTrue($this->invoke('issue',$i->issuer,$args)['replayed']);
        $this->assertSame(0,AuditEvent::query()->where('event','mcp.invoice.issue')->count());
        $id=['invoice_id'=>$i->public_id];$reason='Synthetic correction';
        $p=$this->invoke('document_get',$i->issuer,[...$id,'void_reason'=>$reason]);
        $v=[...$id,'reason'=>$reason,'expected_version'=>$p['void_expected_version'],'request_id'=>(string)Str::uuid(),'confirm'=>true];
        $before=$this->allRows();
        AuditEvent::creating(function($e){if($e->event==='mcp.invoice.void')throw new \RuntimeException('Synthetic MCP void audit failure');});
        try{
            try{$this->invoke('void',$i->issuer,$v);$this->fail('Expected rollback');}
            catch(\RuntimeException $e){$this->assertSame('Synthetic MCP void audit failure',$e->getMessage());}
            $this->assertSame($before,$this->allRows());
        }finally{AuditEvent::flushEventListeners();}
        $i->order->update(['status'=>'completed','receipt_number'=>(string)Str::uuid(),'completed_at'=>now()]);
        $this->reject(fn()=>$this->invoke('void',$i->issuer,$v),'conflict');
        $this->assertSame('issued',$i->fresh()->status);
    }
}
