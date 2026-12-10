<?php

namespace Tests\Feature;

use App\Models\{MediaAsset,SiteSetting,User};
use App\Support\{HomepageCampaign,HomeHeroBackground,FooterBackground,VideoPlayerSettings};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class HomepageCampaignTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::create(['name'=>'Campaign QA','email'=>uniqid($role,true).'@example.test','password'=>'CampaignQa123456!','role'=>$role]);
    }

    private function asset(User $owner,string $id,string $mime='video/mp4',string $review='pending',bool $exists=true): MediaAsset
    {
        $path='campaign-qa/'.$id.'.mp4';
        if($exists)Storage::disk('local')->put($path,'0123456789abcdefghijklmnopqrstuv');
        $asset=MediaAsset::create(['user_id'=>$owner->id,'original_name'=>'Campaign '.$id.'.mp4','storage_path'=>$path,'storage_disk'=>'local','mime_type'=>$mime,'bytes'=>32,'width'=>640,'height'=>360,'alt_text'=>'Campaign test media','rights_basis'=>'owned','rights_holder'=>'Fixture owner','review_status'=>$review]);
        $asset->forceFill(['public_id'=>$id])->save();
        return $asset;
    }

    private function publish(array $values=[]){
        return $this->post(route('dashboard.homepage-campaign.save'),array_replace(app(HomepageCampaign::class)->defaults(),['confirm'=>1],$values));
    }

    public function test_legacy_is_preserved_until_save_live_and_disable_restores_it(): void
    {
        Storage::fake('local');
        $c=app(HomepageCampaign::class);$admin=$this->user('admin');
        $v1=$this->asset($admin,'135677558');$v2=$this->asset($admin,'229852800');
        $before=$this->get('/')->assertOk()->assertSee('id="bambodia-advantage"',false)->assertSee('id="bambodia-join"',false)->assertDontSee('id="bambodia-campaign"',false)->assertDontSee('homepage-campaign.js')->getContent();
        $this->assertSame(3,substr_count($before,'class="bambodia-advantage-card"'));
        $this->assertNull($c->live());
        $this->get(route('home.campaign.video',$v1->public_id))->assertNotFound();
        $this->get($v1->previewUrl())->assertNotFound();
        $this->actingAs($admin)->get('/dashboard/appearance')->assertOk()->assertSee('data-hc-appearance-row',false)->assertSee('data-hb-appearance-row',false)->assertSee('data-fb-appearance-row',false);
        $this->get(route('dashboard.homepage-campaign.index'))->assertOk()->assertSee('Save Live')->assertSee('Restore defaults')->assertSee('135677558')->assertSee('229852800')->assertSee('Pearl White &amp; Champagne',false)->assertSee('Midnight Navy');
        $this->assertNull($c->live());
        $this->assertSame(0,SiteSetting::query()->where('key','like','appearance.homepage_campaign.%')->count());
        $this->post(route('dashboard.homepage-campaign.reset'))->assertRedirect();
        $this->assertNull($c->live());
        $this->get('/')->assertOk()->assertSee('id="bambodia-advantage"',false);
        $hero=app(HomeHeroBackground::class)->read('light','live');
        $footer=app(FooterBackground::class)->live('dark');$player=VideoPlayerSettings::read();
        $this->publish()->assertRedirect();
        $this->assertSame(['135677558','229852800'],$c->live()['video_ids']);
        $this->assertSame($hero,app(HomeHeroBackground::class)->read('light','live'));
        $this->assertSame($footer,app(FooterBackground::class)->live('dark'));
        $this->assertSame($player,VideoPlayerSettings::read());
        $this->get('/')->assertOk()->assertSee('id="bambodia-campaign"',false)->assertDontSee('id="bambodia-advantage"',false)->assertDontSee('id="bambodia-join"',false)->assertSee('My Account')->assertSee('Find Jobs')->assertSee('href="'.route('account').'"',false)->assertSee('href="'.route('jobs').'"',false)->assertSee('footer-two-tone-themes.css')->assertSee('marketplace-hero-scene')->assertSee('id="bambodia-jobs"',false);
        auth()->logout();
        $html=$this->get('/')->assertOk()->assertSee('Join Bambodia')->assertSee('Sign In')->assertSee('href="'.route('register').'"',false)->assertSee('href="'.route('login').'"',false)->assertSee('data-hc-autoplay="1"',false)->assertSee('data-hc-muted="1"',false)->assertSee('data-hc-repeat="1"',false)->assertSee('data-hc-continuous="1"',false)->assertSee('preload="none"',false)->assertSee('data-hc-engine="bambo"',false)->assertDontSee('data-configured-player="bambo"',false)->assertSee('data-hc-playlist hidden',false)->assertDontSee('class="hc-track"',false)->assertSee('data-hc-toggle',false)->assertSee('data-hc-seek',false)->assertDontSee('data-player-ad',false)->getContent();
        $this->assertLessThan(strpos($html,'data-id="229852800"'),strpos($html,'data-id="135677558"'));
        $this->assertMatchesRegularExpression('/<video\b(?![^>]*\bsrc=)(?![^>]*\bcontrols\b)[^>]*data-hc-video[^>]*>/',$html);
        $this->get($v1->previewUrl())->assertNotFound();
        $this->get(route('home.campaign.video',$v1->public_id))->assertOk()->assertHeader('Content-Type','video/mp4')->assertHeader('X-Content-Type-Options','nosniff');
        $this->withHeaders(['Range'=>'bytes=4-8'])->get(route('home.campaign.video',$v2->public_id))->assertStatus(206)->assertHeader('Content-Range','bytes 4-8/32');
        $this->flushHeaders();
        $this->actingAs($admin);$this->publish(['enabled'=>0])->assertRedirect();
        auth()->logout();
        $this->get('/')->assertOk()->assertSee('id="bambodia-advantage"',false)->assertSee('id="bambodia-join"',false)->assertDontSee('id="bambodia-campaign"',false);
        $this->get(route('home.campaign.video',$v1->public_id))->assertNotFound();
    }

    public function test_publication_is_restricted_and_validation_preserves_live_state(): void
    {
        Storage::fake('local');
        $admin=$this->user('super_admin');$seller=$this->user('freelancer');$customer=$this->user('customer');
        $v1=$this->asset($admin,'135677558');$v2=$this->asset($admin,'229852800');
        $private=$this->asset($seller,'333333333');
        $rejected=$this->asset($admin,'444444444','video/mp4','rejected');
        $image=$this->asset($admin,'555555555','image/png');
        $missing=$this->asset($admin,'666666666','video/mp4','pending',false);
        $unselected=$this->asset($admin,'777777777');
        $this->actingAs($customer)->get(route('dashboard.homepage-campaign.index'))->assertForbidden();
        $this->publish()->assertForbidden();
        $this->post(route('dashboard.homepage-campaign.reset'))->assertForbidden();
        $this->actingAs($admin)->get(route('dashboard.homepage-campaign.index'))->assertOk()->assertDontSee('333333333')->assertDontSee('444444444')->assertDontSee('555555555');
        $this->publish(['confirm'=>0])->assertSessionHasErrors('confirm');
        foreach([$private,$rejected,$image,$missing] as $bad)$this->publish(['video_ids'=>[$bad->public_id]])->assertSessionHasErrors('video_ids');
        $this->publish(['video_ids'=>[$v1->public_id,$v1->public_id]])->assertSessionHasErrors('video_ids');
        $this->publish(['video_ids'=>[]])->assertSessionHasErrors('video_ids');
        $this->publish(['player'=>'unknown'])->assertSessionHasErrors('player');
        $this->assertNull(app(HomepageCampaign::class)->live());
        $this->publish()->assertRedirect();
        $before=app(HomepageCampaign::class)->live();
        $this->publish(['video_ids'=>[$private->public_id]])->assertSessionHasErrors('video_ids');
        $this->assertSame($before,app(HomepageCampaign::class)->live());
        auth()->logout();
        foreach([$private,$rejected,$image,$missing,$unselected] as $bad)$this->get(route('home.campaign.video',$bad->public_id))->assertNotFound();
        $this->get(route('home.campaign.video',$v1->public_id))->assertOk();
        $v2->update(['review_status'=>'rejected']);
        $this->get(route('home.campaign.video',$v1->public_id))->assertNotFound();
        $this->get(route('home.campaign.video',$v2->public_id))->assertNotFound();
        $this->get('/')->assertOk()->assertSee('id="bambodia-join"',false)->assertDontSee('id="bambodia-campaign"',false);
    }

    public function test_playlist_order_text_themes_and_player_are_configurable_without_global_changes(): void
    {
        Storage::fake('local');$admin=$this->user('admin');
        $v1=$this->asset($admin,'135677558');$v2=$this->asset($admin,'229852800');
        $this->actingAs($admin);
        foreach(array_keys(HomepageCampaign::LAYOUTS) as $layout){
            $this->publish(['layout'=>$layout,'player'=>'plyr','headline'=>'<script>Custom headline</script>','description'=>'A professional campaign','guest_primary'=>'Join our marketplace','member_secondary'=>'Find opportunities','light_palette'=>'royal','dark_palette'=>'emerald','video_ids'=>[$v2->public_id,$v1->public_id],'autoplay'=>0,'muted'=>0,'continuous'=>0,'repeat'=>0])->assertRedirect();
            $html=$this->get('/')->assertOk()->assertSee('data-hc-layout="'.$layout.'"',false)->assertSee('data-hc-light="royal"',false)->assertSee('data-hc-dark="emerald"',false)->assertSee('data-configured-player="plyr"',false)->assertSee('data-hc-autoplay="0"',false)->assertSee('data-hc-muted="0"',false)->assertSee('data-hc-continuous="0"',false)->assertSee('data-hc-repeat="0"',false)->assertSee('&lt;script&gt;Custom headline&lt;/script&gt;',false)->assertDontSee('<script>Custom headline</script>',false)->assertSee('Find opportunities')->getContent();
            $this->assertLessThan(strpos($html,'data-id="135677558"'),strpos($html,'data-id="229852800"'));
        }
        $live=app(HomepageCampaign::class)->live();
        $this->post(route('dashboard.homepage-campaign.reset'))->assertRedirect();
        $this->assertSame($live,app(HomepageCampaign::class)->live());
        $this->assertSame('split',app(HomepageCampaign::class)->draft()['layout']);
        $this->assertSame('bambo',app(HomepageCampaign::class)->draft()['player']);
        $this->assertSame(['135677558','229852800'],app(HomepageCampaign::class)->draft()['video_ids']);
        $this->assertDatabaseMissing('site_settings',['key'=>VideoPlayerSettings::KEY]);
    }
}
