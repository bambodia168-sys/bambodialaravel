<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Mcp\{OperationalReviewQueueTools,OperationalReviewQueueReader};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Crypt,DB,Schema};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Minimal synthetic schema only; never run against a persistent database. */
final class OperationalReviewQueueReaderTest extends TestCase
{
    private User $actor;
    private OperationalReviewQueueTools $tools;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertTrue(app()->environment('testing'));
        self::assertSame('sqlite',config('database.default'));
        self::assertSame(':memory:',config('database.connections.sqlite.database'));
        self::assertSame('sqlite',DB::connection()->getDriverName());
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        config(['app.key'=>'base64:'.base64_encode(random_bytes(32)),'mcp_operational_read.enabled'=>false]);
        app()->forgetInstance('encrypter');Crypt::clearResolvedInstance('encrypter');
        Schema::create('users',function(Blueprint $t){$t->id();$t->string('role');$t->string('account_status');});
        foreach(['marketplace_listings','marketplace_jobs','media_assets','creator_applications'] as $table){
            Schema::create($table,function(Blueprint $t)use($table){
                $t->id();$t->timestamps();
                if($table!=='creator_applications')$t->string('public_id');
                if($table==='media_assets'){
                    $t->string('review_status');$t->string('original_name');$t->string('mime_type');
                    $t->unsignedInteger('bytes');$t->unsignedInteger('width')->nullable();$t->unsignedInteger('height')->nullable();
                    $t->text('alt_text')->nullable();$t->string('rights_basis')->nullable();$t->string('storage_path')->nullable();
                }elseif($table==='creator_applications'){
                    $t->string('status');$t->string('specialization');$t->text('experience');$t->string('portfolio_url')->nullable();
                }else{
                    $t->string('status');$t->string('title');$t->text('description');
                    if($table==='marketplace_listings')$t->string('type');
                }
            });
        }
        DB::table('users')->insert([['id'=>1,'role'=>'super_admin','account_status'=>'active'],['id'=>2,'role'=>'super_admin','account_status'=>'active'],['id'=>3,'role'=>'customer','account_status'=>'active']]);
        $this->actor=User::query()->findOrFail(1);
        $this->tools=new OperationalReviewQueueTools(new OperationalReviewQueueReader);
    }

    private function enable(): void {config(['mcp_operational_read.enabled'=>true]);}
    private function read(string $name,array $args,?User $actor=null,bool $scope=true): array
    {return $this->tools->call('bambodia_review_queue_'.$name,$args,$actor??$this->actor,$scope);}
    private function denied(callable $call): void
    {
        try{$call();self::fail('Expected controlled validation rejection');}
        catch(ValidationException $e){self::assertNotEmpty($e->errors());}
    }
    public function test_gate_scope_role_and_schema(): void
    {
        self::assertSame([],OperationalReviewQueueTools::definitions($this->actor,true));
        $this->denied(fn()=>$this->read('list',['kind'=>'media']));
        $this->enable();
        self::assertSame([],OperationalReviewQueueTools::definitions($this->actor,false));
        self::assertSame([],OperationalReviewQueueTools::definitions(User::findOrFail(3),true));
        $definitions=OperationalReviewQueueTools::definitions($this->actor,true);
        self::assertSame(OperationalReviewQueueTools::READ,array_column($definitions,'name'));
        foreach($definitions as $d){self::assertTrue($d['annotations']['readOnlyHint']);self::assertFalse($d['inputSchema']['additionalProperties']);}
        $this->denied(fn()=>$this->read('list',['kind'=>'media'],scope:false));
        foreach([['kind'=>'media','page'=>'1'],['kind'=>'media','per_page'=>null],['kind'=>'media','page'=>1001],['kind'=>'media','approve'=>true],['kind'=>'creator_application','search'=>'x']] as $args)
            $this->denied(fn()=>$this->read('list',$args));
        DB::table('users')->where('id',1)->update(['account_status'=>'suspended']);
        $this->denied(fn()=>$this->read('list',['kind'=>'media']));
    }

    public function test_seven_kinds_and_no_mutation(): void
    {
        $this->enable();
        foreach(['product','project','service','freelance'] as $kind){
            DB::table('marketplace_listings')->insert(['type'=>$kind,'public_id'=>'123456789','status'=>'pending','title'=>$kind,'description'=>'<p>Safe description</p>']);
        }
        DB::table('marketplace_jobs')->insert(['public_id'=>'123456789','status'=>'in_review','title'=>'Job','description'=>'Job']);
        DB::table('media_assets')->insert(['public_id'=>'123456789','review_status'=>'pending','original_name'=>'photo.png','mime_type'=>'image/png','bytes'=>123,'storage_path'=>'PRIVATE_STORAGE_SENTINEL','alt_text'=>'A photo','rights_basis'=>'owned']);
        DB::table('creator_applications')->insert(['status'=>'pending','specialization'=>'Design','experience'=>'Experience','portfolio_url'=>'https://private.example']);
        $tables=['marketplace_listings','marketplace_jobs','media_assets','creator_applications'];
        $snapshot=fn()=>array_map(fn($t)=>DB::table($t)->orderBy('id')->get()->toJson(),$tables);
        $before=$snapshot();
        foreach(OperationalReviewQueueReader::KINDS as $kind){
            $list=$this->read('list',['kind'=>$kind]);
            self::assertCount(1,$list['items']);
            $detail=$this->read('get',['kind'=>$kind,'reference'=>$list['items'][0]['reference']]);
            self::assertSame($kind,$detail['kind']);self::assertTrue($detail['validation']['pending_review']);
            self::assertStringNotContainsString('PRIVATE_STORAGE_SENTINEL',json_encode($detail));
            self::assertStringNotContainsString('private.example',json_encode($detail));
        }
        self::assertSame($before,$snapshot());
    }

    public function test_literal_search_pagination_stale_and_sensitive_projection(): void
    {
        $this->enable();
        for($i=0;$i<12;$i++)DB::table('marketplace_listings')->insert(['type'=>'product','public_id'=>(string)(200000000+$i),'status'=>'pending','title'=>$i===0?'100% literal':'100 other','description'=>'<p>password: secret-value</p>']);
        DB::table('marketplace_listings')->insert(['type'=>'product','public_id'=>'299999999','status'=>'published','title'=>'100% literal','description'=>'Published']);
        $first=$this->read('list',['kind'=>'product']);self::assertCount(10,$first['items']);self::assertTrue($first['has_more']);
        $second=$this->read('list',['kind'=>'product','page'=>2]);self::assertCount(2,$second['items']);self::assertFalse($second['has_more']);
        $filtered=$this->read('list',['kind'=>'product','search'=>'%']);self::assertCount(1,$filtered['items']);
        $detail=$this->read('get',['kind'=>'product','reference'=>'200000000']);
        self::assertTrue($detail['description_excerpt']['withheld']);self::assertStringNotContainsString('secret-value',json_encode($detail));
        $this->denied(fn()=>$this->read('get',['kind'=>'job','reference'=>'200000000']));
        $this->denied(fn()=>$this->read('get',['kind'=>'product','reference'=>'299999999']));
    }

    public function test_creator_reference_is_actor_bound_tamper_safe_and_expiring(): void
    {
        $this->enable();
        DB::table('creator_applications')->insert(['status'=>'pending','specialization'=>'Design','experience'=>'Example']);
        $ref=$this->read('list',['kind'=>'creator_application'])['items'][0]['reference'];
        $this->denied(fn()=>$this->read('get',['kind'=>'creator_application','reference'=>$ref],User::findOrFail(2)));
        $this->denied(fn()=>$this->read('get',['kind'=>'creator_application','reference'=>'1']));
        $this->denied(fn()=>$this->read('get',['kind'=>'creator_application','reference'=>'!'.$ref]));
        $this->denied(fn()=>$this->read('get',['kind'=>'creator_application','reference'=>$ref."\n"]));
        $this->denied(fn()=>$this->read('get',['kind'=>'creator_application','reference'=>' '. $ref]));
        $this->denied(fn()=>$this->read('get',['kind'=>'creator_application','reference'=>$ref.'=']));
        // A canonically encoded envelope with a changed MAC must still fail
        // Laravel authentication; canonical encoding is not authentication.
        $envelope=json_decode(base64_decode($ref,true),true,16,JSON_THROW_ON_ERROR);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D',$envelope['mac']);
        $envelope['mac'][0]=$envelope['mac'][0]==='0'?'1':'0';
        $modified=base64_encode(json_encode($envelope,JSON_THROW_ON_ERROR));
        $this->denied(fn()=>$this->read('get',['kind'=>'creator_application','reference'=>$modified]));
        self::assertSame('creator_application',$this->read('get',['kind'=>'creator_application','reference'=>$ref])['kind']);
        $this->travel(16)->minutes();
        try{$this->denied(fn()=>$this->read('get',['kind'=>'creator_application','reference'=>$ref]));}
        finally{$this->travelBack();}
    }
}
