<?php

namespace Tests\Feature;

use App\Models\{MarketplaceInvoiceSnapshot,User};
use App\Support\Invoices\InvoiceLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use Tests\Support\InvoiceLifecycleFixture as Fixture;
use Tests\TestCase;

final class InvoiceNativeIssuanceInterfaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->withoutVite();
    }

    private function enable(): void
    {
        Fixture::enableAllocator();
        config(['invoice_lifecycle.billing_identity_approved'=>true,'invoice_lifecycle.native_issuance_enabled'=>true]);
    }

    private function args($i): array
    {
        $preview=app(InvoiceLifecycleService::class)->preview($i->issuer,$i->public_id);
        return ['expected_version'=>$preview['version'],'request_id'=>(string)Str::uuid(),'confirm'=>'1'];
    }

    public function test_default_and_independent_native_flags_and_guest_access(): void
    {
        $i=Fixture::draft();
        $url=route('studio.invoices.issue-review',$i->public_id);
        $post=route('studio.invoices.issue',$i->public_id);
        $this->assertFalse(config('invoice_lifecycle.native_issuance_enabled'));
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($i->issuer)->get($url)->assertNotFound();
        $this->postJson($post,[])->assertNotFound();
        $this->get(route('studio.invoices.show',$i->public_id))->assertOk()->assertDontSee('Review issuance');
        $this->enable();
        config(['invoice_lifecycle.native_issuance_enabled'=>false]);
        $this->get($url)->assertNotFound();
        $this->postJson($post,[])->assertNotFound();
        config(['invoice_lifecycle.native_issuance_enabled'=>true,'invoice_lifecycle.billing_identity_approved'=>false]);
        $this->get($url)->assertNotFound();
        $this->assertDatabaseCount('marketplace_invoice_number_reservations',0);
    }

    public function test_review_confirm_and_issued_document_visibility(): void
    {
        // Exercise all validation variants independently of the production rate limit.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $i=Fixture::draft();$this->enable();
        $review=route('studio.invoices.issue-review',$i->public_id);
        $post=route('studio.invoices.issue',$i->public_id);
        $show=route('studio.invoices.show',$i->public_id);
        $account=route('account.invoices.show',$i->public_id);
        $this->actingAs($i->recipient)->get($account)->assertNotFound();
        $this->get(route('account.invoices.index'))->assertOk()->assertDontSee($i->public_id);
        $this->actingAs($i->issuer)->get($show)->assertOk()->assertSee('Review issuance');
        $before=Fixture::protectedRecords();
        $this->get($review)->assertOk()->assertHeader('Cache-Control','no-store, private')
            ->assertHeader('Referrer-Policy','no-referrer')->assertSee('NUMBER ASSIGNED ON ISSUANCE')
            ->assertSee('Total: USD 25.00')->assertSee($i->recipient->name)->assertDontSee($i->recipient->email)
            ->assertSee('name="confirm" value="1" required',false)->assertDontSee('name="confirm" value="1" checked',false);
        $this->assertSame($before,Fixture::protectedRecords());
        $this->assertDatabaseCount('marketplace_invoice_number_reservations',0);
        $args=$this->args($i);
        foreach ([null,true,'0','true'] as $value) $this->postJson($post,[...$args,'confirm'=>$value])->assertUnprocessable();
        foreach (['total','recipient_id','invoice_number','send_email'] as $field) $this->postJson($post,[...$args,$field=>'invalid'])->assertUnprocessable();
        $other=User::query()->create(['name'=>'Unrelated administrator','email'=>Str::uuid().'@example.test','password'=>'FixtureOnly123!','role'=>'super_admin']);
        $this->actingAs($other)->get($review)->assertNotFound();
        $this->postJson($post,$args)->assertNotFound();
        $this->actingAs($i->issuer)->post($post,$args)->assertRedirect($show)->assertHeader('Cache-Control','no-store, private');
        $i->refresh();
        $this->assertMatchesRegularExpression('/^inv-[1-9][0-9]{9}$/D',$i->invoice_number);
        $this->assertSame('issued',$i->status);
        $this->post($post,$args)->assertRedirect($show);
        $this->postJson($post,[...$args,'request_id'=>(string)Str::uuid()])->assertConflict();
        $this->get($show)->assertOk()->assertSee($i->invoice_number)->assertSee('SEALED DOCUMENT')
            ->assertDontSee('Review issuance')->assertDontSee('Save due date')->assertDontSee('Discard draft');
        $this->actingAs($i->recipient)->get(route('account.invoices.index'))->assertOk()->assertSee($i->invoice_number);
        $this->get($account)->assertOk()->assertSee('Issued invoice document')->assertSee('Current order payment state')
            ->assertSee('Total: USD 25.00')->assertDontSee('Review issuance')->assertDontSee('Save due date');
        $this->actingAs($other)->get($account)->assertNotFound();
        $this->get($show)->assertNotFound();
        $this->assertDatabaseCount('marketplace_invoice_number_reservations',1);
        $this->assertDatabaseCount('marketplace_invoice_snapshots',1);
        $this->assertDatabaseCount('marketplace_invoice_outbox',1);
        $this->assertDatabaseCount('marketplace_invoice_documents',0);
        $this->assertSame(1,DB::table('audit_events')->where('event','invoice.issue')->count());
    }

    public function test_stale_preview_and_frozen_rendering_with_live_order_state(): void
    {
        $i=Fixture::draft();$this->enable();
        $original=$i->issuer->name;$args=$this->args($i);
        $i->issuer->update(['name'=>'Updated seller display']);
        $this->actingAs($i->issuer)->postJson(route('studio.invoices.issue',$i->public_id),$args)->assertConflict();
        $this->assertDatabaseCount('marketplace_invoice_number_reservations',0);
        $args=$this->args($i);
        $this->post(route('studio.invoices.issue',$i->public_id),$args)->assertRedirect();
        $i->issuer->update(['name'=>'Later seller display']);
        $i->order->update(['total'=>'99.00','listing_title'=>'Later order item']);
        config(['invoice_lifecycle.native_issuance_enabled'=>false,'invoice_lifecycle.issuance_enabled'=>false,
            'invoice_lifecycle.numbering_reconciled'=>false,'invoice_lifecycle.billing_identity_approved'=>false]);
        $r=$this->actingAs($i->recipient)->get(route('account.invoices.show',$i->public_id))->assertOk();
        $r->assertSee('Updated seller display')->assertSee('Total: USD 25.00')->assertSee('Synthetic lifecycle item')
            ->assertSee('Source needs review. No collectible amount is asserted.')->assertDontSee('Later order item');
        $this->assertStringNotContainsString('Later seller display',$r->viewData('document')['issuer']['display_name']);
        $this->assertSame('Updated seller display',$r->viewData('document')['issuer']['display_name']);
        $this->assertSame('review_required',$r->viewData('invoice')['payment_state']);
        $newBuyer=User::query()->create(['name'=>'New buyer','email'=>Str::uuid().'@example.test','password'=>'FixtureOnly123!','role'=>'customer']);
        $i->order->update(['buyer_id'=>$newBuyer->id]);
        $this->get(route('account.invoices.show',$i->public_id))->assertNotFound();
        // Even a coordinated current order/invoice ownership change must not expose the historical snapshot.
        $i->forceFill(['recipient_id'=>$newBuyer->id])->save();
        $this->actingAs($newBuyer)->get(route('account.invoices.show',$i->public_id))->assertNotFound();
        $this->get(route('account.invoices.index'))->assertOk()->assertDontSee($i->fresh()->invoice_number);
    }

    public function test_new_format_missing_snapshot_fails_closed_without_legacy_fallback(): void
    {
        $i=Fixture::draft();$this->enable();
        $i->forceFill(['status'=>'issued','invoice_number'=>'inv-1111111111','issued_at'=>now()])->save();
        $this->actingAs($i->recipient)->get(route('account.invoices.show',$i->public_id))->assertNotFound()
            ->assertDontSee('Synthetic lifecycle item');
    }

    public function test_legacy_non_random_document_retains_prior_read_only_view(): void
    {
        $i=Fixture::draft();
        $i->forceFill(['status'=>'issued','invoice_number'=>'LEGACY-QA-1','issued_at'=>now()])->save();
        $this->actingAs($i->recipient)->get(route('account.invoices.show',$i->public_id))->assertOk()
            ->assertSee('LEGACY-QA-1')->assertSee('Total: USD 25.00')->assertDontSee('Review issuance');
    }
}
