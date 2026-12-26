<?php

namespace Tests\Feature;

use App\Models\ContractMilestone;
use App\Models\CreatorBadge;
use App\Models\CreatorBadgeGrant;
use App\Models\FreelanceContract;
use App\Models\FeatureFlag;
use App\Models\JobProposal;
use App\Models\MarketplaceJob;
use App\Models\SiteBrandAsset;
use App\Models\SiteLanguage;
use App\Models\SiteSeoPage;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\CreatorBadgeAwards;
use App\Support\RequestReadMemo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PublicPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private function queryCount(Collection $queries,string $table): int
    {
        return $queries->filter(fn ($query) =>
            preg_match('/\bfrom\s+["`]?'.preg_quote($table,'/').'["`]?\b/i',$query['query']))->count();
    }

    private function logged(callable $callback): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $result=$callback();
            return [$result,collect(DB::getQueryLog())];
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_public_pages_use_bounded_configuration_queries_and_keep_metadata(): void
    {
        SiteLanguage::query()->updateOrCreate(['code'=>'km'],['name'=>'Khmer','is_enabled'=>true]);
        foreach (['/','/search?type=service','/creators','/login'] as $route) {
            [$response,$queries]=$this->logged(fn () => $this->get($route)->assertOk());
            $this->assertLessThanOrEqual(3,$this->queryCount($queries,'site_settings'),$route.' site settings queries');
            $this->assertLessThanOrEqual(2,$this->queryCount($queries,'site_brand_assets'),$route.' branding queries');
            $this->assertLessThanOrEqual(1,$this->queryCount($queries,'site_languages'),$route.' language queries');
            $this->assertLessThanOrEqual(1,$this->queryCount($queries,'site_seo_pages'),$route.' page SEO queries');
            if ($route==='/') {
                $this->assertLessThanOrEqual(2,$this->queryCount($queries,'site_settings'));
                $this->assertLessThanOrEqual(1,$this->queryCount($queries,'site_brand_assets'));
                $this->assertLessThanOrEqual(2,$this->queryCount($queries,'feature_flags'));
                $response->assertSee('class="brand-logo-light"',false);
                $response->assertSee('loading="lazy" decoding="async"',false);
            }
            $response->assertSee('Bambodia');
            if ($route==='/login') $response->assertSee('noindex,nofollow');
            else $response->assertSee('index,follow');
        }
    }

    public function test_footer_and_navigation_reflect_current_discovery_flag_on_each_request(): void
    {
        $flag = FeatureFlag::query()->updateOrCreate(['key'=>'marketplace_search'], ['enabled'=>true]);
        foreach ([true, false, true] as $enabled) {
            $flag->update(['enabled'=>$enabled]);
            $response = $this->get('/')->assertOk();
            $html = $response->getContent();
            $this->assertSame(1, preg_match('/<footer class="site-footer">(.*?)<\/footer>/s', $html, $matches));
            foreach (['product','project','freelance','service'] as $type) {
                if ($enabled) $this->assertStringContainsString('/search?type='.$type, $matches[1]);
                else $this->assertStringNotContainsString('/search?type='.$type, $matches[1]);
            }
            $this->assertStringContainsString('/jobs', $matches[1]);
            if ($enabled) $response->assertSee('data-public-category-menu',false);
            else $response->assertDontSee('data-public-category-menu',false);
        }
    }

    public function test_configuration_and_seo_edits_are_visible_on_next_request(): void
    {
        $this->get('/')->assertOk()->assertDontSee('New live marketplace headline');
        SiteSetting::query()->updateOrCreate(['key'=>'appearance.hero_title_en'],['value'=>'New live marketplace headline']);
        SiteBrandAsset::query()->updateOrCreate(['slot'=>'logo_light'],[
            'storage_path'=>'brand/optimized-test-logo.png','mime_type'=>'image/png','bytes'=>68,
        ]);
        SiteLanguage::query()->updateOrCreate(['code'=>'km'],['name'=>'Khmer','is_enabled'=>true]);
        $page=SiteSeoPage::query()->updateOrCreate(['path'=>'/search?type=service','locale'=>'en'],[
            'title'=>'Fresh SEO title','description'=>'Fresh marketplace description','is_active'=>true,'is_indexable'=>true,
        ]);
        $this->get('/')->assertOk()->assertSee('New live marketplace headline')->assertSee('optimized-test-logo.png')
            ->assertSee('hreflang="km"',false);
        $this->get('/search?type=service')->assertOk()->assertSee('<title>Fresh SEO title</title>',false);
        $page->update(['is_indexable'=>false]);
        SiteLanguage::query()->whereKey('km')->update(['is_enabled'=>false]);
        SiteBrandAsset::query()->whereKey('logo_light')->delete();
        SiteSetting::query()->whereKey('appearance.hero_title_en')->update(['value'=>'Updated homepage']);
        $this->assertSame('Updated homepage',SiteSetting::setting('appearance.hero_title_en'));
        $this->get('/')->assertOk()->assertSee('Updated homepage')->assertDontSee('optimized-test-logo.png')
            ->assertDontSee('hreflang="km"',false);
        $this->get('/search?type=service')->assertOk()->assertSee('noindex,nofollow');
        $this->get('/km')->assertNotFound();
        $this->get('/')->assertOk()->assertSee('Updated homepage');
    }

    public function test_request_memo_does_not_cache_writes_or_leak_after_scope(): void
    {
        $original=app('request');
        $read=Request::create('/','GET');
        $post=Request::create('/','POST');
        $loads=0;
        $loader=static function () use (&$loads): int { return ++$loads; };
        try {
            app()->instance('request',$read);
            RequestReadMemo::begin($read);
            $this->assertSame(1,RequestReadMemo::remember('demo',$loader));
            $this->assertSame(1,RequestReadMemo::remember('demo',$loader));
            RequestReadMemo::end($read);
            $this->assertSame(2,RequestReadMemo::remember('demo',$loader));
            app()->instance('request',$post);
            RequestReadMemo::begin($post);
            $this->assertSame(3,RequestReadMemo::remember('demo',$loader));
            $this->assertSame(4,RequestReadMemo::remember('demo',$loader));
        } finally {
            RequestReadMemo::end($read);
            RequestReadMemo::end($post);
            app()->instance('request',$original);
        }
    }

    private function account(string $role='freelancer',?string $email=null): User
    {
        return User::query()->create(['name'=>'Performance '.$role,'email'=>$email??uniqid('performance-',true).'@example.test',
            'password'=>'IsolatedTestStrongPassword123!','role'=>$role]);
    }

    private function completed(User $creator,User $client,?string $acceptedAt,string $status='completed'): void
    {
        $job=MarketplaceJob::query()->create(['client_id'=>$client->id,'title'=>'Isolated performance fixture','description'=>'Isolated job fixture',
            'category'=>'development','budget'=>'100','status'=>'published']);
        $proposal=JobProposal::query()->create(['marketplace_job_id'=>$job->id,'freelancer_id'=>$creator->id,
            'cover_message'=>'Isolated proposal fixture','proposed_budget'=>'100','status'=>'shortlisted']);
        $contract=FreelanceContract::query()->create(['job_proposal_id'=>$proposal->id,'client_id'=>$client->id,'freelancer_id'=>$creator->id,
            'title'=>'Isolated completed contract','scope'=>'Performance fixture','terms'=>'Fixture terms','currency'=>'USD',
            'agreed_budget'=>'100','terms_sha256'=>str_repeat('a',64),'status'=>$status]);
        ContractMilestone::query()->create(['freelance_contract_id'=>$contract->id,'sequence'=>1,
            'title'=>'Isolated delivery','description'=>'Fixture','amount'=>'100','due_on'=>'2026-05-02',
            'status'=>$acceptedAt?'accepted':'pending','accepted_at'=>$acceptedAt]);
    }

    public function test_batched_awards_match_individual_awards_with_far_fewer_queries(): void
    {
        $onTime=$this->account();
        $late=$this->account();
        $unaccepted=$this->account();
        $new=$this->account();
        $customer=$this->account('customer');
        $owner=$this->account('super_admin',CreatorBadgeAwards::OWNER_EMAIL);
        $client=$this->account('customer');
        foreach (['rising-talent'=>['min_completed'=>1,'max_completed'=>5,'max_account_age_days'=>365],
            'repeat-clients'=>['min_repeat_contracts'=>2],'on-time-delivery'=>['min_completed'=>3,'min_milestones'=>3]] as $slug=>$rules) {
            CreatorBadge::query()->where('slug',$slug)->update(['auto_rules'=>json_encode($rules),'enabled'=>true,'grant_mode'=>'auto']);
        }
        foreach (range(1,3) as $index) {
            $this->completed($onTime,$client,'2026-05-02 20:00:00');
            $this->completed($late,$client,$index===1?'2026-05-03 00:00:00':'2026-05-01 00:00:00');
            $this->completed($unaccepted,$client,$index===1?null:'2026-05-02 00:00:00');
        }
        // Non-completed contracts do not alter the automatic badges.
        $this->completed($new,$client,'2026-05-01 00:00:00','active');
        $manual=CreatorBadge::query()->where('slug','skill-certified')->firstOrFail();
        CreatorBadgeGrant::query()->create(['user_id'=>$customer->id,'creator_badge_id'=>$manual->id,'source'=>'manual','evidence_note'=>'Test fixture']);
        $creators=collect([$onTime,$late,$unaccepted,$new,$customer,$owner]);
        $catalog=CreatorBadge::query()->where('enabled',true)->orderBy('sort_order')->get();
        [$baseline,$before]=$this->logged(fn () => $creators->mapWithKeys(fn (User $c)=>[$c->id=>CreatorBadgeAwards::earned($c,$catalog)->pluck('slug')->all()]));
        [$batch,$after]=$this->logged(fn () => CreatorBadgeAwards::earnedForCreators($creators,$catalog)->map(fn ($badges)=>$badges->pluck('slug')->all()));
        $this->assertSame($baseline->all(),$batch->all());
        $this->assertContains('on-time-delivery',$batch[$onTime->id]);
        $this->assertContains('repeat-clients',$batch[$onTime->id]);
        $this->assertNotContains('on-time-delivery',$batch[$late->id]);
        $this->assertNotContains('on-time-delivery',$batch[$unaccepted->id]);
        $this->assertNotContains('rising-talent',$batch[$new->id]);
        $this->assertSame(['skill-certified'],$batch[$customer->id]);
        $this->assertCount($catalog->count(),$batch[$owner->id]);
        $this->assertLessThan($before->count(),$after->count());
        $this->assertLessThanOrEqual(4,$after->count());
        CreatorBadgeGrant::query()->where('user_id',$customer->id)->delete();
        $this->assertFalse(CreatorBadgeAwards::earnedForCreators($creators,$catalog)->get($customer->id)->contains('slug','skill-certified'));
    }
}
