<?php
namespace Tests\Feature;

use App\Models\{SocialMediaPost,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SocialMediaMediaTest extends TestCase
{
    use RefreshDatabase;
    public function test_snapshot_preview_duplicate_and_stale_media_edit(): void
    {
        config(['social_media.enabled'=>true]);
        Storage::fake('local');
        $actor=User::create(['name'=>'Media Admin','username'=>'smm_media_admin','email'=>'smm-media@example.test','password'=>'TestPassword123!','role'=>'super_admin','locale'=>'en']);
        $post=SocialMediaPost::create(['created_by'=>$actor->id,'body'=>'Photo draft','page_ids'=>[],'version'=>1,'status'=>'draft']);
        // Real PNG bytes rather than extension-only fixtures.
        $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j6yQAAAAASUVORK5CYII=');
        $this->actingAs($actor)->post(route('dashboard.social-media.media.store',$post),['version'=>1,'upload'=>UploadedFile::fake()->createWithContent('photo.png',$png)])->assertRedirect();
        $item=$post->attachments()->sole();
        $this->assertSame(hash('sha256',$png),$item->sha256);
        $this->assertSame(2,$post->fresh()->version);
        Storage::disk('local')->assertExists($item->path);
        $this->get(route('dashboard.social-media.media.preview',[$post,$item]))->assertOk()->assertHeader('Content-Type','image/png');
        $this->delete(route('dashboard.social-media.media.destroy',[$post,$item]),['version'=>1])->assertStatus(409);
        $this->post(route('dashboard.social-media.duplicate',$post))->assertRedirect();
        $copy=SocialMediaPost::whereKeyNot($post->id)->sole();
        $this->assertSame($item->path,$copy->attachments()->sole()->path);
        $this->delete(route('dashboard.social-media.media.destroy',[$post,$item]),['version'=>2])->assertRedirect();
        Storage::disk('local')->assertExists($item->path);
        $this->assertDatabaseCount('social_media_publications',0);
        $this->assertDatabaseCount('social_media_attachments',1);
        $this->get(route('dashboard.social-media.media.preview',[$post,$copy->attachments()->sole()]))->assertNotFound();
    }
}
