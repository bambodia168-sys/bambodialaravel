<?php

namespace Tests\Feature;

use App\Models\MediaAsset;
use App\Models\User;
use App\Support\Media\AvatarThumbnail;
use App\Support\Media\PreviewVariants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class HomepagePayloadOptimizationTest extends TestCase
{
    use RefreshDatabase;

    private function png(): string
    {
        if (!function_exists('imagepng') || !function_exists('imagewebp')) {
            $this->markTestSkipped('GD WebP encoder unavailable.');
        }
        $image = imagecreatetruecolor(800, 600);
        imagefilledrectangle($image, 0, 0, 799, 599, imagecolorallocate($image, 29, 125, 187));
        ob_start();
        imagepng($image, null, 0);
        $bytes = ob_get_clean();
        imagedestroy($image);
        return $bytes;
    }

    private function creator(): User
    {
        $creator = User::query()->create([
            'name' => 'Homepage performance fixture',
            'email' => 'homepage-performance@example.test',
            'password' => 'IsolatedPerformancePassword123!',
            'role' => 'freelancer',
        ]);
        $creator->creatorProfile()->create([
            'headline' => 'Independent design consultant',
            'biography' => str_repeat('Original design and storefront consultation. ', 3),
            'is_public' => true,
        ]);
        return $creator;
    }

    public function test_avatar_thumbnail_is_bounded_and_stops_serving_after_visibility_or_source_changes(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $creator = $this->creator();
        $original = $this->png();
        $path = 'profile-avatars/test-avatar.png';
        Storage::disk('public')->put($path, $original);
        $creator->userProfile()->create(['avatar_path' => $path]);

        $url = route('media.avatar-thumbnail', $creator->public_id);
        $this->get($url,['Accept'=>'image/webp'])->assertRedirect(Storage::disk('public')->url($path));
        $this->artisan('performance:prepare-avatars --limit=1')->assertSuccessful();
        $thumbnail = AvatarThumbnail::fileFor($path);
        $this->assertNotNull($thumbnail);
        $this->assertLessThan(strlen($original), filesize($thumbnail));
        $this->assertSame([256,192], array_slice(getimagesize($thumbnail), 0, 2));
        $this->assertSame($original, Storage::disk('public')->get($path));

        $this->get('/')->assertOk()->assertSee($url);
        $response = $this->get($url,['Accept'=>'image/webp'])->assertOk()->assertHeader('Content-Type','image/webp');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->get($url,['Accept'=>'image/png'])->assertRedirect(Storage::disk('public')->url($path));
        $creator->creatorProfile()->update(['is_public' => false]);
        $this->get($url)->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee($url);
        $creator->creatorProfile()->update(['is_public' => true]);
        Storage::disk('public')->delete($path);
        $this->get($url)->assertNotFound();
        $this->assertNull(AvatarThumbnail::fileFor('../private.png'));
    }

    private function media(User $owner, string $name, string $bytes): MediaAsset
    {
        $path = 'media-performance/'.$name;
        Storage::disk('local')->put($path, $bytes);
        return MediaAsset::query()->create([
            'user_id'=>$owner->id, 'original_name'=>$name, 'storage_path'=>$path,
            'storage_disk'=>'local', 'mime_type'=>'image/png', 'bytes'=>strlen($bytes),
            'width'=>800, 'height'=>600, 'alt_text'=>'Performance fixture', 'rights_basis'=>'owned', 'rights_holder'=>'Test creator',
            'review_status'=>'approved',
        ]);
    }

    public function test_preview_preparation_does_not_starve_later_assets_on_skipped_inputs(): void
    {
        Storage::fake('local');
        $creator=$this->creator();
        $this->media($creator, 'skipped.png', 'not a valid image');
        $good=$this->media($creator, 'valid.png', $this->png());

        $this->artisan('performance:prepare-previews --limit=1')->assertSuccessful();
        $this->assertNull(PreviewVariants::srcset($good));
        $this->artisan('performance:prepare-previews --limit=1')->assertSuccessful();
        $this->assertStringContainsString('320w', (string) PreviewVariants::srcset($good));
    }
}
