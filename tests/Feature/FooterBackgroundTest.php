<?php
namespace Tests\Feature;
use App\Models\{User,MediaAsset,SiteSetting};
use App\Support\{FooterBackground,HomeHeroBackground};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
final class FooterBackgroundTest extends TestCase
{
    use RefreshDatabase;
    private function user(string $role): User {
        return User::create(['name'=>'Footer QA','email'=>uniqid($role,true).'@example.test','password'=>'FooterQA123456!','role'=>$role]);
    }
    private function save(array $values,string $theme='light'){
        return $this->post(route('dashboard.footer-background.save',$theme),array_replace(app(FooterBackground::class)->defaults($theme),$values));
    }
    private function asset(User $owner,string $status='pending',string $disk='local'): MediaAsset {
        $image=imagecreatetruecolor(800,450);imagefill($image,0,0,imagecolorallocate($image,36,90,140));
        ob_start();imagepng($image);$bytes=ob_get_clean();imagedestroy($image);
        $path='footer-test/'.uniqid().'.png';Storage::disk($disk)->put($path,$bytes);
        return MediaAsset::create(['user_id'=>$owner->id,'original_name'=>'Footer image.png','storage_path'=>$path,'storage_disk'=>$disk,'mime_type'=>'image/png','bytes'=>strlen($bytes),'width'=>800,'height'=>450,'alt_text'=>'Footer fixture','rights_basis'=>'owned','rights_holder'=>'QA','review_status'=>$status]);
    }
    public function test_legacy_and_recommended_defaults_are_independent(): void {
        $footer=app(FooterBackground::class);$hero=app(HomeHeroBackground::class);
        $heroBefore=$hero->read('light','live');
        $this->assertCount(6,FooterBackground::PRESETS);
        $this->assertNull($footer->live('light'));$this->assertNull($footer->live('dark'));
        $this->get('/')->assertOk()->assertDontSee('class="fb-public',false)->assertSee('footer-two-tone-themes.css')->assertSee('footer-bottom-band');
        $this->actingAs($this->user('admin'))->get('/dashboard/appearance')->assertOk()->assertSee('data-fb-appearance-row',false)->assertSee('Light: Existing footer')->assertSee('Configure footer background')->assertSee('data-hb-appearance-row',false);
        $this->get(route('dashboard.footer-background.index'))->assertOk()->assertSee('Save Live')->assertSee('Royal Blue &amp; Gold',false)->assertSee('Restore defaults');
        $this->get(route('dashboard.footer-background.index',['theme'=>'dark']))->assertOk()->assertSee('Deep Midnight &amp; Gold',false);
        $this->assertSame(0,SiteSetting::query()->where('key','like','appearance.footer_background.%')->count());
        $this->save(['preset'=>'royal'])->assertRedirect();
        $this->assertSame('royal',$footer->live('light')['preset']);$this->assertNull($footer->live('dark'));
        $this->get('/')->assertOk()->assertSee('class="fb-public fb-surface fb-light"',false)->assertDontSee('class="fb-public fb-surface fb-dark"',false);
        $this->save(['preset'=>'pearl'],'dark')->assertRedirect();
        $this->assertSame('royal',$footer->live('light')['preset']);$this->assertSame('pearl',$footer->live('dark')['preset']);
        $this->assertSame($heroBefore,$hero->read('light','live'));
        $this->assertFalse($footer->live('light')['animate']);
        $this->post(route('dashboard.footer-background.reset','dark'))->assertRedirect();
        $this->assertSame('royal',$footer->read('dark','draft')['preset']);$this->assertSame('pearl',$footer->live('dark')['preset']);
        $this->save([],'dark')->assertRedirect();$this->assertSame('royal',$footer->live('dark')['preset']);
    }
    public function test_all_presets_custom_colors_and_effects(): void {
        $footer=app(FooterBackground::class);$this->actingAs($this->user('admin'));
        foreach(array_keys(FooterBackground::PRESETS) as $preset){
            $this->save(['preset'=>$preset])->assertRedirect();$this->assertSame($preset,$footer->live('light')['preset']);
        }
        $this->save(['type'=>'gradient','color1'=>'#123456','color2'=>'#abcdef','angle'=>45])->assertRedirect();
        $this->get('/')->assertOk()->assertSee('linear-gradient(45deg,#123456,#abcdef)',false);
        $this->save(['type'=>'solid','color1'=>'#334455'])->assertRedirect();
        $prior=$footer->live('light');$this->assertSame('light',$footer->tone($prior,'light'));
        foreach(array_keys(FooterBackground::EFFECTS) as $effect){
            $this->save(['type'=>'solid','color1'=>'#334455','effects_enabled'=>1,'effect_style'=>$effect,'animate'=>1])->assertRedirect();
            $this->assertSame($footer->gradient($prior,'light'),$footer->gradient($footer->live('light'),'light'));
            $this->get('/')->assertOk()->assertSee('data-fb-effect-style="'.$effect.'"',false)->assertSee('data-fb-effects-layer',false);
        }
        $this->save(['type'=>'solid','color1'=>'#334455','effects_enabled'=>0])->assertRedirect();
        $this->get('/')->assertOk()->assertDontSee('data-fb-effects-layer',false);
        $this->assertNull($footer->live('dark'));
        $this->assertSame('dark',$footer->tone(array_replace($prior,['color1'=>'#ffffff']),'light'));
    }
    public function test_webp_publishing_is_private_and_theme_bound(): void {
        Storage::fake('local');Storage::fake('r2');
        $admin=$this->user('admin');$seller=$this->user('freelancer');
        $desktop=$this->asset($admin,'pending','r2');$mobile=$this->asset($admin);$private=$this->asset($seller);$rejected=$this->asset($admin,'rejected');
        $this->actingAs($admin);
        foreach([$private,$rejected] as $asset)$this->save(['type'=>'image','desktop_id'=>$asset->id,'confirm'=>1])->assertSessionHasErrors('desktop_id');
        $this->save(['type'=>'image','desktop_id'=>$desktop->id])->assertSessionHasErrors('confirm');
        $footer=app(FooterBackground::class);$this->assertNull($footer->live('light'));
        $this->save(['type'=>'image','desktop_id'=>$desktop->id,'mobile_id'=>$mobile->id,'mobile_position'=>'top','confirm'=>1])->assertRedirect();
        $live=$footer->live('light');$this->assertSame('image',$live['type']);$this->assertSame('top',$live['mobile_position']);
        foreach(['desktop','mobile'] as $device){
            $hash=$live[$device.'_hash'];$bytes=Storage::disk('local')->get($footer->snapshotPath($hash));
            $this->assertSame($hash,hash('sha256',$bytes));$this->assertSame('image/webp',getimagesizefromstring($bytes)['mime']);$this->assertLessThanOrEqual(300*1024,strlen($bytes));
        }
        $url=$footer->imageUrl($live,'light','desktop');auth()->logout();
        $this->get($url)->assertOk()->assertHeader('Content-Type','image/webp')->assertHeader('X-Content-Type-Options','nosniff');
        $this->get($desktop->previewUrl())->assertNotFound();$this->get(str_replace('/light/','/dark/',$url))->assertNotFound();
        $this->get(str_replace('/footer-background/','/hero-background/',$url))->assertNotFound();
        $this->actingAs($admin);$this->save([])->assertRedirect();auth()->logout();$this->get($url)->assertNotFound();
        $this->assertSame('pending',$desktop->fresh()->review_status);
    }
    public function test_permissions_and_validation(): void {
        $this->actingAs($this->user('customer'))->get(route('dashboard.footer-background.index'))->assertForbidden();
        $this->save([])->assertForbidden();
        $this->actingAs($this->user('admin'));
        $this->save(['color1'=>'#fff;url(x)'])->assertSessionHasErrors('color1');
        $this->save(['effect_style'=>'unknown'])->assertSessionHasErrors('effect_style');
        $this->save(['desktop_position'=>'url(x)'])->assertSessionHasErrors('desktop_position');
        $this->assertNull(app(FooterBackground::class)->live('light'));
    }
}
