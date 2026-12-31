<?php

namespace Tests\Feature;

use App\Models\MarketplaceListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class HongguaServerTrialTest extends TestCase
{
    use RefreshDatabase;

    public function test_server_trial_is_fixed_to_device_and_fails_closed(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $url = '/api/v1/honggua/trial';
        $id = '210372609';
        $device = str_repeat('a', 64);
        $data = ['product_id'=>$id, 'device'=>$device];
        $this->postJson($url, $data)->assertStatus(503);
        $pair = sodium_crypto_sign_keypair();
        $public = sodium_crypto_sign_publickey($pair);
        $pepper = random_bytes(32);
        config(['honggua.enabled'=>true, 'honggua.sign_secret'=>base64_encode(sodium_crypto_sign_secretkey($pair)),
            'honggua.device_pepper'=>base64_encode($pepper)]);
        $owner = User::query()->create(['name'=>'Isolated trial seller','email'=>'honggua-trial@example.test',
            'password'=>'isolated-test-only','role'=>'freelancer']);
        $product = new MarketplaceListing(['user_id'=>$owner->id,'type'=>'product','title'=>'Honggua Movie Manager',
            'description'=>'Disposable trial fixture','regular_price'=>'25.00','currency'=>'USD','status'=>'draft']);
        $product->forceFill(['public_id'=>(int)$id])->save();
        $this->postJson($url, $data)->assertNotFound();
        $product->update(['status'=>'published']);
        $this->postJson($url, array_replace($data,['product_id'=>'210372608']))->assertNotFound();
        $this->postJson($url, array_replace($data,['device'=>'invalid']))->assertUnprocessable();
        $this->postJson($url, $data+['started_at_ms'=>0])->assertUnprocessable();
        $this->assertDatabaseCount('honggua_trials',0);
        $now = now()->startOfSecond();
        $this->travelTo($now);
        $start = $now->getTimestampMs();
        $check = function (string $token, string $fingerprint, int $issued, int $original) use ($public, $id): array {
            [$p,$s] = explode('.', $token);
            $decode = static fn (string $v): string => base64_decode(strtr($v,'-_','+/'),true);
            $payload = $decode($p);
            $this->assertTrue(sodium_crypto_sign_verify_detached($decode($s), $payload, $public));
            $g = json_decode($payload,true,512,JSON_THROW_ON_ERROR);
            $this->assertSame(['v'=>1,'productId'=>$id,'device'=>$fingerprint,'issuedAt'=>$issued,
                'trialStartedAt'=>$original,'trialEndsAt'=>$original+604800000,
                'leaseUntil'=>min($original+604800000,$issued+86400000)],$g);
            return $g;
        };
        $first = $this->postJson($url,$data)->assertOk()->assertHeader('Cache-Control','max-age=0, no-store, private')->json('grant');
        $check($first,$device,$start,$start);
        $this->assertDatabaseHas('honggua_trials',['product_id'=>$id,'device_digest'=>hash_hmac('sha256',$id.':'.$device,$pepper),'started_at_ms'=>$start]);
        $this->assertDatabaseMissing('honggua_trials',['device_digest'=>$device]);
        $this->travelTo($now->copy()->addDays(6));
        $renewal = $this->postJson($url,$data)->assertOk()->json('grant');
        $check($renewal,$device,$start+6*86400000,$start);
        $this->assertDatabaseCount('honggua_trials',1);
        $this->travelTo($now->copy()->addDays(8));
        $expired = $this->postJson($url,$data)->assertOk()->json('grant');
        $g=$check($expired,$device,$start+8*86400000,$start);
        $this->assertLessThan($g['issuedAt'],$g['leaseUntil']);
        $other = str_repeat('b',64);
        $check($this->postJson($url,['product_id'=>$id,'device'=>$other])->assertOk()->json('grant'),$other,$start+8*86400000,$start+8*86400000);
        $this->assertDatabaseCount('honggua_trials',2);
        $product->update(['status'=>'draft']);
        $this->postJson($url,$data)->assertNotFound();
        $this->travelBack();
        $this->assertDatabaseCount('product_licenses',0);
        $this->assertDatabaseCount('marketplace_orders',0);
        // CI evidence contains only an ephemeral public verification key and three fixture grants.
        if ($file = getenv('HGM_TRIAL_REPORT')) {
            file_put_contents($file,json_encode(['schema'=>1,'productId'=>$id,'device'=>$device,'start'=>$start,
                'publicKey'=>base64_encode($public),'first'=>$first,'renewal'=>$renewal,'expired'=>$expired],
                JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)."\n");
        }
    }
}
