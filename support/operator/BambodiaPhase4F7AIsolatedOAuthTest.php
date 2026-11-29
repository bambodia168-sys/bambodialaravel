<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\CommercePaymentMethod;
use App\Models\FreelanceContract;
use App\Models\JobProposal;
use App\Models\MarketplaceJob;
use App\Models\MarketplaceOrder;
use App\Models\LicenseDefinition;
use App\Models\ProductEntitlement;
use App\Models\ProductFileVersion;
use App\Models\ProductLicense;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use App\Models\ContentEntry;
use App\Models\MarketplaceListing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

final class BambodiaPhase4F7AIsolatedOAuthTest extends TestCase
{
    use RefreshDatabase { refreshDatabase as private refreshFixtureDatabase; }

    public function refreshDatabase(): void
    {
        if (getenv('QA_PHASE4F7A_ISOLATED')!=='1' || !app()->environment('testing') || config('database.connections.mysql.url'))
            throw new \RuntimeException('Refuse migrations outside isolated OAuth runtime.');
        if (getenv('QA_PHASE4F7A_DB')==='mysql') {
            $socket=(string)config('database.connections.mysql.unix_socket');
            if (config('database.default')!=='mysql' || config('database.connections.mysql.database')!=='bambodia_invoice_oauthqa'
                || !preg_match('#^/var/tmp/bambodia-phase4f7a-runtime\.[A-Za-z0-9]+/mysql/mysql\.sock$#D',$socket)
                || $socket!==getenv('DB_SOCKET') || DB::selectOne('SELECT DATABASE() AS db')->db!=='bambodia_invoice_oauthqa')
                throw new \RuntimeException('Unexpected MySQL fixture identity.');
        } elseif (config('database.default')!=='sqlite' || config('database.connections.sqlite.database')!==':memory:')
            throw new \RuntimeException('Unexpected SQLite fixture identity.');
        $this->refreshFixtureDatabase();
    }

