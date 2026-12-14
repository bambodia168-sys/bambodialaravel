<?php

namespace Tests\Feature;

use App\Models\{SocialMediaPage,SocialMediaPost,User};
use App\Support\Mcp\{SocialMediaReadTools,SocialMediaToolContracts};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class McpSocialMediaPhase7ATest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $n=User::count()+1;
        return User::create(['name'=>'Phase7 '.$n,'username'=>'phase7_'.$n,'email'=>'phase7_'.$n.'@example.test','password'=>'TestPassword123!','role'=>$role,'locale'=>'en']);
    }

    public function test_ten_contracts_but_only_three_eligible_read_definitions(): void
    {
        $defs=SocialMediaToolContracts::definitions();
        $this->assertCount(10,$defs);
        $this->assertCount(10,array_unique(array_column($defs,'name')));
        $this->assertSame(SocialMediaToolContracts::READ,array_column(SocialMediaToolContracts::readDefinitions(),'name'));
        foreach($defs as $d){
            $this->assertFalse($d['inputSchema']['additionalProperties']);
            if(in_array($d['name'],SocialMediaToolContracts::WRITE,true))$this->assertFalse($d['annotations']['readOnlyHint']);
        }
    }

    public function test_owner_scoped_reads_and_no_credentials_or_provider_requests(): void
    {
        config(['social_media.enabled'=>true]);
        Http::preventStrayRequests();Http::fake();
        $a=$this->user('super_admin');$b=$this->user('super_admin');
        $page=fn($u,$provider,$id)=>SocialMediaPage::create(['connected_by'=>$u->id,'provider'=>$provider,'provider_page_id'=>$id,'name'=>'Page '.$id,'access_token'=>'fixture-secret-'.$id,'verified_at'=>now(),'expires_at'=>now()->addDays(10)]);
        $shared=$page($a,'facebook','101');$own=$page($a,'linkedin_member','102');$other=$page($b,'linkedin_member','103');
        $post=SocialMediaPost::create(['created_by'=>$a->id,'body'=>'Own draft','page_ids'=>[$shared->id,$own->id],'version'=>1,'status'=>'draft']);
        SocialMediaPost::create(['created_by'=>$b->id,'body'=>'Private other draft','page_ids'=>[$other->id],'version'=>1,'status'=>'draft']);
        $s=new SocialMediaReadTools();
        $dest=$s->call('bambodia_social_destinations_list',[],$a,true);
        $this->assertSame([$shared->id,$own->id],array_column($dest['items'],'id'));
        $list=$s->call('bambodia_social_posts_list',[],$a,true);
        $this->assertSame([$post->id],array_column($list['items'],'post_id'));
        $detail=$s->call('bambodia_social_post_get',['post_id'=>$post->id],$a,true);
        $this->assertSame('Own draft',$detail['body']);
        $json=json_encode([$dest,$list,$detail],JSON_THROW_ON_ERROR);
        foreach(['fixture-secret','provider_page_id','access_token','refresh_token','Private other draft'] as $secret)$this->assertStringNotContainsString($secret,$json);
        $this->assertDatabaseCount('social_media_posts',2);
        $this->assertDatabaseCount('social_media_publications',0);
        Http::assertNothingSent();
    }

    public function test_missing_scope_disabled_feature_wrong_role_and_write_dispatch_fail_closed(): void
    {
        $a=$this->user('super_admin');$b=$this->user('customer');$s=new SocialMediaReadTools();
        $cases=[
            [false,$a,true,'bambodia_social_posts_list',[]],
            [true,$a,false,'bambodia_social_posts_list',[]],
            [true,$b,true,'bambodia_social_posts_list',[]],
            [true,$a,true,'bambodia_social_schedule',[]],
            [true,$a,true,'bambodia_social_posts_list',['unexpected'=>1]],
        ];
        foreach($cases as [$enabled,$actor,$scope,$tool,$args]){
            config(['social_media.enabled'=>$enabled]);
            try{$s->call($tool,$args,$actor,$scope);$this->fail('Expected denial');}
            catch(ValidationException $e){$this->assertNotEmpty($e->errors());}
        }
        $this->assertDatabaseCount('social_media_publications',0);
    }
}
