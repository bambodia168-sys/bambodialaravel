<?php
namespace Tests\Feature;
use App\Models\{User,MediaAsset};
use App\Support\HomeHeroBackground;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class HomeHeroBackgroundTest extends TestCase
{
    use RefreshDatabase;
    private function user(string $role): User
    {
        return User::create(['name'=>'Hero QA '.$role,'email'=>uniqid($role,true).'@example.test','password'=>'HeroQA123456!','role'=>$role]);
    }
    private function save(array $values,string $theme='light')
    {
        return $this->post(route('dashboard.hero-background.save',$theme),array_replace(app(HomeHeroBackground::class)->defaults($theme),$values,['animate'=>0]));
    }
    private function live(string $theme='light',?string $revision=null)
    {
        $hero=app(HomeHeroBackground::class);
        return $this->post(route('dashboard.hero-background.publish',$theme),['confirm'=>1,'revision'=>$revision??$hero->revision($hero->read($theme,'draft'))]);
    }
    private function asset(User $owner,string $status='pending',string $disk='local'): MediaAsset
    {
        $image=imagecreatetruecolor(800,450);imagefill($image,0,0,imagecolorallocate($image,36,90,140));
        ob_start();imagepng($image);$bytes=ob_get_clean();imagedestroy($image);
        $path='hero-test/'.uniqid().'.png';Storage::disk($disk)->put($path,$bytes);
        return MediaAsset::create(['user_id'=>$owner->id,'original_name'=>'Hero image.png','storage_path'=>$path,'storage_disk'=>$disk,'mime_type'=>'image/png','bytes'=>strlen($bytes),'width'=>800,'height'=>450,'alt_text'=>'Hero fixture','rights_basis'=>'owned','rights_holder'=>'QA','review_status'=>$status]);
    }
    public function test_defaults_draft_publish_reset_and_theme_independence(): void
    {
        $hero=app(HomeHeroBackground::class);
        $this->assertCount(8,HomeHeroBackground::PRESETS);
        $this->get('/')->assertOk()->assertSee('data-hb-preset="champagne"',false)->assertSee('data-hb-preset="royal"',false);
        $this->actingAs($this->user('admin'))->get('/dashboard/appearance')->assertOk()->assertSee('Homepage Hero Background')
            ->assertSee('data-hb-appearance-row',false)->assertSee('Light: Champagne Gold')->assertSee('Dark: Royal Blue &amp; Gold',false)
            ->assertSee('Actions for Homepage Hero Background')->assertSee('Configure hero background');
        $this->get(route('dashboard.hero-background.index'))->assertOk()->assertSee('Save Live')->assertDontSee('Save draft')
            ->assertSee('home-hero-background-admin.css')->assertSee('class="settings-form hb-fields"',false)
            ->assertSee('hb-panel-body',false);
        $this->save(['type'=>'gradient','color1'=>'#123456','color2'=>'#abcdef'])->assertRedirect();
        $revision=$hero->revision($hero->read('light','draft'));
        $this->get('/')->assertDontSee('#123456');
        $this->save(['type'=>'solid','color1'=>'#334455'])->assertRedirect();
        $this->live('light',$revision)->assertStatus(409);
        $this->live()->assertRedirect();
        $this->get('/')->assertSee('linear-gradient(#334455,#334455)',false)->assertSee('data-hb-preset="royal"',false);
        $this->assertSame('royal',$hero->read('dark','live')['preset']);
        $this->post(route('dashboard.hero-background.reset','light'))->assertRedirect();
        $this->assertSame('champagne',$hero->read('light','draft')['preset']);
        $this->assertSame('solid',$hero->read('light','live')['type']);
        $this->live()->assertRedirect();
        $this->assertSame('preset',$hero->read('light','live')['type']);
    }
    public function test_webp_snapshots_are_live_only_and_originals_stay_private(): void
    {
        Storage::fake('local');Storage::fake('r2');
        $admin=$this->user('admin');$seller=$this->user('freelancer');
        $desktop=$this->asset($admin,'pending','r2');$mobile=$this->asset($admin);
        $private=$this->asset($seller);$rejected=$this->asset($admin,'rejected');
        $this->actingAs($admin);
        $this->save(['type'=>'image','desktop_id'=>$private->id])->assertSessionHasErrors('desktop_id');
        $this->save(['type'=>'image','desktop_id'=>$rejected->id])->assertSessionHasErrors('desktop_id');
        $this->save(['type'=>'image','desktop_id'=>$desktop->id,'mobile_id'=>$mobile->id,'mobile_position'=>'top'])->assertRedirect();
        $hero=app(HomeHeroBackground::class);
        $this->assertNull($hero->imageUrl($hero->read('light','live'),'light','desktop'));
        $this->live()->assertRedirect();
        $data=$hero->read('light','live');
        $this->assertSame('image',$data['type']);$this->assertSame('top',$data['mobile_position']);
        foreach(['desktop','mobile'] as $device){
            $hash=$data[$device.'_hash'];$bytes=Storage::disk('local')->get($hero->snapshotPath($hash));
            $this->assertSame($hash,hash('sha256',$bytes));
            $this->assertSame('image/webp',getimagesizefromstring($bytes)['mime']);
            $this->assertLessThanOrEqual(300*1024,strlen($bytes));
        }
        $url=$hero->imageUrl($data,'light','desktop');
        auth()->logout();
        $this->get($url)->assertOk()->assertHeader('Content-Type','image/webp')->assertHeader('X-Content-Type-Options','nosniff');
        $this->get($desktop->previewUrl())->assertNotFound();
        $this->get($private->previewUrl())->assertNotFound();
        $this->get(str_replace('/light/','/dark/',$url))->assertNotFound();
        $this->actingAs($admin)->post(route('dashboard.hero-background.reset','light'))->assertRedirect();
        $this->live()->assertRedirect();
        auth()->logout();$this->get($url)->assertNotFound();
        $this->assertSame('pending',$desktop->fresh()->review_status);
    }
    public function test_save_live_applies_current_selection_in_one_request(): void
    {
        $hero=app(HomeHeroBackground::class);
        $this->actingAs($this->user('admin'));
        $values=array_replace($hero->defaults('light'),['intent'=>'save_live','preset'=>'jade','animate'=>1]);
        $this->post(route('dashboard.hero-background.save','light'),$values)->assertRedirect();
        $this->assertSame('jade',$hero->read('light','live')['preset']);
        $this->assertSame($hero->read('light','draft'),$hero->read('light','live'));
        $this->assertTrue($hero->read('light','live')['animate']);
        $this->assertSame('royal',$hero->read('dark','live')['preset']);
        $this->get('/')->assertOk()->assertSee('data-hb-preset="jade" data-hb-animate="1"',false)->assertSee('#a6dbc8')->assertSee('home-hero-background.css') ;
        $this->post(route('dashboard.hero-background.save','light'),array_replace($values,['type'=>'solid','color1'=>'#123456']))->assertRedirect();
        $this->assertSame('#123456',$hero->read('light','live')['color1']);
        $this->post(route('dashboard.hero-background.save','light'),array_replace($values,['type'=>'image','desktop_id'=>999999]))->assertSessionHasErrors('desktop_id');
        $this->assertSame('solid',$hero->read('light','live')['type']);
        Storage::fake('local');
        $asset=$this->asset(auth()->user());
        $image=array_replace($values,['type'=>'image','desktop_id'=>$asset->id]);
        $this->post(route('dashboard.hero-background.save','light'),$image)->assertSessionHasErrors('confirm');
        $this->assertSame('solid',$hero->read('light','live')['type']);
        $this->post(route('dashboard.hero-background.save','light'),array_replace($image,['confirm'=>1]))->assertRedirect();
        $live=$hero->read('light','live');
        $this->assertSame('image',$live['type']);
        $this->get($hero->imageUrl($live,'light','desktop'))->assertOk()->assertHeader('Content-Type','image/webp');
        $this->assertSame('royal',$hero->read('dark','live')['preset']);
    }

    public function test_optional_effects_preserve_background_and_theme_independence(): void
    {
        $hero=app(HomeHeroBackground::class);
        $admin=$this->user('admin');
        $legacy=array_replace($hero->defaults('light'),['preset'=>'aurora','animate'=>true]);
        unset($legacy['effects_enabled'],$legacy['effect_style']);
        \App\Models\SiteSetting::query()->updateOrCreate(['key'=>$hero->key('light','live')],['value'=>json_encode($legacy),'updated_by'=>$admin->id]);
        $this->assertFalse($hero->read('light','live')['effects_enabled']);
        $before=$hero->read('light','live');$dark=$hero->read('dark','live');
        $this->get('/')->assertOk()->assertDontSee('data-hb-effects-layer',false);
        $this->actingAs($admin)->get(route('dashboard.hero-background.index'))->assertOk()->assertSee('Premium decorative effects')->assertSee('Enable')->assertSee('Disable');
        foreach(array_keys(HomeHeroBackground::EFFECTS) as $style){
            $this->post(route('dashboard.hero-background.save','light'),array_replace($legacy,['intent'=>'save_live','effects_enabled'=>1,'effect_style'=>$style]))->assertRedirect();
            $live=$hero->read('light','live');
            $this->assertSame(array_replace($before,['effects_enabled'=>true,'effect_style'=>$style]),$live);
            $this->assertSame($hero->gradient($before,'light'),$hero->gradient($live,'light'));
            $this->assertSame($dark,$hero->read('dark','live'));
            $this->get('/')->assertOk()->assertSee('data-hb-effects="1" data-hb-effect-style="'.$style.'"',false)->assertSee('data-hb-effects-layer',false);
        }
        $this->post(route('dashboard.hero-background.save','light'),array_replace($legacy,['intent'=>'save_live','effects_enabled'=>0,'effect_style'=>'heritage']))->assertRedirect();
        $this->assertFalse($hero->read('light','live')['effects_enabled']);
        $this->get('/')->assertOk()->assertDontSee('data-hb-effects-layer',false);
        $this->post(route('dashboard.hero-background.save','light'),array_replace($legacy,['intent'=>'save_live','effects_enabled'=>1,'effect_style'=>'invalid']))->assertSessionHasErrors('effect_style');
        $this->assertFalse($hero->read('light','live')['effects_enabled']);
    }

    public function test_permissions_and_css_input_validation(): void
    {
        $this->actingAs($this->user('customer'))->get(route('dashboard.hero-background.index'))->assertForbidden();
        $this->save(['type'=>'solid'])->assertForbidden();
        $this->actingAs($this->user('admin'));
        $this->save(['type'=>'solid','color1'=>'#fff;url(https://example.test/x)'])->assertSessionHasErrors('color1');
        $this->save(['type'=>'image','desktop_position'=>'url(x)'])->assertSessionHasErrors('desktop_position');
        $this->save(['type'=>'preset','preset'=>'unknown'])->assertSessionHasErrors('preset');
        $this->post(route('dashboard.hero-background.publish','light'),['revision'=>str_repeat('0',64)])->assertSessionHasErrors('confirm');
    }
}