    private array $issuedIdentities = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        config(['commerce.enabled'=>true,'mail.default'=>'array']);
        $this->assertSame('1',getenv('QA_PHASE4F7A_ISOLATED'));
        if (getenv('QA_PHASE4F7A_DB')==='mysql') {
            $this->assertSame('mysql',config('database.default'));
            $this->assertSame('bambodia_invoice_oauthqa',config('database.connections.mysql.database'));
            $this->assertSame(getenv('DB_SOCKET'),config('database.connections.mysql.unix_socket'));
            $this->assertStringStartsWith('/var/tmp/bambodia-phase4f7a-runtime.',(string)getenv('DB_SOCKET'));
            $this->assertSame('bambodia_invoice_oauthqa',DB::selectOne('SELECT DATABASE() AS name')->name);
        } else {
            $this->assertSame('sqlite',config('database.default'));
            $this->assertSame(':memory:',config('database.connections.sqlite.database'));
        }
        config(['invoices.enabled'=>false,'invoices.draft_writes_enabled'=>false]);
        \Illuminate\Support\Facades\Mail::fake();
        \Illuminate\Support\Facades\Queue::fake();
        $this->assertSame('testing', app()->environment());
        config()->set('app.url', 'https://bambodia.com');
        config()->set('mcp.production_enabled', true);
        config()->set('mcp.production_writes_enabled', true);
        // The fake ChatGPT callback must be allowlisted explicitly in QA;
        // production defaults to NO eligible redirect URIs.
        config()->set('mcp.exact_redirect_uris', [
            'https://chatgpt.com/connector/oauth/qa-callback',
        ]);
    }

    private function user(string $role = 'super_admin'): User
    {
        return User::query()->create([
            'name' => 'OAuth Acceptance',
            'username' => 'qa_'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(12)),
            'email' => uniqid('oauth-', true).'@example.test',
            'password' => 'TestPassword123!',
            'role' => $role,
            'account_status' => 'active',
        ]);
    }

    private function rpc(string $method, array $params = []): array
    {
        return ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params];
    }

    /**
     * Issue a real Passport JWT via restricted client registration, explicit
     * consent and RFC 7636 S256 exchange. No synthetic Passport::actingAs()
     * bypass is used for actual MCP authentication checks.
     */
    private function authorizedBearer(User $actor, string $scope): string
    {
        $this->flushHeaders();
        // Feature tests reuse one application/router across simulated HTTP requests.
        // A cached Passport consent controller may hold a previous SessionGuard.
        // Reset the test browser session and cached controller objects before a
        // new authorization flow; no middleware is disabled or replaced.
        $this->app['session']->driver()->flush();
        \Illuminate\Support\Facades\Auth::forgetGuards();
        \Illuminate\Support\Facades\Auth::shouldUse('web');
        foreach ($this->app['router']->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'oauth/')) $route->flushController();
        }
        $callback = 'https://chatgpt.com/connector/oauth/qa-callback';
        $registered = $this->postJson('/oauth/register', [
            'client_name' => 'Bambodia Security Acceptance',
            'redirect_uris' => [$callback],
        ])->assertCreated();

        $clientId = $registered->json('client_id');
        $verifier = \Illuminate\Support\Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $state = \Illuminate\Support\Str::random(36);
        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $callback,
            'response_type' => 'code',
            'scope' => $scope,
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'resource' => url('/mcp'),
        ]);

        // Model a separate browser login, including the session identity, not
        // just an in-memory actingAs user on a potentially cached guard.
        $guard=\Illuminate\Support\Facades\Auth::guard('web');
        $this->withSession([$guard->getName()=>$actor->getAuthIdentifier()]);
        $this->actingAs($actor, 'web')
            ->get('/oauth/authorize?'.$query)
            ->assertOk();
        $authToken = session('authToken');
        $this->assertIsString($authToken);

        $approval = $this->post(route('passport.authorizations.approve'), [
            'client_id' => $clientId,
            'state' => $state,
            'auth_token' => $authToken,
        ])->assertRedirect();
        parse_str(parse_url($approval->headers->get('Location'), PHP_URL_QUERY) ?: '', $params);
        $this->assertSame($state, $params['state'] ?? null);

        $exchange = $this->post('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'code' => $params['code'],
            'redirect_uri' => $callback,
            'code_verifier' => $verifier,
            'resource' => url('/mcp'),
        ])->assertOk();

        $secret = $exchange->json('access_token');
        $this->assertIsString($secret);
        $claims=$this->claims($secret);
        $this->assertSame((string)$actor->id,(string)($claims['sub']??''),'OAUTH_ISSUANCE_SUBJECT_MISMATCH');
        $row=DB::table('oauth_access_tokens')->where('id',$claims['jti'])->first();
        $this->assertNotNull($row,'OAUTH_ISSUANCE_TOKEN_ROW_MISSING');
        $this->assertSame((string)$actor->id,(string)$row->user_id,'OAUTH_ISSUANCE_DATABASE_OWNER_MISMATCH');
        $this->assertSame((string)$clientId,(string)$row->client_id,'OAUTH_ISSUANCE_CLIENT_MISMATCH');
        $scopes=json_decode($row->scopes,true,512,JSON_THROW_ON_ERROR);
        $this->assertContains(explode(' ',$scope)[0],$scopes,'OAUTH_ISSUANCE_SCOPE_MISSING');
        $mayWrite=in_array('mcp.write',explode(' ',$scope),true);
        $this->assertSame($mayWrite,in_array('mcp.write',$scopes,true),'OAUTH_ISSUANCE_WRITE_SCOPE_MISMATCH');
        $this->issuedIdentities[hash('sha256',$secret)]=['id'=>(string)$actor->id,'write'=>$mayWrite];
        \Illuminate\Support\Facades\Auth::forgetGuards();

        return $secret;
    }


    private const READS = ['bambodia_categories','bambodia_content_summary','bambodia_media_search','bambodia_draft_validate','bambodia_draft_preview'];
    private const WRITES = ['bambodia_draft_duplicate','bambodia_content_metadata','bambodia_media_metadata'];

    private function requestRpc(string $bearer, string $method, array $params=[]): \Illuminate\Testing\TestResponse
    {
        $this->flushHeaders();
        // MCP requests must be bearer-only. Never carry a simulated consent
        // browser login into the API request, even for a different actor.
        $this->app['session']->driver()->flush();
        \Illuminate\Support\Facades\Auth::forgetGuards();
        \Illuminate\Support\Facades\Auth::shouldUse('web');
        $response=$this->withToken($bearer)->postJson('/mcp', $this->rpc($method,$params));
        $expected=$this->issuedIdentities[hash('sha256',$bearer)]??null;
        if ($expected!==null && $response->getStatusCode()===200) {
            $request=$this->app['request'];
            $resolved=$request->attributes->get('bambodia_api_owner');
            $grant=$request->attributes->get('bambodia_api_token');
            $this->assertInstanceOf(User::class,$resolved,'MCP_RESOLVED_OWNER_MISSING');
            $this->assertSame($expected['id'],(string)$resolved->id,'MCP_RESOLVED_OWNER_MISMATCH');
            $this->assertInstanceOf(\App\Support\Mcp\McpAccessGrant::class,$grant,'MCP_RESOLVED_GRANT_MISSING');
            $this->assertTrue($grant->allows('mcp.read'),'MCP_RESOLVED_READ_SCOPE_MISSING');
            $this->assertSame($expected['write'],$grant->allows('mcp.write'),'MCP_RESOLVED_WRITE_SCOPE_MISMATCH');
        }
        return $response;
    }
    private function tools(string $bearer): array
    {
        $rows=$this->requestRpc($bearer,'tools/list')->assertOk()->json('result.tools');
        $this->assertIsArray($rows);
        $map=array_column($rows,null,'name');
        $this->assertCount(count($rows),$map);
        ksort($map);
        return $map;
    }
    private function callRpc(string $bearer,string $name,array $args=[]): \Illuminate\Testing\TestResponse
    {
        return $this->requestRpc($bearer,'tools/call',['name'=>$name,'arguments'=>$args])->assertOk();
    }
    private function deny(string $bearer): void
    {
        $r=$this->requestRpc($bearer,'tools/list');
        $this->assertContains($r->getStatusCode(),[401,403]);
    }
    private function draft(User $owner, string $status='draft'): ContentEntry
    {
        return ContentEntry::query()->create(['author_id'=>$owner->id,'type'=>'post','title'=>'Phase 3 disposable post','body'=>str_repeat('Synthetic isolated OAuth test text. ',3),'body_format'=>'plain','status'=>$status,'published_at'=>$status==='published'?now():null]);
    }
    private function media(User $owner,string $status='approved'): \App\Models\MediaAsset
    {
        return \App\Models\MediaAsset::query()->create(['user_id'=>$owner->id,'original_name'=>'qa-cover.png','storage_path'=>'qa-only/'.uniqid().'.png','mime_type'=>'image/png','bytes'=>100,'width'=>20,'height'=>20,'alt_text'=>'QA original alt','rights_basis'=>'owned','rights_holder'=>'Synthetic fixture','review_status'=>$status]);
    }
    private function fixtures(User $owner): array
    {
        $post=$this->draft($owner);
        $media=$this->media($owner);
        return [$post,$media];
    }
    private function writeArgs(ContentEntry $post,\App\Models\MediaAsset $media): array
    {
        return [
            'bambodia_draft_duplicate'=>['entity'=>'post','id'=>$post->id,'title'=>'New isolated copy'],
            'bambodia_content_metadata'=>['entity'=>'post','id'=>$post->id,'fields'=>['seo_title'=>'Isolated SEO title']],
            'bambodia_media_metadata'=>['id'=>$media->id,'confirm_metadata_change'=>true,'fields'=>['alt_text'=>'Isolated updated alt']],
        ];
    }

    private const ALL_READS=['bambodia_overview','bambodia_list','bambodia_get','bambodia_analytics',
        'bambodia_accounts_summary','bambodia_orders_summary','bambodia_review_queue','bambodia_support_summary',
        'bambodia_notifications_summary','bambodia_email_delivery_summary','bambodia_categories','bambodia_content_summary',
        'bambodia_media_search','bambodia_draft_validate','bambodia_draft_preview','bambodia_orders_list','bambodia_order_get',
        'bambodia_transactions_summary','bambodia_receipt_get','bambodia_licenses_list','bambodia_license_get',
        'bambodia_tracking_list','bambodia_tracking_get','bambodia_contracts_list','bambodia_milestones_list'];
    private const ALL_WRITES=['bambodia_draft_media','bambodia_update_own_profile','bambodia_manage_site','bambodia_create_draft',
        'bambodia_update_draft','bambodia_delete_draft','bambodia_draft_duplicate','bambodia_content_metadata','bambodia_media_metadata',
        'bambodia_tracking_task_create','bambodia_tracking_task_update','bambodia_contract_milestone_create','bambodia_tracking_comment_create'];

    private const INVOICE_READS=['bambodia_invoices_list','bambodia_invoice_get','bambodia_invoices_summary','bambodia_invoice_source_preview'];
    private const INVOICE_WRITES=['bambodia_invoice_draft_create','bambodia_invoice_draft_update','bambodia_invoice_draft_discard'];

    private const LIFE_READS=['bambodia_invoice_issue_preview','bambodia_invoice_document_get'];
    private const LIFE_WRITES=['bambodia_invoice_issue','bambodia_invoice_void'];

    private function lifecycleFlags(bool $enabled):void
    {
        foreach(['issuance_enabled','numbering_reconciled','billing_identity_approved','void_enabled','mcp_read_enabled','mcp_write_enabled'] as $flag)
            config(['invoice_lifecycle.'.$flag=>$enabled]);
    }
    public function test_registry_snapshot(): void
    {
        $mode=getenv('QA_PHASE4_MODE');$this->assertContains($mode,['baseline','candidate','rollback']);
        $actor=$this->user();$read=$this->authorizedBearer($actor,'mcp:use');$this->nextMcpRateWindow();
        $write=$this->authorizedBearer($actor,'mcp:use mcp.write');
        $path=storage_path('app/qa-phase4f7a-registry-'.getenv('QA_PHASE4F7A_DB').'.json');
        $snapshots=[];
        foreach([false,true] as $commerce)foreach([false,true] as $invoice)foreach([false,true] as $global)foreach([false,true] as $draft){
            config(['commerce.enabled'=>$commerce,'invoices.enabled'=>$invoice,'mcp.production_writes_enabled'=>$global,'invoices.draft_writes_enabled'=>$draft]);
            $this->lifecycleFlags(false);$this->nextMcpRateWindow();
            $old=$this->tools($read);$this->assertSame($old,$this->tools($write));
            $names=self::ALL_READS;if($global)$names=[...$names,...self::ALL_WRITES];
            if($commerce&&$invoice){$names=[...$names,...self::INVOICE_READS];if($global&&$draft)$names=[...$names,...self::INVOICE_WRITES];}
            sort($names);$this->assertSame($names,array_keys($old));
            $key=implode('',array_map(fn($v)=>(int)$v,[$commerce,$invoice,$global,$draft]));
            $snapshots[$key]=$old;
            if($mode==='candidate'){
                foreach([false,true] as $readFlag)foreach([false,true] as $writeFlag){
                    $this->lifecycleFlags(true);
                    config(['invoice_lifecycle.mcp_read_enabled'=>$readFlag,'invoice_lifecycle.mcp_write_enabled'=>$writeFlag]);
                    $this->nextMcpRateWindow();$map=$this->tools($read);$this->assertSame($map,$this->tools($write));
                    $new=$commerce&&$invoice&&$readFlag?self::LIFE_READS:[];
                    if($new&&$global&&$writeFlag)$new=[...$new,...self::LIFE_WRITES];
                    $expected=[...$names,...$new];sort($expected);$this->assertSame($expected,array_keys($map));
                    foreach($old as $n=>$d)$this->assertSame($d,$map[$n],'Legacy definition changed: '.$n);
                    foreach($new as $n){
                        $d=$map[$n];$isWrite=in_array($n,self::LIFE_WRITES,true);
                        $scopes=$d['securitySchemes'][0]['scopes'];sort($scopes);
                        $this->assertSame($isWrite?['mcp.write','mcp:use']:['mcp:use'],$scopes);
                        $this->assertSame($d['securitySchemes'],$d['_meta']['securitySchemes']);
                        $this->assertSame(!$isWrite,$d['annotations']['readOnlyHint']);
                        $this->assertFalse($d['inputSchema']['additionalProperties']);
                    }
                }
            }
        }
        if($mode==='baseline')$this->assertNotFalse(file_put_contents($path,json_encode($snapshots,JSON_THROW_ON_ERROR)));
        else $this->assertSame(json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR),$snapshots);
        $this->assertCount(45,$snapshots['1111']);$this->assertCount(29,$snapshots['1101']);
        $this->travelBack();
    }

    public function test_real_read_grant_calls_five_reads_and_rejects_every_write(): void
    {
        $actor=$this->user();
        [$post,$media]=$this->fixtures($actor);
        $this->media($this->user());
        $this->media($actor,'pending');
        \App\Models\MarketplaceCategory::query()->create(['type'=>'product','name'=>'QA category','is_active'=>true,'sort_order'=>1,'created_by'=>$actor->id]);
        $bearer=$this->authorizedBearer($actor,'mcp:use');
        $this->callRpc($bearer,'bambodia_categories',['type'=>'product'])->assertJsonPath('result.isError',false);
        $this->callRpc($bearer,'bambodia_content_summary')->assertJsonPath('result.isError',false);
        $this->callRpc($bearer,'bambodia_media_search',['search'=>'qa-cover'])->assertJsonPath('result.structuredContent.total',1)->assertJsonPath('result.structuredContent.data.0.id',$media->id);
        $args=['entity'=>'post','id'=>$post->id];
        $this->callRpc($bearer,'bambodia_draft_validate',$args)->assertJsonPath('result.structuredContent.publication_authorized',false);
        $this->callRpc($bearer,'bambodia_draft_preview',$args)->assertJsonPath('result.structuredContent.body_text',$post->body);
        foreach ($this->writeArgs($post,$media) as $name=>$values) {
            $result=$this->callRpc($bearer,$name,$values)->assertJsonPath('result.isError',true)->json('result');
            $this->assertStringContainsString('insufficient_scope',json_encode($result['_meta']['mcp/www_authenticate']??[],JSON_THROW_ON_ERROR));
        }
        $this->assertDatabaseCount('content_entries',1);
        $this->assertNull($post->fresh()->seo_title);
        $this->assertSame('QA original alt',$media->fresh()->alt_text);
        $this->assertSame(0,\App\Models\AuditEvent::query()->where('event','like','mcp.phase3.%')->count());
    }

    public function test_real_write_grant_owner_and_status_boundaries_and_audit(): void
    {
        $actor=$this->user(); $other=$this->user();
        [$post,$media]=$this->fixtures($actor);
        [$foreign,$foreignMedia]=$this->fixtures($other);
        $published=$this->draft($actor,'published');
        $pending=$this->media($actor,'pending');
        $bearer=$this->authorizedBearer($actor,'mcp:use mcp.write');
        foreach ($this->writeArgs($post,$media) as $name=>$values) $this->callRpc($bearer,$name,$values)->assertJsonPath('result.isError',false);
        $copy=ContentEntry::query()->where('title','New isolated copy')->sole();
        $this->assertSame($actor->id,$copy->author_id);
        $this->assertSame('draft',$copy->status);
        $this->assertNull($copy->published_at);
        $this->assertNull($copy->featured_media_id);
        $this->assertSame('Isolated SEO title',$post->fresh()->seo_title);
        $this->assertSame('Isolated updated alt',$media->fresh()->alt_text);
        $this->assertSame($media->storage_path,$media->fresh()->storage_path);
        $this->assertSame('approved',$media->fresh()->review_status);
        foreach ([$foreign,$published] as $target) {
            foreach (['bambodia_draft_validate','bambodia_draft_preview'] as $name) $this->callRpc($bearer,$name,['entity'=>'post','id'=>$target->id])->assertJsonPath('result.isError',true);
            $this->callRpc($bearer,'bambodia_draft_duplicate',['entity'=>'post','id'=>$target->id,'title'=>'Forbidden copy'])->assertJsonPath('result.isError',true);
            $this->callRpc($bearer,'bambodia_content_metadata',['entity'=>'post','id'=>$target->id,'fields'=>['seo_title'=>'Forbidden']])->assertJsonPath('result.isError',true);
        }
        foreach ([$foreignMedia,$pending] as $target) $this->callRpc($bearer,'bambodia_media_metadata',['id'=>$target->id,'confirm_metadata_change'=>true,'fields'=>['alt_text'=>'Forbidden alt']])->assertJsonPath('result.isError',true);
        $this->callRpc($bearer,'bambodia_draft_preview',['entity'=>'page','id'=>$post->id])->assertJsonPath('result.isError',true);
        $this->callRpc($bearer,'bambodia_content_metadata',['entity'=>'post','id'=>$post->id,'fields'=>['status'=>'published']])->assertJsonPath('result.isError',true);
        $this->callRpc($bearer,'bambodia_media_metadata',['id'=>$media->id,'confirm_metadata_change'=>true,'fields'=>['user_id'=>$other->id]])->assertJsonPath('result.isError',true);
        $this->callRpc($bearer,'bambodia_media_metadata',['id'=>$media->id,'confirm_metadata_change'=>false,'fields'=>['alt_text'=>'Forbidden alt']])->assertJsonPath('result.isError',true);
        $this->callRpc($bearer,'bambodia_media_search',['user_id'=>$other->id])->assertJsonPath('result.isError',true);
        $this->assertSame(3,\App\Models\AuditEvent::query()->where('event','like','mcp.phase3.%')->where('actor_id',$actor->id)->count());
        $this->assertDatabaseCount('content_entries',4);
        $this->assertNull($foreign->fresh()->seo_title);
        $this->assertSame('published',$published->fresh()->status);
        $this->assertSame('QA original alt',$foreignMedia->fresh()->alt_text);
    }

    public function test_write_feature_switch_rejects_all_three_real_write_calls(): void
    {
        $actor=$this->user(); [$post,$media]=$this->fixtures($actor);
        $bearer=$this->authorizedBearer($actor,'mcp:use mcp.write');
        config(['mcp.production_writes_enabled'=>false]);
        $this->assertCount(25,$this->tools($bearer));
        foreach ($this->writeArgs($post,$media) as $name=>$args) $this->callRpc($bearer,$name,$args)->assertJsonPath('result.isError',true);
        $this->assertDatabaseCount('content_entries',1);
        $this->assertSame(0,\App\Models\AuditEvent::query()->where('event','like','mcp.phase3.%')->count());
    }

    private function b64(string $bytes): string { return rtrim(strtr(base64_encode($bytes),'+/','-_'),'='); }
    private function claims(string $bearer): array
    {
        return json_decode(base64_decode(strtr(explode('.',$bearer)[1],'-_','+/')),true,512,JSON_THROW_ON_ERROR);
    }
    private function resigned(string $bearer,array $changes): string
    {
        $header=explode('.',$bearer)[0];
        $headerData=json_decode(base64_decode(strtr($header,'-_','+/')),true,512,JSON_THROW_ON_ERROR);
        $this->assertSame('RS256',$headerData['alg']);
        $unsigned=$header.'.'.$this->b64(json_encode(array_replace($this->claims($bearer),$changes),JSON_THROW_ON_ERROR));
        $private=openssl_pkey_get_private(file_get_contents(storage_path('oauth-private.key')));
        $this->assertNotFalse($private);
        $this->assertTrue(openssl_sign($unsigned,$sig,$private,OPENSSL_ALGO_SHA256));
        return $unsigned.'.'.$this->b64($sig);
    }
    public function test_missing_invalid_expired_wrong_audience_issuer_and_client_bearers(): void
    {
        $actor=$this->user();
        $this->actingAs($actor,'web')->postJson('/mcp',$this->rpc('tools/list'))->assertUnauthorized();
        $this->deny('invalid-qa-bearer');
        $token=$this->authorizedBearer($actor,'mcp:use');
        $this->assertCount(38,$this->tools($token));
        $aud=$this->claims($token)['aud'];
        $this->assertCount(2,$aud);
        $this->deny($this->resigned($token,['exp'=>time()-120]));
        $this->deny($this->resigned($token,['iss'=>'https://invalid.example']));
        $this->deny($this->resigned($token,['aud'=>[$aud[0],'https://invalid.example/mcp']]));
        $this->deny($this->resigned($token,['aud'=>['invalid-client-id',$aud[1]]]));
        $this->deny($this->resigned($token,['aud'=>[$aud[0]]]));
    }
    public function test_real_grant_rejected_after_account_demotion_or_deactivation(): void
    {
        $actor=$this->user();
        $token=$this->authorizedBearer($actor,'mcp:use');
        $this->tools($token);
        $actor->forceFill(['role'=>'staff'])->save(); $this->deny($token);
        $actor->forceFill(['role'=>'customer'])->save(); $this->deny($token);
        $actor->forceFill(['role'=>'super_admin','account_status'=>'deactivated'])->save(); $this->deny($token);
    }
    public function test_real_grant_rejected_after_access_token_revocation(): void
    {
        $actor=$this->user(); $token=$this->authorizedBearer($actor,'mcp:use'); $this->tools($token);
        $id=$this->claims($token)['jti'];
        $this->assertSame(1,\Illuminate\Support\Facades\DB::table('oauth_access_tokens')->where('id',$id)->update(['revoked'=>true]));
        $this->deny($token);
    }
    public function test_real_connection_revocation_rejects_bearer_and_refresh_rows(): void
    {
        $actor=$this->user(); $token=$this->authorizedBearer($actor,'mcp:use'); $this->tools($token);
        $id=$this->claims($token)['jti'];
        $this->flushHeaders(); \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->actingAs($actor,'web')->delete('/developer/oauth-connections/'.$id,['password'=>'TestPassword123!'])->assertRedirect();
        $this->assertDatabaseHas('oauth_access_tokens',['id'=>$id,'revoked'=>true]);
        $this->assertFalse(\Illuminate\Support\Facades\DB::table('oauth_refresh_tokens')->where('access_token_id',$id)->where('revoked',false)->exists());
        $this->deny($token);
    }

    public function test_oauth_resource_indicator_is_required_on_authorization_and_token_requests(): void
    {
        $this->get('/oauth/authorize')->assertStatus(400)
            ->assertJsonPath('error', 'invalid_target');

        $this->get('/oauth/authorize?'.http_build_query([
            'resource' => 'https://other.example/mcp',
        ]))->assertStatus(400)->assertJsonPath('error', 'invalid_target');

        $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_target');

        $this->postJson('/oauth/token', [
            'grant_type' => 'refresh_token',
            'resource' => 'https://other.example/mcp',
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_target');

        $this->postJson('/oauth/token', [
            'grant_type' => 'password',
            'resource' => url('/mcp'),
        ])->assertStatus(400)->assertJsonPath('error', 'unsupported_grant_type');

        $this->assertTrue(\App\Support\Mcp\McpResource::matches(url('/mcp')));
        $this->assertFalse(\App\Support\Mcp\McpResource::matches(url('/')));
        $this->assertFalse(\App\Support\Mcp\McpResource::matches(url('/mcp').'?evil=1'));
    }


    public function test_pkce_s256_does_not_exchange_code_with_wrong_verifier(): void
    {
        $actor = $this->user();
        $redirect = 'https://chatgpt.com/connector/oauth/qa-callback';
        $client = $this->postJson('/oauth/register', [
            'client_name' => 'Bambodia Negative PKCE QA',
            'redirect_uris' => [$redirect],
        ])->assertCreated()->json('client_id');

        $verifier = \Illuminate\Support\Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $state = \Illuminate\Support\Str::random(36);

        $this->actingAs($actor, 'web')
            ->get('/oauth/authorize?'.http_build_query([
                'client_id' => $client,
                'redirect_uri' => $redirect,
                'response_type' => 'code',
                'scope' => 'mcp:use',
                'state' => $state,
                'code_challenge' => $challenge,
                'code_challenge_method' => 'S256',
                'resource' => url('/mcp'),
            ]))->assertOk();
        $authToken = session('authToken');

        $approval = $this->post(route('passport.authorizations.approve'), [
            'client_id' => $client,
            'state' => $state,
            'auth_token' => $authToken,
        ])->assertRedirect();
        parse_str(parse_url($approval->headers->get('Location'), PHP_URL_QUERY) ?: '', $callback);
        $this->assertSame($state, $callback['state'] ?? null);

        $this->post('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $client,
            'code' => $callback['code'],
            'redirect_uri' => $redirect,
            'code_verifier' => \Illuminate\Support\Str::random(64),
            'resource' => url('/mcp'),
        ])->assertStatus(400);

        $this->assertDatabaseCount('oauth_access_tokens', 0);
    }


    public function test_dynamic_client_registration_accepts_chatgpt_only(): void
    {
        $registration = $this->postJson('/oauth/register', [
            'client_name' => 'Bambodia Manager QA',
            'redirect_uris' => ['https://chatgpt.com/connector/oauth/qa-callback'],
        ])->assertCreated()
            ->assertJsonPath('token_endpoint_auth_method', 'none')
            ->assertJsonPath('scope', 'mcp:use');
        $this->assertDatabaseCount('oauth_clients', 1);

        $client = Passport::client()->newQuery()->findOrFail($registration->json('client_id'));
        $this->assertContains('mcp:use', $client->scopes);
        $this->assertContains('mcp.write', $client->scopes);
        // The default advertised scope remains read-only; writes need extra consent.
        $this->assertNotSame('mcp:use mcp.write', $registration->json('scope'));

        $this->postJson('/oauth/register', [
            'client_name' => 'Untrusted Integration',
            'redirect_uris' => ['https://untrusted.example/steal'],
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');
        $this->assertDatabaseCount('oauth_clients', 1);
    }


    public function test_registration_fails_closed_without_exact_callback_approval(): void
    {
        $endpoint = '/oauth/register';
        $valid = ['client_name' => 'Exact URI QA',
            'redirect_uris' => ['https://chatgpt.com/connector/oauth/qa-callback']];
        config()->set('mcp.exact_redirect_uris', []);
        $this->postJson($endpoint, $valid)->assertStatus(400)
            ->assertJsonPath('error', 'invalid_redirect_uri');
        config()->set('mcp.exact_redirect_uris', [
            'https://chatgpt.com/connector/oauth/qa-callback',
        ]);
        foreach ([
            'https://chatgpt.com/connector/oauth/another-callback',
            'https://chatgpt.com/connector/oauth/qa-callback?next=/redirect',
            'https://chatgpt.com/connector_platform_oauth_redirect',
            'https://chatgpt.com.evil.example/connector/oauth/qa-callback',
        ] as $unapproved) {
            $this->postJson($endpoint, [
                'client_name' => 'Rejected Redirect',
                'redirect_uris' => [$unapproved],
            ])->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');
        }
        $this->assertDatabaseCount('oauth_clients', 0);
    }


    public function test_read_only_release_does_not_register_write_scopes(): void
    {
        config()->set('mcp.production_writes_enabled', false);
        $registration = $this->postJson('/oauth/register', [
            'client_name' => 'Read Only QA',
            'redirect_uris' => ['https://chatgpt.com/connector/oauth/qa-callback'],
        ])->assertCreated();
        $client = Passport::client()->newQuery()
            ->findOrFail($registration->json('client_id'));
        $this->assertContains('mcp:use', $client->scopes);
        $this->assertNotContains('mcp.write', $client->scopes);
        $this->assertContains('offline_access', $client->scopes);
    }


    public function test_demotion_between_oauth_consent_page_and_approval_is_denied(): void
    {
        $actor = $this->user();
        $callback = 'https://chatgpt.com/connector/oauth/qa-callback';
        $client = $this->postJson('/oauth/register', [
            'client_name' => 'Consent Role Change QA',
            'redirect_uris' => [$callback],
        ])->assertCreated()->json('client_id');
        $state = \Illuminate\Support\Str::random(32);
        $verifier = \Illuminate\Support\Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $this->actingAs($actor, 'web')
            ->get('/oauth/authorize?'.http_build_query([
                'client_id' => $client,
                'redirect_uri' => $callback,
                'response_type' => 'code',
                'scope' => 'mcp:use',
                'state' => $state,
                'code_challenge' => $challenge,
                'code_challenge_method' => 'S256',
                'resource' => url('/mcp'),
            ]))->assertOk();

        $authToken = session('authToken');
        $actor->forceFill(['role' => 'customer'])->save();

        $approvalRoutes = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => $r->uri() === 'oauth/authorize'
                && in_array('POST', $r->methods(), true))->values();
        $this->assertCount(1, $approvalRoutes, 'Unexpected Passport POST consent route count.');
        $this->assertContains('web', $approvalRoutes->first()->gatherMiddleware(),
            'Passport approval must use the authenticated session web middleware.');
        $this->assertContains(
            \App\Http\Middleware\EnsureMcpOAuthConsentAdmin::class,
            app('router')->getMiddlewareGroups()['web'] ?? [],
            'The web group must check the administrator role after StartSession.'
        );

        $approvalResponse = $this->post(route('passport.authorizations.approve'), [
            'client_id' => $client,
            'state' => $state,
            'auth_token' => $authToken,
        ]);
        $destination = (string) (parse_url((string) $approvalResponse->headers->get('Location'),
            PHP_URL_PATH) ?? '');
        $this->assertSame(403, $approvalResponse->status(),
            'Demoted admin was redirected to path '.$destination.' instead of being forbidden.');
        $this->assertDatabaseCount('oauth_auth_codes', 0);
        $this->assertDatabaseCount('oauth_access_tokens', 0);
    }


    public function test_write_only_grant_without_mcp_read_scope_is_denied(): void
    {
        $token=$this->authorizedBearer($this->user(),'mcp.write');
        $this->deny($token);
    }

    public function test_disabled_mcp_rejects_valid_real_grant(): void
    {
        $token=$this->authorizedBearer($this->user(),'mcp:use');
        config(['mcp.production_enabled'=>false]);
        $this->requestRpc($token,'tools/list')->assertStatus(503);
    }
    private function listing(User $seller): MarketplaceListing
    {
        return MarketplaceListing::query()->create(['user_id'=>$seller->id,'type'=>'product',
            'title'=>'Phase 4 product','description'=>'Disposable commerce fixture','currency'=>'USD','status'=>'draft']);
    }

    private function orderFixture(User $buyer,User $seller,string $status='completed',string $total='12.34',string $currency='USD'): MarketplaceOrder
    {
        return MarketplaceOrder::query()->create(['number'=>(string)Str::uuid(),'request_key'=>(string)Str::uuid(),
            'buyer_id'=>$buyer->id,'seller_id'=>$seller->id,'marketplace_listing_id'=>$this->listing($seller)->id,
            'listing_title'=>'Order fixture','buyer_name'=>'PRIVATE_BUYER','seller_name'=>'PRIVATE_SELLER',
            'status'=>$status,'total'=>$total,'currency'=>$currency,
            'receipt_number'=>(string)Str::uuid(),'completed_at'=>now()]);
    }

    private function paid(MarketplaceOrder $order,bool $live=true,bool $settled=true): void
    {
        $method=CommercePaymentMethod::query()->firstOrFail();
        $order->payments()->create(['number'=>(string)Str::uuid(),'commerce_payment_method_id'=>$method->id,
            'provider'=>'stripe','method_name'=>'Stripe','live_mode'=>$live,'status'=>'paid',
            'settlement_reference'=>$settled?'SECRET-'.Str::uuid():null,'remote_id'=>'REMOTE-'.Str::uuid(),
            'proof_path'=>'private/secret.pdf','qr_payload'=>'PRIVATE_QR']);
    }

    private function licenseFixture(User $customer,User $creator): ProductLicense
    {
        $product=$this->listing($creator);
        $def=LicenseDefinition::query()->create(['code'=>'PH4_'.Str::random(6),'name'=>'Fixture license','version'=>'1.0.0',
            'permissions'=>'Fixture permissions','restrictions'=>'Fixture restrictions','status'=>'active','created_by'=>$creator->id]);
        $release=ProductFileVersion::query()->create(['marketplace_listing_id'=>$product->id,'uploaded_by'=>$creator->id,
            'version'=>'1.0.0','release_notes'=>'Fixture release','original_filename'=>'secret.zip','storage_path'=>'private/'.Str::uuid().'.zip',
            'file_type'=>'zip','byte_size'=>100,'sha256'=>hash('sha256',(string)Str::uuid()),'status'=>'approved','rights_attested_at'=>now()]);
        $entitlement=ProductEntitlement::query()->create(['user_id'=>$customer->id,'product_file_version_id'=>$release->id,
            'granted_by'=>$creator->id,'grant_reason'=>'Fixture grant','status'=>'active','expires_at'=>now()->subDay()]);
        $license=ProductLicense::query()->create(['product_entitlement_id'=>$entitlement->id,'marketplace_listing_id'=>$product->id,
            'product_file_version_id'=>$release->id,'user_id'=>$customer->id,'license_definition_id'=>$def->id,'issued_by'=>$creator->id,
            'tier'=>'regular','source'=>'admin_complimentary','key_hash'=>hash('sha256',(string)Str::uuid()),
            'key_prefix'=>'SECRET-PREFIX','key_ciphertext'=>'SECRET-KEY','status'=>'active','max_domains'=>1,'pending_domain'=>'private.example.test']);
        $license->activations()->create(['domain'=>'private.example.test','status'=>'active','activated_at'=>now()]);
        return $license;
    }

    private function order(User $buyer,User $seller,string $type='project',string $status='completed',bool $live=true,bool $settled=true): MarketplaceOrder
    {
        $listing=MarketplaceListing::query()->create(['user_id'=>$seller->id,'type'=>$type,'title'=>'Project fixture',
            'description'=>'PRIVATE_LISTING_DESCRIPTION','status'=>'published','price'=>'85.00','currency'=>'USD']);
        $method=CommercePaymentMethod::query()->firstOrCreate(['name'=>'Project fixture transfer'],['available'=>true]);
        $order=MarketplaceOrder::query()->create(['number'=>(string)Str::uuid(),'request_key'=>(string)Str::uuid(),
            'buyer_id'=>$buyer->id,'seller_id'=>$seller->id,'marketplace_listing_id'=>$listing->id,'listing_title'=>$listing->title,
            'buyer_name'=>'PRIVATE_BUYER','seller_name'=>'PRIVATE_SELLER','total'=>'85.00','currency'=>'USD',
            'status'=>$status,'completed_at'=>now()]);
        $order->payments()->create(['number'=>(string)Str::uuid(),'commerce_payment_method_id'=>$method->id,
            'method_name'=>$method->name,'provider'=>'bank_transfer','status'=>'paid','live_mode'=>$live,
            'settlement_reference'=>$settled?'SECRET-'.Str::uuid():null]);
        $order->serviceInquiry()->create(['marketplace_listing_id'=>$listing->id,'client_id'=>$buyer->id,
            'creator_id'=>$seller->id,'subject'=>'PRIVATE_SUBJECT','status'=>'open','currency'=>'USD']);
        return $order;
    }

    private function contract(User $client,User $freelancer,string $status='draft'): FreelanceContract
    {
        $job=MarketplaceJob::query()->create(['client_id'=>$client->id,'title'=>'Job fixture','description'=>'PRIVATE_JOB',
            'category'=>'development','budget'=>'100.00','status'=>'published']);
        $proposal=JobProposal::query()->create(['marketplace_job_id'=>$job->id,'freelancer_id'=>$freelancer->id,
            'cover_message'=>'PRIVATE_PROPOSAL','proposed_budget'=>'100.00','status'=>'shortlisted']);
        $contract=FreelanceContract::query()->create(['job_proposal_id'=>$proposal->id,'client_id'=>$client->id,
            'freelancer_id'=>$freelancer->id,'title'=>'Contract fixture','scope'=>'PRIVATE_SCOPE','terms'=>'PRIVATE_TERMS',
            'agreed_budget'=>'100.00','currency'=>'USD','status'=>$status,'terms_sha256'=>str_repeat('a',64)]);
        $contract->milestones()->create(['sequence'=>1,'title'=>'Milestone fixture','description'=>'PRIVATE_MILESTONE_DESCRIPTION',
            'amount'=>'100.00','status'=>$status==='active'?'accepted':'planned','due_on'=>now()->addDay(),
            'accepted_at'=>$status==='active'?now():null]);
        return $contract;
    }


    private function resultData(string $token,string $tool,array $args=[]): array
    {
        $r=$this->callRpc($token,$tool,$args)->assertJsonPath('result.isError',false)->json('result.structuredContent');
        $this->assertIsArray($r);
        return $r;
    }

    private function operation(string $reference,string $version,array $args): array
    {
        return ['reference'=>$reference,'expected_version'=>$version,'request_id'=>(string)Str::uuid(),'confirm'=>true,...$args];
    }

    // Advance only the isolated Laravel test clock; never alter or bypass
    // production rate limits, middleware, cache keys or OAuth verification.
    private function nextMcpRateWindow(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('array', config('cache.default'));
        $this->travelTo(now()->addSeconds(65));
    }

    public function test_actual_mcp_throttle_rejects_burst_and_recovers_next_window(): void
    {
        $token=$this->authorizedBearer($this->user(),'mcp:use');
        $this->nextMcpRateWindow();
        try {
            $accepted=0;
            $blocked=false;
            for ($i=0;$i<60;$i++) {
                $response=$this->requestRpc($token,'tools/list');
                if ($response->getStatusCode()===429) {
                    $blocked=true;
                    break;
                }
                $response->assertOk();
                $accepted++;
            }
            $this->assertGreaterThan(0,$accepted);
            $this->assertTrue($blocked,'Expected real MCP middleware to throttle the burst');
            $this->nextMcpRateWindow();
            $this->assertCount(38,$this->tools($token));
        } finally {
            $this->travelBack();
        }
    }

    public function test_all_fourteen_new_tools_through_real_oauth_and_all_write_scope_gates(): void
    {
        $a=$this->user(); $b=$this->user(); $c=$this->user();
        $order=$this->order($b,$a);
        $order->update(['receipt_number'=>(string)Str::uuid()]);
        $other=$this->order($b,$c); $other->update(['receipt_number'=>(string)Str::uuid()]);
        $test=$this->order($b,$a,'project','completed',false);
        $license=$this->licenseFixture($a,$b); $foreignLicense=$this->licenseFixture($b,$c);
        $draft=$this->contract($a,$b); $incoming=$this->contract($b,$a);
        $draft->update(['agreed_budget'=>'150.00']);
        $read=$this->authorizedBearer($a,'mcp:use');
        $write=$this->authorizedBearer($a,'mcp:use mcp.write');
        $foreign=$this->authorizedBearer($c,'mcp:use mcp.write');
        $buyer=$this->authorizedBearer($b,'mcp:use mcp.write');
        $this->nextMcpRateWindow();
        $this->assertSame(2,$this->resultData($read,'bambodia_orders_list')['total']);
        $this->assertTrue($this->resultData($read,'bambodia_order_get',['reference'=>$order->reference()])['verified_live_payment']);
        $this->assertSame('Paid',$this->resultData($read,'bambodia_receipt_get',['reference'=>$order->reference()])['status']);
        $this->assertCount(1,$this->resultData($read,'bambodia_transactions_summary')['by_currency_and_status']);
        $this->assertSame(1,$this->resultData($read,'bambodia_licenses_list')['total']);
        $licenseData=$this->resultData($read,'bambodia_license_get',['license_id'=>$license->public_id]);
        $this->assertStringNotContainsString('SECRET-KEY',json_encode($licenseData));
        $this->assertStringNotContainsString('private.example.test',json_encode($licenseData));
        $this->assertSame(1,$this->resultData($read,'bambodia_tracking_list')['total']);
        $tracking=$this->resultData($read,'bambodia_tracking_get',['reference'=>$order->reference()]);
        $this->assertSame(1,$this->resultData($read,'bambodia_contracts_list')['total']);
        $milestones=$this->resultData($read,'bambodia_milestones_list',['contract_id'=>$draft->public_id]);
        foreach ([
            ['bambodia_order_get',['reference'=>$other->reference()]],
            ['bambodia_receipt_get',['reference'=>$other->reference()]],
            ['bambodia_tracking_get',['reference'=>$other->reference()]],
            ['bambodia_tracking_get',['reference'=>$test->reference()]],
            ['bambodia_license_get',['license_id'=>$foreignLicense->public_id]],
            ['bambodia_milestones_list',['contract_id'=>$incoming->public_id]],
        ] as [$tool,$args]) $this->callRpc($read,$tool,$args)->assertJsonPath('result.isError',true);

        $create=$this->operation($order->reference(),$tracking['version'],['title'=>'Isolated OAuth task']);
        $milestone=['contract_id'=>$draft->public_id,'expected_version'=>$milestones['version'],'request_id'=>(string)Str::uuid(),
            'confirm'=>true,'title'=>'Isolated milestone','description'=>'A disposable OAuth acceptance milestone with clear deliverables.','amount'=>'50.00'];
        $comment=$this->operation($order->reference(),$tracking['version'],['message'=>'PRIVATE_OAUTH_COMMENT fixture.']);
        $this->nextMcpRateWindow();
        foreach (self::ALL_WRITES as $tool) {
            $args=match($tool) {
                'bambodia_tracking_task_create'=>$create,
                'bambodia_contract_milestone_create'=>$milestone,
                'bambodia_tracking_comment_create'=>$comment,
                'bambodia_tracking_task_update'=>[...$create,'task_id'=>1,'status'=>'completed'],
                default=>[],
            };
            $r=$this->callRpc($read,$tool,$args)->assertJsonPath('result.isError',true)->json('result');
            $this->assertStringContainsString('insufficient_scope',json_encode($r['_meta']['mcp/www_authenticate']??[],JSON_THROW_ON_ERROR),$tool);
        }
        $this->assertDatabaseCount('mcp_project_operations',0);
        $this->nextMcpRateWindow();
        $this->assertSame((string)$a->id,(string)$order->fresh()->seller_id,'FIXTURE_SELLER_MISMATCH');
        $this->assertNotSame((string)$c->id,(string)$order->fresh()->seller_id,'FIXTURE_FOREIGN_ACTOR_IS_SELLER');
        $this->assertSame((string)$b->id,(string)$order->fresh()->buyer_id,'FIXTURE_BUYER_MISMATCH');
        foreach ([
            [$foreign,'bambodia_tracking_task_create',$create],
            [$buyer,'bambodia_tracking_task_create',$create],
            [$buyer,'bambodia_contract_milestone_create',$milestone],
            [$write,'bambodia_tracking_comment_create',[...$comment,'confirm'=>false]],
        ] as [$token,$tool,$args]) {
            $response=$this->callRpc($token,$tool,$args);
            $this->assertDatabaseCount('mcp_project_operations',0);
            $this->assertDatabaseCount('order_tracking_tasks',0);
            $this->assertDatabaseCount('service_inquiry_messages',0);
            $this->assertSame(1,$draft->milestones()->count());
            $this->assertSame(0,DB::table('account_notifications')->whereIn('event',
                ['order.tracking.task_added','order.tracking.task_updated','inquiry.replied'])->count());
            $this->assertSame(0,DB::table('audit_events')->where('event','like','mcp.phase4.%')->count());
            $response->assertJsonPath('result.isError',true);
        }
        $r=$this->resultData($write,'bambodia_tracking_task_create',$create);
        $this->assertFalse($r['replayed']);
        $replay=$this->resultData($write,'bambodia_tracking_task_create',$create);
        $this->assertSame([...$r,'replayed'=>true],$replay);
        $this->callRpc($write,'bambodia_tracking_task_create',[...$create,'title'=>'Changed payload'])->assertJsonPath('result.isError',true);
        $this->callRpc($write,'bambodia_tracking_task_create',[...$create,'request_id'=>(string)Str::uuid()])->assertJsonPath('result.isError',true);
        $this->callRpc($write,'bambodia_tracking_comment_create',$comment)->assertJsonPath('result.isError',true);
        $update=$this->operation($order->reference(),$r['version'],['task_id'=>$r['task_id'],'status'=>'completed']);
        $u=$this->resultData($write,'bambodia_tracking_task_update',$update);
        $this->assertSame('completed',$u['status']);
        $this->assertSame([...$u,'replayed'=>true],$this->resultData($write,'bambodia_tracking_task_update',$update));
        $m=$this->resultData($write,'bambodia_contract_milestone_create',$milestone);
        $this->assertSame(2,$m['sequence']);
        $this->assertSame([...$m,'replayed'=>true],$this->resultData($write,'bambodia_contract_milestone_create',$milestone));
        $comment['expected_version']=$u['version'];
        $sent=$this->resultData($write,'bambodia_tracking_comment_create',$comment);
        $this->assertSame([...$sent,'replayed'=>true],$this->resultData($write,'bambodia_tracking_comment_create',$comment));
        $this->assertStringNotContainsString('PRIVATE_OAUTH_COMMENT',json_encode($sent));
        $this->assertDatabaseCount('mcp_project_operations',4);
        $this->assertDatabaseCount('order_tracking_tasks',1);
        $this->assertSame(2,$draft->milestones()->count());
        $this->assertDatabaseCount('service_inquiry_messages',1);
        $this->assertSame(3,DB::table('account_notifications')->where('user_id',$b->id)->whereIn('event',
            ['order.tracking.task_added','order.tracking.task_updated','inquiry.replied'])->count());
        $this->assertSame(1,DB::table('email_deliveries')->where('user_id',$b->id)->where('event','inquiry.replied')->count());
        foreach ([$r,$u,$m,$sent] as $receipt) {
            $this->assertDatabaseHas('mcp_project_operations',['actor_id'=>$a->id,'request_id'=>$receipt['request_id'],'audit_event_id'=>$receipt['audit_id']]);
            $this->assertDatabaseHas('audit_events',['id'=>$receipt['audit_id'],'actor_id'=>$a->id]);
        }
        $this->nextMcpRateWindow();
        config(['mcp.production_writes_enabled'=>false]);
        $this->assertCount(25,$this->tools($write));
        foreach (self::ALL_WRITES as $tool) $this->callRpc($write,$tool,[])->assertJsonPath('result.isError',true);
        $this->assertDatabaseCount('mcp_project_operations',4);
        $this->travelBack();
    }

    private function invoiceSnapshot(bool $all=true): array
    {
        $tables=['marketplace_orders','commerce_payments','commerce_order_operations','account_notifications',
            'email_deliveries','product_entitlements','service_inquiries'];
        if($all) $tables=[...$tables,'marketplace_invoices','marketplace_invoice_items','mcp_invoice_operations','audit_events'];
        $out=[];
        foreach($tables as $t) $out[$t]=DB::table($t)->orderBy('id')->get()->toJson();
        return $out;
    }
    private function invoiceDenied(string $token,string $name,array $args): array
    {
        $this->nextMcpRateWindow();
        $before=$this->invoiceSnapshot();
        $r=$this->callRpc($token,$name,$args)->assertJsonPath('result.isError',true)->json('result');
        $this->assertSame($before,$this->invoiceSnapshot());
        return $r;
    }
    private function invoiceOrder(User $seller,User $buyer): MarketplaceOrder
    {
        $l=MarketplaceListing::query()->create(['user_id'=>$seller->id,'type'=>'service','title'=>'Synthetic immutable invoice line',
            'description'=>'PRIVATE_INVOICE_DESCRIPTION','status'=>'published','price'=>'25.00','currency'=>'USD']);
        return MarketplaceOrder::query()->create(['number'=>(string)Str::uuid(),'buyer_id'=>$buyer->id,'seller_id'=>$seller->id,
            'marketplace_listing_id'=>$l->id,'request_key'=>(string)Str::uuid(),'listing_title'=>$l->title,
            'buyer_name'=>'PRIVATE_INVOICE_BUYER','seller_name'=>'PRIVATE_INVOICE_SELLER','total'=>'25.00','currency'=>'USD','status'=>'awaiting_payment']);
    }

    public function test_seven_invoice_tools_via_real_oauth_with_scope_privacy_replay_and_flags(): void
    {
        config(['invoices.enabled'=>true,'invoices.draft_writes_enabled'=>true]);
        $a=$this->user();$b=$this->user();$c=$this->user();
        $source=$this->invoiceOrder($a,$b);
        $read=$this->authorizedBearer($a,'mcp:use');
        $this->nextMcpRateWindow();
        $write=$this->authorizedBearer($a,'mcp:use mcp.write');
        $this->nextMcpRateWindow();
        $buyer=$this->authorizedBearer($b,'mcp:use mcp.write');
        $this->nextMcpRateWindow();
        $foreign=$this->authorizedBearer($c,'mcp:use mcp.write');
        $this->nextMcpRateWindow();
        $this->assertCount(45,$this->tools($read));
        $this->assertCount(45,$this->tools($write));
        $before=$this->invoiceSnapshot();
        $p=$this->resultData($read,'bambodia_invoice_source_preview',['order_reference'=>$source->reference()]);
        $this->assertSame('25.00',$p['total']);
        $this->assertSame(0,$this->resultData($read,'bambodia_invoices_list')['total']);
        $this->assertSame(0,$this->resultData($read,'bambodia_invoices_summary')['count']);
        $this->assertSame($before,$this->invoiceSnapshot());
        $args=['order_reference'=>$source->reference(),'expected_version'=>$p['source_version'],
            'request_id'=>(string)Str::uuid(),'confirm'=>true];
        foreach([...self::ALL_WRITES,...self::INVOICE_WRITES] as $name) {
            $error=$this->invoiceDenied($read,$name,$name===self::INVOICE_WRITES[0]?$args:[]);
            $this->assertStringContainsString('insufficient_scope',json_encode($error['_meta']??[]));
        }
        foreach([$buyer,$foreign] as $t) {
            $this->invoiceDenied($t,'bambodia_invoice_source_preview',['order_reference'=>$source->reference()]);
            $this->invoiceDenied($t,self::INVOICE_WRITES[0],$args);
        }
        $this->invoiceDenied($write,self::INVOICE_WRITES[0],[...$args,'confirm'=>'true']);
        $this->invoiceDenied($write,self::INVOICE_WRITES[0],[...$args,'total'=>'0.01']);
        $protected=$this->invoiceSnapshot(false);
        $this->nextMcpRateWindow();
        $r=$this->resultData($write,self::INVOICE_WRITES[0],$args);
        $this->assertSame('draft',$r['status']);$this->assertSame(1,$r['revision']);
        $this->assertSame([...$r,'replayed'=>true],$this->resultData($write,self::INVOICE_WRITES[0],$args));
        $id=$r['invoice_id'];
        $detail=$this->resultData($read,'bambodia_invoice_get',['invoice_id'=>$id]);
        $this->assertSame('25.00',$detail['total']);$this->assertSame('0.00',$detail['outstanding_amount']);
        $this->assertSame($r['version'],$detail['version']);
        $list=$this->resultData($read,'bambodia_invoices_list',['direction'=>'issuer']);
        $sum=$this->resultData($read,'bambodia_invoices_summary',['direction'=>'issuer']);
        $this->assertSame(1,$list['total']);$this->assertSame(1,$sum['count']);
        foreach(['PRIVATE_INVOICE_','@example.test','snapshot_digest','settlement_reference','receipt_number','issuer_id','recipient_id'] as $private)
            $this->assertStringNotContainsString($private,json_encode([$p,$detail,$list,$sum,$r],JSON_THROW_ON_ERROR));
        $u=['invoice_id'=>$id,'expected_version'=>$detail['version'],'request_id'=>(string)Str::uuid(),'confirm'=>true,
            'due_on'=>now(config('invoices.timezone'))->addDay()->toDateString()];
        foreach([$buyer,$foreign] as $t) {
            $this->invoiceDenied($t,'bambodia_invoice_get',['invoice_id'=>$id]);
            $this->invoiceDenied($t,self::INVOICE_WRITES[1],$u);
            $this->nextMcpRateWindow();
            $this->assertSame(0,$this->resultData($t,'bambodia_invoices_list')['total']);
            $this->assertSame(0,$this->resultData($t,'bambodia_invoices_summary')['count']);
        }
        $this->invoiceDenied($write,self::INVOICE_WRITES[0],[...$args,'due_on'=>$u['due_on']]);
        foreach(['invoices.enabled','invoices.draft_writes_enabled','mcp.production_writes_enabled','commerce.enabled'] as $flag) {
            config([$flag=>false]);
            $this->invoiceDenied($write,self::INVOICE_WRITES[1],$u);
            if(in_array($flag,['invoices.enabled','commerce.enabled'],true))
                foreach(self::INVOICE_READS as $name) $this->invoiceDenied($read,$name,[]);
            config([$flag=>true]);
        }
        $this->nextMcpRateWindow();
        $updated=$this->resultData($write,self::INVOICE_WRITES[1],$u);
        $this->assertSame(2,$updated['revision']);
        $this->invoiceDenied($write,self::INVOICE_WRITES[1],[...$u,'request_id'=>(string)Str::uuid(),'due_on'=>null]);
        $this->nextMcpRateWindow();
        $clear=[...$u,'expected_version'=>$updated['version'],'request_id'=>(string)Str::uuid(),'due_on'=>null];
        $cleared=$this->resultData($write,self::INVOICE_WRITES[1],$clear);
        $discard=['invoice_id'=>$id,'expected_version'=>$cleared['version'],'request_id'=>(string)Str::uuid(),'confirm'=>true];
        $this->invoiceDenied($write,self::INVOICE_WRITES[2],[...$discard,'confirm'=>false]);
        $d=$this->resultData($write,self::INVOICE_WRITES[2],$discard);
        $this->assertSame('discarded',$d['status']);$this->assertSame(4,$d['revision']);
        $this->assertSame([...$d,'replayed'=>true],$this->resultData($write,self::INVOICE_WRITES[2],$discard));
        $this->invoiceDenied($write,self::INVOICE_WRITES[0],[...$args,'request_id'=>(string)Str::uuid()]);
        $this->invoiceDenied($buyer,'bambodia_invoice_get',['invoice_id'=>$id]);
        $this->assertDatabaseCount('mcp_invoice_operations',4);
        foreach([$r,$updated,$cleared,$d] as $receipt) {
            $this->assertDatabaseHas('mcp_invoice_operations',['actor_id'=>$a->id,'request_id'=>$receipt['request_id'],'audit_event_id'=>$receipt['audit_id']]);
            $this->assertDatabaseHas('audit_events',['id'=>$receipt['audit_id'],'actor_id'=>$a->id]);
        }
        $this->assertSame($protected,$this->invoiceSnapshot(false));
        $i=\App\Models\MarketplaceInvoice::query()->sole();
        $this->assertNull($i->invoice_number);$this->assertNull($i->issued_at);$this->assertNull($i->due_on);
        $this->assertSame('25.00',$i->total);
        // Real revoked grant is denied even on an exact replay.
        $jti=$this->claims($write)['jti'];
        DB::table('oauth_access_tokens')->where('id',$jti)->update(['revoked'=>true]);
        $this->nextMcpRateWindow();
        $this->assertContains($this->requestRpc($write,'tools/call',['name'=>self::INVOICE_WRITES[2],'arguments'=>$discard])->getStatusCode(),[401,403]);
        $this->assertDatabaseCount('mcp_invoice_operations',4);
        \Illuminate\Support\Facades\Mail::assertNothingSent();
        \Illuminate\Support\Facades\Mail::assertNothingQueued();
        $this->travelBack();
    }

    private function lifecycleRows():array
    {
        $out=$this->invoiceSnapshot();
        foreach(['marketplace_invoice_number_reservations','marketplace_invoice_snapshots','marketplace_invoice_documents',
            'marketplace_invoice_voids','marketplace_invoice_outbox'] as $t)$out[$t]=DB::table($t)->orderBy('id')->get()->toJson();
        return $out;
    }
    private function lifecycleCall(string $token,string $name,array $args):array
    {
        $this->nextMcpRateWindow();
        return $this->resultData($token,'bambodia_invoice_'.$name,$args);
    }
    private function lifecycleDeny(string $token,string $name,array $args):array
    {
        $before=$this->lifecycleRows();
        $this->nextMcpRateWindow();
        $r=$this->callRpc($token,'bambodia_invoice_'.$name,$args)->assertJsonPath('result.isError',true)->json('result');
        $this->assertSame($before,$this->lifecycleRows());return $r;
    }
    public function test_four_lifecycle_tools_through_actual_passport():void
    {
        $this->assertSame('candidate',getenv('QA_PHASE4_MODE'));
        $a=$this->user();$b=$this->user();$c=$this->user();$order=$this->invoiceOrder($a,$b);
        $read=$this->authorizedBearer($a,'mcp:use');$this->nextMcpRateWindow();
        $write=$this->authorizedBearer($a,'mcp:use mcp.write');$this->nextMcpRateWindow();
        $buyer=$this->authorizedBearer($b,'mcp:use mcp.write');$this->nextMcpRateWindow();
        $foreign=$this->authorizedBearer($c,'mcp:use mcp.write');$this->nextMcpRateWindow();
        config(['invoices.enabled'=>true,'invoices.draft_writes_enabled'=>true,'invoice_lifecycle.pdf_enabled'=>true,
            'invoice_lifecycle.pdf_worker_enabled'=>true,'invoice_lifecycle.pdf_multilingual_enabled'=>false]);
        $this->lifecycleFlags(true);
        $this->assertCount(49,$this->tools($read));$this->assertCount(49,$this->tools($write));
        $p=$this->lifecycleCall($read,'source_preview',['order_reference'=>$order->reference()]);
        $draft=$this->lifecycleCall($write,'draft_create',['order_reference'=>$order->reference(),'expected_version'=>$p['source_version'],
            'request_id'=>(string)Str::uuid(),'confirm'=>true]);
        $id=['invoice_id'=>$draft['invoice_id']];$before=$this->lifecycleRows();$protected=$this->invoiceSnapshot(false);
        $p=$this->lifecycleCall($read,'issue_preview',$id);$this->assertSame($before,$this->lifecycleRows());
        $args=[...$id,'expected_version'=>$p['expected_version'],'request_id'=>(string)Str::uuid(),'confirm'=>true];
        foreach([...self::ALL_WRITES,...self::INVOICE_WRITES] as $n){
            $this->nextMcpRateWindow();
            $r=$this->callRpc($read,$n,[])->assertJsonPath('result.isError',true)->json('result');
            $this->assertStringContainsString('insufficient_scope',json_encode($r['_meta']??[]));
        }
        $r=$this->lifecycleDeny($read,'issue',$args);$this->assertStringContainsString('insufficient_scope',json_encode($r['_meta']??[]));
        $this->lifecycleDeny($buyer,'issue',$args);$this->lifecycleDeny($foreign,'issue',$args);
        $this->lifecycleDeny($write,'issue',[...$args,'confirm'=>'true']);
        $this->lifecycleDeny($write,'issue',[...$args,'total'=>'0.01']);
        $this->lifecycleDeny($write,'issue',[...$args,'expected_version'=>str_repeat('0',64)]);
        foreach(['mcp_read_enabled','mcp_write_enabled','issuance_enabled','numbering_reconciled','billing_identity_approved'] as $flag){
            config(['invoice_lifecycle.'.$flag=>false]);$this->lifecycleDeny($write,'issue',$args);config(['invoice_lifecycle.'.$flag=>true]);
        }
        $before=$this->lifecycleRows();
        \App\Models\AuditEvent::creating(function($event){if($event->event==='mcp.invoice.issue')throw new \RuntimeException('Synthetic audit rollback');});
        try{
            $this->nextMcpRateWindow();
            $r=$this->requestRpc($write,'tools/call',['name'=>'bambodia_invoice_issue','arguments'=>$args]);
            $this->assertTrue($r->getStatusCode()===500||$r->json('result.isError')===true);
            $this->assertSame($before,$this->lifecycleRows());
        }finally{\App\Models\AuditEvent::flushEventListeners();}
        $issued=$this->lifecycleCall($write,'issue',$args);$this->assertSame('issued',$issued['status']);
        $this->assertMatchesRegularExpression('/^inv-[1-9][0-9]{9}$/D',$issued['invoice_number']);
        $this->assertSame([...$issued,'replayed'=>true],$this->lifecycleCall($write,'issue',$args));
        $native=app(\App\Support\Invoices\InvoiceLifecycleService::class)->issue($a,$id['invoice_id'],$args['expected_version'],$args['request_id'],true);
        $this->assertTrue($native['replayed']);$this->assertSame($issued['audit_id'],$native['audit_id']);
        $this->lifecycleDeny($write,'issue',[...$args,'request_id'=>(string)Str::uuid()]);
        $this->assertSame('completed',app(\App\Support\Invoices\InvoicePdfService::class)->runOne());
        $before=$this->lifecycleRows();$doc=$this->lifecycleCall($buyer,'document_get',$id);
        $this->assertSame('recipient',$doc['relationship']);$this->assertSame('25.00',$doc['document']['total']);
        $this->assertSame($issued['snapshot_sha256'],$doc['snapshot_sha256']);$this->assertNotNull($doc['pdf']);
        foreach(['storage_key','storage_disk','issuer_id','recipient_id','payload','email','download_url'] as $k)
            $this->assertStringNotContainsString('"'.$k.'"',json_encode($doc,JSON_THROW_ON_ERROR));
        $this->assertSame($before,$this->lifecycleRows());
        $this->lifecycleDeny($foreign,'document_get',$id);$reason='Synthetic void សេវាកម្ម';
        $this->lifecycleDeny($buyer,'document_get',[...$id,'void_reason'=>$reason]);
        $preview=$this->lifecycleCall($read,'document_get',[...$id,'void_reason'=>$reason]);
        $v=[...$id,'reason'=>$reason,'expected_version'=>$preview['void_expected_version'],'request_id'=>(string)Str::uuid(),'confirm'=>true];
        $r=$this->lifecycleDeny($read,'void',$v);$this->assertStringContainsString('insufficient_scope',json_encode($r['_meta']??[]));
        $this->lifecycleDeny($buyer,'void',$v);$this->lifecycleDeny($foreign,'void',$v);
        $this->lifecycleDeny($write,'void',[...$v,'reason'=>'Changed reason']);
        $before=$this->lifecycleRows();
        \App\Models\AuditEvent::creating(function($event){if($event->event==='mcp.invoice.void')throw new \RuntimeException('Synthetic void audit rollback');});
        try{
            $this->nextMcpRateWindow();$r=$this->requestRpc($write,'tools/call',['name'=>'bambodia_invoice_void','arguments'=>$v]);
            $this->assertTrue($r->getStatusCode()===500||$r->json('result.isError')===true);$this->assertSame($before,$this->lifecycleRows());
        }finally{\App\Models\AuditEvent::flushEventListeners();}
        $void=$this->lifecycleCall($write,'void',$v);$this->assertSame('void',$void['status']);
        $this->assertSame($issued['invoice_number'],$void['invoice_number']);
        $this->assertSame([...$void,'replayed'=>true],$this->lifecycleCall($write,'void',$v));
        $final=$this->lifecycleCall($buyer,'document_get',$id);
        $this->assertSame($reason,$final['void']['reason']);$this->assertNull($final['pdf']);
        $original=\App\Models\MarketplaceInvoiceDocument::query()->where('kind','original')->sole();
        $bytes=app(\App\Support\Invoices\InvoicePdfStorage::class)->verified($original,$id['invoice_id']);
        $this->assertSame($doc['pdf']['sha256'],hash('sha256',$bytes));
        foreach(['invoice.issue','invoice.void','mcp.invoice.issue','mcp.invoice.void'] as $event)
            $this->assertSame(1,\App\Models\AuditEvent::query()->where('event',$event)->count());
        $this->assertDatabaseCount('marketplace_invoice_number_reservations',1);
        $this->assertDatabaseCount('marketplace_invoice_snapshots',1);
        $this->assertDatabaseCount('marketplace_invoice_voids',1);
        $this->assertSame($protected,$this->invoiceSnapshot(false));
        DB::table('oauth_access_tokens')->where('id',$this->claims($write)['jti'])->update(['revoked'=>true]);
        $this->nextMcpRateWindow();$this->assertContains($this->requestRpc($write,'tools/call',['name'=>'bambodia_invoice_void','arguments'=>$v])->getStatusCode(),[401,403]);
        \Illuminate\Support\Facades\Mail::assertNothingSent();\Illuminate\Support\Facades\Mail::assertNothingQueued();
        $this->travelBack();
    }
}
