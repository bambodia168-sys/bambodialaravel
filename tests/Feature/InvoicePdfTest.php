<?php

namespace Tests\Feature;

use App\Models\{MarketplaceInvoice,MarketplaceInvoiceDocument,MarketplaceInvoiceOutbox,User};
use App\Support\Invoices\{InvoiceLifecycleService,InvoicePdfRenderer,InvoicePdfService,InvoicePdfStorage};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http,Storage};
use Illuminate\Support\Str;
use Tests\Support\InvoiceLifecycleFixture as Fixture;
use Tests\TestCase;

final class InvoicePdfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake(InvoicePdfStorage::DISK);
        $this->withoutVite();
    }

    private function issued(?string $name=null): MarketplaceInvoice
    {
        $i=Fixture::draft();
        if($name!==null)$i->issuer->update(['name'=>$name]);
        Fixture::enableAllocator();
        config(['invoice_lifecycle.billing_identity_approved'=>true]);
        $service=app(InvoiceLifecycleService::class);
        $p=$service->preview($i->issuer,$i->public_id);
        $service->issue($i->issuer,$i->public_id,$p['version'],(string)Str::uuid(),true);
        return $i->fresh();
    }

    private function enable(): void
    {
        config(['invoice_lifecycle.pdf_enabled'=>true,'invoice_lifecycle.pdf_worker_enabled'=>true]);
    }

    public function test_default_flags_disable_generation_and_download(): void
    {
        $i=$this->issued();
        $this->assertFalse(config('invoice_lifecycle.pdf_enabled'));
        $this->assertFalse(config('invoice_lifecycle.pdf_worker_enabled'));
        $this->assertSame('disabled',app(InvoicePdfService::class)->runOne());
        $this->actingAs($i->issuer)->get(route('studio.invoices.pdf',$i->public_id))->assertNotFound();
        $this->get(route('studio.invoices.show',$i->public_id))->assertOk()->assertDontSee('Download invoice PDF');
        config(['invoice_lifecycle.pdf_enabled'=>true]);
        $this->assertSame('disabled',app(InvoicePdfService::class)->runOne());
        $this->get(route('studio.invoices.pdf',$i->public_id))->assertNotFound();
        $this->assertDatabaseCount('marketplace_invoice_documents',0);
        $this->assertSame(0,MarketplaceInvoiceOutbox::query()->sole()->attempts);
    }

    public function test_atomic_idempotent_generation_and_participant_downloads(): void
    {
        $i=$this->issued();
        $before=Fixture::protectedRecords();
        $this->enable();
        $s=app(InvoicePdfService::class);
        $this->assertSame('completed',$s->runOne());
        $this->assertSame('idle',$s->runOne());
        $doc=MarketplaceInvoiceDocument::query()->sole();
        $out=MarketplaceInvoiceOutbox::query()->sole();
        $this->assertSame('completed',$out->state);
        $this->assertSame(1,$out->attempts);
        $this->assertNull($out->lease_token);
        $bytes=app(InvoicePdfStorage::class)->verified($doc,$i->public_id);
        $this->assertStringStartsWith('%PDF-1.4',$bytes);
        $this->assertStringContainsString('/MediaBox [0 0 595.28 841.89]',$bytes);
        $this->assertStringContainsString(bin2hex($i->invoice_number),$bytes);
        $this->assertStringContainsString(bin2hex('USD 25.00'),$bytes);
        $this->assertSame(hash('sha256',$bytes),$doc->content_sha256);
        $this->assertSame(strlen($bytes),$doc->byte_size);
        $studio=route('studio.invoices.pdf',$i->public_id);
        $account=route('account.invoices.pdf',$i->public_id);
        $this->get($account)->assertRedirect(route('login'));
        $this->actingAs($i->issuer)->get($studio)->assertOk()->assertHeader('Content-Type','application/pdf')
            ->assertHeader('Content-Disposition','attachment; filename="'.$i->invoice_number.'.pdf"')
            ->assertHeader('X-Content-Type-Options','nosniff')->assertHeader('Cache-Control','no-store, private');
        $this->assertSame($bytes,$this->get($studio)->getContent());
        $this->get(route('studio.invoices.show',$i->public_id))->assertOk()->assertSee('Download invoice PDF');
        $this->actingAs($i->recipient)->get($account)->assertOk();
        $this->assertSame($bytes,$this->get($account)->getContent());
        $this->get($studio)->assertForbidden();
        $other=User::query()->create(['name'=>'Unrelated admin','email'=>Str::uuid().'@example.test','password'=>'FixtureOnly123!','role'=>'super_admin']);
        $this->actingAs($other)->get($account)->assertNotFound();
        $this->get($studio)->assertNotFound();
        config(['invoice_lifecycle.pdf_worker_enabled'=>false,'invoice_lifecycle.issuance_enabled'=>false]);
        $this->actingAs($i->recipient)->get($account)->assertOk();
        // Exclude only the synthetic unrelated account added by this test.
        $this->assertSame(array_diff_key($before,['users'=>true]),array_diff_key(Fixture::protectedRecords(),['users'=>true]));
        $this->assertDatabaseCount('marketplace_invoice_documents',1);
    }

    public function test_integrity_failure_and_pending_replay_preserve_original(): void
    {
        $i=$this->issued();$this->enable();$s=app(InvoicePdfService::class);
        $this->assertSame('completed',$s->runOne());
        $doc=MarketplaceInvoiceDocument::query()->sole();
        $bytes=app(InvoicePdfStorage::class)->verified($doc,$i->public_id);
        MarketplaceInvoiceOutbox::query()->update(['state'=>'pending','completed_at'=>null,'available_at'=>now()]);
        $this->assertSame('completed',$s->runOne());
        $this->assertDatabaseCount('marketplace_invoice_documents',1);
        $this->assertSame($bytes,app(InvoicePdfStorage::class)->verified($doc,$i->public_id));
        Storage::disk(InvoicePdfStorage::DISK)->put($doc->storage_key,'tampered');
        $this->actingAs($i->recipient)->get(route('account.invoices.pdf',$i->public_id))->assertConflict();
        MarketplaceInvoiceOutbox::query()->update(['state'=>'pending','available_at'=>now(),'completed_at'=>null]);
        $this->assertSame('retry',$s->runOne());
        $this->assertSame('tampered',Storage::disk(InvoicePdfStorage::DISK)->get($doc->storage_key));
        $this->assertDatabaseCount('marketplace_invoice_documents',1);
    }

    public function test_retry_exhaustion_and_expired_lease(): void
    {
        $i=$this->issued('សាកល្បង');$this->enable();$s=app(InvoicePdfService::class);
        $before=Fixture::protectedRecords();
        MarketplaceInvoiceOutbox::query()->update(['state'=>'leased','lease_token'=>(string)Str::uuid(),'leased_until'=>now()->subMinute()]);
        for($n=1;$n<=InvoicePdfService::MAX_ATTEMPTS;$n++){
            $this->assertSame($n===InvoicePdfService::MAX_ATTEMPTS?'failed':'retry',$s->runOne());
            $this->assertSame($n,MarketplaceInvoiceOutbox::query()->sole()->attempts);
            $this->assertSame('idle',$s->runOne());
            $this->travel(16)->minutes();
        }
        $this->assertSame('failed',MarketplaceInvoiceOutbox::query()->sole()->state);
        $this->assertDatabaseCount('marketplace_invoice_documents',0);
        $this->assertSame($before,Fixture::protectedRecords());
        $this->travelBack();
    }

    public function test_pdf_text_is_data_not_operators_or_external_resources(): void
    {
        $i=$this->issued('Hostile ) Tj /JavaScript ( https://example.test/');
        $this->enable();
        $this->assertSame('completed',app(InvoicePdfService::class)->runOne());
        $doc=MarketplaceInvoiceDocument::query()->sole();
        $bytes=app(InvoicePdfStorage::class)->verified($doc,$i->public_id);
        foreach(['/JavaScript','/OpenAction','/Launch','https://example.test/','/EmbeddedFile','/URI'] as $token)
            $this->assertStringNotContainsString($token,$bytes);
    }

    public function test_file_publication_before_failed_metadata_commit_is_reused_without_overwrite(): void
    {
        $i=$this->issued();$this->enable();$s=app(InvoicePdfService::class);
        $before=Fixture::protectedRecords();
        MarketplaceInvoiceDocument::creating(fn()=>false);
        try {$this->assertSame('retry',$s->runOne());}
        finally {MarketplaceInvoiceDocument::flushEventListeners();}
        $this->assertDatabaseCount('marketplace_invoice_documents',0);
        $disk=Storage::disk(InvoicePdfStorage::DISK);
        $keys=$disk->allFiles($i->public_id);
        $this->assertCount(1,$keys);
        $original=$disk->get($keys[0]);
        $path=$disk->path($keys[0]);
        $inode=fileinode($path);
        $this->travel(16)->minutes();
        $this->assertSame('completed',$s->runOne());
        $doc=MarketplaceInvoiceDocument::query()->sole();
        $this->assertSame($keys[0],$doc->storage_key);
        $this->assertSame($original,$disk->get($keys[0]));
        $this->assertSame($inode,fileinode($path));
        $this->assertSame($before,Fixture::protectedRecords());
        $this->travelBack();
    }

    public function test_storage_rejects_path_traversal_and_symlink_artifacts(): void
    {
        $store=app(InvoicePdfStorage::class);
        try {$store->read('../outside.pdf',str_repeat('a',64),20);$this->fail('Traversal accepted.');}
        catch (\RuntimeException $e){$this->assertSame('Invalid document key.',$e->getMessage());}
        $i=$this->issued();$this->enable();
        $this->assertSame('completed',app(InvoicePdfService::class)->runOne());
        $doc=MarketplaceInvoiceDocument::query()->sole();
        $path=Storage::disk(InvoicePdfStorage::DISK)->path($doc->storage_key);
        $bytes=file_get_contents($path);
        $target=tempnam(sys_get_temp_dir(),'invoice-private-test-');
        try {
            file_put_contents($target,$bytes);
            unlink($path);
            $this->assertTrue(symlink($target,$path));
            $this->actingAs($i->recipient)->get(route('account.invoices.pdf',$i->public_id))->assertConflict();
        } finally {if(is_link($path))unlink($path);if(is_file($target))unlink($target);}
    }

    public function test_multilingual_version_is_pinned_and_original_v1_bytes_preserved(): void
    {
        $this->assertFalse(config('invoice_lifecycle.pdf_multilingual_enabled'));
        $this->assertFalse(config('invoice_lifecycle.pdf_recovery_enabled'));
        $ascii=$this->issued();$this->enable();$s=app(InvoicePdfService::class);
        $this->assertSame('completed',$s->runOne());
        $old=MarketplaceInvoiceDocument::query()->sole();
        $bytes=app(InvoicePdfStorage::class)->verified($old,$ascii->public_id);
        $this->assertSame('invoice-v1',$old->template_version);
        config(['invoice_lifecycle.pdf_multilingual_enabled'=>true]);
        $i=$this->issued('សាកល្បង 示例客户 ลูกค้าตัวอย่าง Nguyễn Văn An');
        $before=Fixture::protectedRecords();
        config(['invoice_lifecycle.pdf_multilingual_enabled'=>false]);
        $this->assertSame('disabled',$s->runOne());
        $this->assertSame(0,MarketplaceInvoiceOutbox::query()->where('marketplace_invoice_id',$i->id)->sole()->attempts);
        config(['invoice_lifecycle.pdf_multilingual_enabled'=>true]);
        $this->assertSame('completed',$s->runOne());
        $doc=MarketplaceInvoiceDocument::query()->where('marketplace_invoice_id',$i->id)->sole();
        $this->assertSame('invoice-v2',$doc->template_version);
        $pdf=app(InvoicePdfStorage::class)->verified($doc,$i->public_id);
        $this->assertStringStartsWith('%PDF-1.4',$pdf);
        $this->assertSame(hash('sha256',$pdf),$doc->content_sha256);
        $this->assertSame($bytes,app(InvoicePdfStorage::class)->verified($old,$ascii->public_id));
        $this->assertSame('idle',$s->runOne());
        config(['invoice_lifecycle.pdf_multilingual_enabled'=>false]);
        $this->actingAs($i->recipient)->get(route('account.invoices.pdf',$i->public_id))->assertOk();
        $this->assertSame($pdf,$this->get(route('account.invoices.pdf',$i->public_id))->getContent());
        $this->assertSame($before,Fixture::protectedRecords());
        $this->assertDatabaseCount('marketplace_invoice_documents',2);
    }

    public function test_confirmed_single_unicode_recovery_preserves_invoice_and_snapshot(): void
    {
        $i=$this->issued('សាកល្បង');$this->enable();$s=app(InvoicePdfService::class);
        for($n=1;$n<=InvoicePdfService::MAX_ATTEMPTS;$n++){
            $this->assertSame($n===InvoicePdfService::MAX_ATTEMPTS?'failed':'retry',$s->runOne());
            $this->travel(16)->minutes();
        }
        $before=Fixture::protectedRecords();
        $sealed=DB::table('marketplace_invoice_snapshots')->where('marketplace_invoice_id',$i->id)->sole();
        $out=MarketplaceInvoiceOutbox::query()->sole();
        $this->artisan('invoices:recover-unicode-pdf',['invoice'=>$i->public_id,'--confirm'=>true])->assertExitCode(1);
        config(['invoice_lifecycle.pdf_multilingual_enabled'=>true,'invoice_lifecycle.pdf_recovery_enabled'=>true]);
        $this->artisan('invoices:recover-unicode-pdf',['invoice'=>$i->public_id])->assertExitCode(1);
        $this->artisan('invoices:recover-unicode-pdf',['invoice'=>$i->public_id,'--confirm'=>true])->assertExitCode(0);
        $this->assertSame('pending',$out->fresh()->state);
        $this->assertSame(0,$out->fresh()->attempts);
        $this->artisan('invoices:recover-unicode-pdf',['invoice'=>$i->public_id,'--confirm'=>true])->assertExitCode(1);
        $this->assertSame('completed',$s->runOne());
        $doc=MarketplaceInvoiceDocument::query()->sole();
        $this->assertSame('invoice-v2',$doc->template_version);
        $this->assertSame($out->id,MarketplaceInvoiceOutbox::query()->sole()->id);
        $this->assertSame((array)$sealed,(array)DB::table('marketplace_invoice_snapshots')->where('marketplace_invoice_id',$i->id)->sole());
        $this->assertSame($before,Fixture::protectedRecords());
        $this->assertDatabaseCount('marketplace_invoice_number_reservations',1);
        $this->artisan('invoices:recover-unicode-pdf',['invoice'=>$i->public_id,'--confirm'=>true])->assertExitCode(1);
        $this->travelBack();
    }

    public function test_v2_literal_markup_and_unsupported_character_fail_closed(): void
    {
        $renderer=app(\App\Support\Invoices\MultilingualInvoicePdfRenderer::class);
        $i=$this->issued('សាកល្បង <img src="file:///etc/passwd">');
        $sealed=app(\App\Support\Invoices\IssuedInvoiceDocumentReader::class)->read($i->issuer,true,$i->public_id);
        $pdf=$renderer->render($sealed);
        $this->assertSame($pdf,$renderer->render($sealed));
        foreach(['/JavaScript','/OpenAction','/Launch','/EmbeddedFile','/URI'] as $token)
            $this->assertStringNotContainsString($token,$pdf);
        $sealed['issuer']['display_name']="Invalid \u{202E} text";
        $this->expectException(\RuntimeException::class);
        $renderer->render($sealed);
    }
}
