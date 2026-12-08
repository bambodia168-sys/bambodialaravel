<?php

namespace Tests\Feature;

use App\Models\{ShortLink, SocialMediaPage, SocialMediaPost, User};
use App\Support\SocialMedia\{PostLinkShortener, PublicationBatch, PublicationWorker, ShortLinkService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ShortLinkManagerTest extends TestCase
{
    use RefreshDatabase;

    private function actor(string $suffix, string $role = 'super_admin'): User
    {
        return User::create(['name'=>'Short Links '.$suffix,'username'=>'short_manage_'.$suffix,
            'email'=>'short-manage-'.$suffix.'@example.test','password'=>'TestPassword123!',
            'role'=>$role,'locale'=>'en']);
    }

    private function enableLinks(): void
    {
        config(['social_media.enabled'=>true,'short_links.creation_enabled'=>true,
            'short_links.redirect_enabled'=>true,'short_links.external_hosts'=>['example.org']]);
    }

    private function availability(ShortLink $link): string
    {
        return route('dashboard.social-media.short-links.availability',$link->id);
    }

    public function test_feature_and_capability_gates_and_owner_scoping(): void
    {
        $owner=$this->actor('owner');
        $other=$this->actor('other');
        $restricted=$this->actor('restricted','admin');
        $index=route('dashboard.social-media.short-links.index');
        $store=route('dashboard.social-media.short-links.store');
        config(['social_media.enabled'=>true,'short_links.creation_enabled'=>false,'short_links.redirect_enabled'=>false]);
        $this->actingAs($owner)->get($index)->assertNotFound();
        $this->enableLinks();
        $this->actingAs($restricted)->get($index)->assertForbidden();
        $this->postJson($store,['url'=>'https://bambodia.com/product'])->assertForbidden();
        $link=app(ShortLinkService::class)->create($owner,'https://bambodia.com/product?ref=privatefixture');
        $this->actingAs($other)->get($index)->assertOk()->assertDontSee('privatefixture');
        $this->patchJson($this->availability($link),['active'=>'0','unshared'=>'1','password'=>'TestPassword123!'])->assertNotFound();
        $this->assertTrue($link->fresh()->is_active);
    }

    public function test_manual_creation_search_copy_markup_tracking_and_gate(): void
    {
        $this->enableLinks();
        $owner=$this->actor('owner');
        $store=route('dashboard.social-media.short-links.store');
        $index=route('dashboard.social-media.short-links.index');
        $url='https://example.org/article?ref=shortfixture';
        $this->actingAs($owner)->post($store,['url'=>$url,'tracking_enabled'=>'1'])->assertRedirect($index);
        $this->post($store,['url'=>$url,'tracking_enabled'=>'1'])->assertRedirect($index);
        $link=ShortLink::sole();
        $this->assertTrue($link->tracking_enabled);
        $this->assertSame($url,$link->original_url);
        $this->assertDatabaseCount('short_links',1);
        $this->get($index.'?q=shortfixture&status=active')->assertOk()->assertSee($link->publicUrl())->assertSee('data-short-copy',false);
        $this->get($index.'?status=inactive')->assertOk()->assertDontSee($link->publicUrl());
        $this->get($index.'?q=nomatch')->assertOk()->assertDontSee($link->publicUrl());
        $this->postJson($store,['url'=>'https://evil.example/'])->assertUnprocessable();
        $this->assertDatabaseCount('short_links',1);
        $this->get('/s/'.$link->code)->assertRedirect($url);
        $this->assertSame(1,$link->fresh()->click_count);
        config(['short_links.creation_enabled'=>false]);
        $this->get($index)->assertOk()->assertSee('New link creation is disabled');
        $this->post($store,['url'=>$url])->assertNotFound();
        $this->get('/s/'.$link->code)->assertRedirect($url);
    }

    public function test_unreferenced_link_disable_restore_requires_confirmation_and_cannot_retarget(): void
    {
        $this->enableLinks();
        $owner=$this->actor('owner');
        $link=app(ShortLinkService::class)->create($owner,'https://bambodia.com/product',true);
        $path=$this->availability($link);
        $this->actingAs($owner)->patchJson($path,['active'=>'0','password'=>'TestPassword123!'])->assertUnprocessable();
        $this->patchJson($path,['active'=>'0','unshared'=>'1','password'=>'wrong'])->assertUnprocessable();
        $this->patch($path,['active'=>'0','unshared'=>'1','password'=>'TestPassword123!',
            'original_url'=>'https://evil.example/','code'=>'override','tracking_enabled'=>false,'click_count'=>99])->assertRedirect();
        $fresh=$link->fresh();
        $this->assertFalse($fresh->is_active);
        $this->assertSame($link->code,$fresh->code);
        $this->assertSame($link->original_url,$fresh->original_url);
        $this->assertTrue($fresh->tracking_enabled);
        $this->assertSame(0,$fresh->click_count);
        $this->get('/s/'.$link->code)->assertNotFound();
        $this->patch($path,['active'=>'1','password'=>'TestPassword123!'])->assertRedirect();
        $this->get('/s/'.$link->code)->assertRedirect($link->original_url);
        $this->assertDatabaseCount('short_links',1);
    }

    public function test_all_saved_post_references_protect_availability_and_approval_hashes(): void
    {
        $this->enableLinks();
        $owner=$this->actor('owner');
        $other=$this->actor('other');
        $link=app(ShortLinkService::class)->create($owner,'https://bambodia.com/product');
        $batch=app(PublicationBatch::class);
        $this->actingAs($owner);
        foreach (['draft','scheduled','published','processing','publishing','unconfirmed','cancelled','failed'] as $status) {
            $post=SocialMediaPost::create(['created_by'=>$other->id,'body'=>'Manual '.$link->publicUrl(),
                'page_ids'=>[],'status'=>$status,'version'=>1]);
            $hash=$batch->fingerprint($post);
            $this->patch($this->availability($link),['active'=>'0','unshared'=>'1','password'=>'TestPassword123!'])->assertStatus(409);
            $this->assertTrue($link->fresh()->is_active);
            $this->assertSame($hash,$batch->fingerprint($post->fresh()));
            $post->delete();
        }
        $post=SocialMediaPost::create(['created_by'=>$owner->id,'body'=>$link->original_url,
            'publishing_body'=>$link->publicUrl(),'page_ids'=>[],'status'=>'published','version'=>1]);
        $hash=$batch->fingerprint($post);
        $this->patch($this->availability($link),['active'=>'0','unshared'=>'1','password'=>'TestPassword123!'])->assertStatus(409);
        $this->assertSame($hash,$batch->fingerprint($post->fresh()));
        $this->get(route('dashboard.social-media.short-links.index'))->assertOk()->assertSee('Protected by saved post');
        $this->get('/s/'.$link->code)->assertRedirect($link->original_url);
    }

    public function test_manually_pasted_inactive_link_cannot_be_approved_or_sent(): void
    {
        $this->enableLinks();
        config(['social_media.live_publishing_enabled'=>true]);
        $owner=$this->actor('owner');
        $link=app(ShortLinkService::class)->create($owner,'https://bambodia.com/product');
        $this->actingAs($owner)->patch($this->availability($link),['active'=>'0','unshared'=>'1','password'=>'TestPassword123!'])->assertRedirect();
        $page=SocialMediaPage::create(['connected_by'=>$owner->id,'provider'=>'facebook','provider_page_id'=>'123',
            'name'=>'Fixture Page','access_token'=>'fixture','verified_at'=>now()]);
        $post=SocialMediaPost::create(['created_by'=>$owner->id,'body'=>$link->publicUrl(),
            'page_ids'=>[$page->id],'status'=>'draft','version'=>1]);
        $batch=app(PublicationBatch::class);
        $hash=$batch->fingerprint($post);
        $this->assertNull($post->publishing_body);
        $this->assertFalse(app(PostLinkShortener::class)->readyForPublication($post));
        Http::preventStrayRequests();
        Http::fake();
        $this->post(route('dashboard.social-media.confirm',$post),['fingerprint'=>$hash,'mode'=>'now',
            'confirm'=>'1','password'=>'TestPassword123!'])->assertStatus(409);
        $this->assertSame('idle',app(PublicationWorker::class)->runOne());
        $this->assertDatabaseCount('social_media_publications',0);
        Http::assertNothingSent();
        $this->patch($this->availability($link),['active'=>'1','password'=>'TestPassword123!'])->assertRedirect();
        $this->assertTrue(app(PostLinkShortener::class)->readyForPublication($post->fresh()));
        $this->assertSame($hash,$batch->fingerprint($post->fresh()));
    }

    public function test_table_paginates_ten_and_retains_owner_scoped_filters(): void
    {
        $this->enableLinks();
        $owner=$this->actor('table');
        $other=$this->actor('table_other');
        $service=app(ShortLinkService::class);
        $index=route('dashboard.social-media.short-links.index');
        $items=[];
        for($i=1;$i<=13;$i++){
            $items[]=$service->create($owner,'https://bambodia.com/product?ref=tablefixture-'.$i,$i%2===0);
        }
        $foreign=$service->create($other,'https://bambodia.com/project?ref=tablefixture-foreign',true);
        $items[0]->update(['is_active'=>false]);
        SocialMediaPost::create(['created_by'=>$other->id,'body'=>$items[1]->publicUrl(),'page_ids'=>[],'status'=>'draft','version'=>1]);
        $this->actingAs($owner)->get($index.'?q=tablefixture')->assertOk()
            ->assertViewHas('total',13)->assertViewHas('links',fn($p)=>$p->total()===13 && $p->count()===10 && $p->perPage()===10)
            ->assertDontSee($foreign->publicUrl())->assertSee('Go to');
        $this->get($index.'?q=tablefixture&page=2')->assertOk()
            ->assertViewHas('links',fn($p)=>$p->count()===3 && $p->currentPage()===2 && str_contains($p->previousPageUrl(),'q=tablefixture'));
        $this->get($index.'?q=tablefixture&page=99')->assertRedirect($index.'?q=tablefixture&page=2');
        $this->get($index.'?status=protected&tracking=enabled')->assertOk()
            ->assertViewHas('links',fn($p)=>$p->total()===1 && $p->items()[0]->id===$items[1]->id)
            ->assertSee('Protected by saved post');
        $this->get($index.'?status=inactive&tracking=disabled')->assertOk()
            ->assertViewHas('links',fn($p)=>$p->total()===1 && $p->items()[0]->id===$items[0]->id);
        $this->get($index.'?q='.urlencode($items[2]->publicUrl()))->assertOk()
            ->assertViewHas('links',fn($p)=>$p->total()===1 && $p->items()[0]->id===$items[2]->id);
        $this->get($index.'?tracking=invalid')->assertSessionHasErrors('tracking');
        $this->get($index.'?page=0')->assertSessionHasErrors('page');
        $this->assertDatabaseCount('short_links',14);
    }
}
