<?php
namespace App\Support\Mcp;

use App\Models\{SocialMediaPage,SocialMediaPost,User};
use App\Support\SocialMedia\{PublicationBatch,PostLinkShortener};
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Validation\ValidationException;

/** Unregistered changes to owned, entirely unclaimed future publication batches. */
final class SocialMediaScheduleChangeTools
{
    public const TOOLS=['bambodia_social_reschedule','bambodia_social_cancel_schedule'];

    private function reject(string $field,string $message): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }

    private function authorize(?User $actor,bool $allowed): void
    {
        if(!$allowed||!$actor||$actor->role!=='super_admin'||!app(PublicationBatch::class)->allowed($actor)
            ||config('mcp_social.change_enabled')!==true||config('mcp_social.preview_enabled')!==true
            ||config('mcp_social.approval_enabled')!==true||config('social_media.enabled')!==true)
            $this->reject('access','MCP schedule changes are unavailable.');
    }

    private function normalize(array $change): array
    {
        if(array_diff(array_keys($change),['operation','post_id','scheduled_at']))$this->reject('change','Unsupported change arguments.');
        $v=Validator::make($change,[
            'operation'=>'required|in:reschedule,cancel_schedule','post_id'=>'required|integer|min:1',
            'scheduled_at'=>['required_if:operation,reschedule','prohibited_if:operation,cancel_schedule','string','regex:/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}$/D'],
        ])->validate();
        if($v['operation']==='cancel_schedule'&&array_key_exists('scheduled_at',$change))
            $this->reject('change','Cancellation cannot include a new publication time.');
        return ['operation'=>$v['operation'],'post_id'=>(int)$v['post_id']]+(isset($v['scheduled_at'])?['scheduled_at'=>$v['scheduled_at']]:[]);
    }

    /** Called inside preview or approval/consumption transaction. Locks match the native change service. */
    public function build(array $change,User $actor,bool $mayRead,bool $lock): array
    {
        $this->authorize($actor,$mayRead);
        $change=$this->normalize($change);
        $cancel=$change['operation']==='cancel_schedule';
        $batch=app(PublicationBatch::class);
        $q=SocialMediaPost::query()->where('created_by',$actor->id);
        if($lock)$q->lockForUpdate();
        $post=$q->find($change['post_id']);
        if(!$post||$post->status!=='scheduled')$this->reject('post_id','Only owned scheduled posts may be changed.');
        $q=$post->publications()->orderBy('id');
        if($lock)$q->lockForUpdate();
        $rows=$q->get();
        if($rows->isEmpty()||$rows->count()>30||!$rows->every(fn($r)=>$r->status==='scheduled'&&$r->mode==='scheduled'
            &&$r->claimed_at===null&&$r->scheduled_at!==null&&$r->scheduled_at->isFuture()
            &&(int)$r->approved_by===(int)$actor->id&&$r->published_at===null&&$r->provider_post_id===null
            &&$r->provider_video_id===null&&$r->processing_state===null))
            $this->reject('post_id','Only entirely unclaimed future batches approved by this actor may be changed.');
        $ids=$rows->pluck('page_id')->map(fn($id)=>(int)$id)->sort()->values()->all();
        $expected=array_map('intval',$post->page_ids??[]);sort($expected,SORT_NUMERIC);
        if($ids!==$expected||count(array_unique($ids))!==count($ids))$this->reject('post_id','Publication destinations changed.');
        $q=SocialMediaPage::query()->visibleTo($actor->id)->whereIn('provider',['facebook','linkedin','linkedin_member'])->whereIn('id',$ids)->orderBy('id');
        if($lock)$q->lockForUpdate();
        $pages=$q->get();
        if($pages->count()!==count($ids))$this->reject('post_id','A publication destination is unavailable or unauthorized.');
        $fingerprint=$batch->fingerprint($post);
        $due=null;
        if(!$cancel){
            if(config('social_media.live_publishing_enabled')!==true)$this->reject('access','Live publishing is disabled.');
            $due=$batch->due('scheduled',$change['scheduled_at']);
            foreach($rows as $row)if(!hash_equals($row->approval_hash,$fingerprint))
                $this->reject('post_id','Original approval or saved content changed.');
            if(!app(PostLinkShortener::class)->readyForPublication($post,$lock))$this->reject('post_id','Saved short links are unavailable.');
            if($post->attachments()->where('mime','video/mp4')->exists()&&config('social_media.video_enabled')!==true)
                $this->reject('post_id','Video publishing is disabled.');
            foreach($pages as $page){
                if(!$page->verified_at||$page->disconnected_at!==null||!$page->access_token||!$batch->allowed(User::find($page->connected_by))
                    ||($page->expires_at!==null&&$page->expires_at->lte($due)))
                    $this->reject('post_id','Destination authorization must be renewed.');
                if($page->provider===SocialMediaPage::MEMBER_PROVIDER&&!$batch->memberAllowed($post,$page,$actor->id,'scheduled'))
                    $this->reject('post_id','LinkedIn profile scheduling is unavailable.');
            }
        }
        // Cancellation remains possible when publishing is disabled or a token has expired.
        // The exact batch, original approval, content and destination identities are still bound.
        $state=$rows->map(fn($r)=>[$r->id,$r->page_id,$r->approved_by,$r->approval_hash,$r->status,$r->mode,
            $r->scheduled_at->toIso8601String(),$r->updated_at?->toIso8601String()])->all();
        $digest=hash('sha256',json_encode(['change-v1',$actor->id,$change,$fingerprint,$state],JSON_THROW_ON_ERROR));
        $destinations=$pages->map(function($page)use($rows){
            $row=$rows->firstWhere('page_id',$page->id);
            return ['id'=>$page->id,'name'=>$page->name,'provider'=>$page->provider,
                'current_scheduled_at'=>$row->scheduled_at->copy()->timezone('Asia/Phnom_Penh')->toIso8601String()];
        })->values()->all();
        return ['operation'=>$change['operation'],'timezone'=>'Asia/Phnom_Penh','preview_digest'=>$digest,
            'approved'=>false,'scheduled'=>false,'requires_dashboard_confirmation'=>true,
            'approval_url'=>route('dashboard.social-media.mcp.index'),'approval_change'=>$change,
            'items'=>[['post_id'=>$post->id,'version'=>$post->version,'scheduled_at_local'=>$change['scheduled_at']??null,
                'scheduled_at_utc'=>$due?->toIso8601String(),'body'=>$post->publishingBody(),'destinations'=>$destinations,
                'attachments'=>$post->attachments()->orderBy('position')->get()->map(fn($m)=>['id'=>$m->id,'mime'=>$m->mime,'bytes'=>$m->bytes])->all()]]];
    }

    public function call(string $name,array $args,User $owner,bool $mayWrite): array
    {
        $this->authorize($owner,$mayWrite);
        if(!in_array($name,self::TOOLS,true))$this->reject('name','Unsupported change tool.');
        $cancel=$name===self::TOOLS[1];
        $allowed=$cancel?['post_id','approval_ref','idempotency_key']:['post_id','scheduled_at','approval_ref','idempotency_key'];
        if(array_diff(array_keys($args),$allowed))$this->reject('arguments','Unsupported arguments.');
        $change=$this->normalize(['operation'=>$cancel?'cancel_schedule':'reschedule']+array_intersect_key($args,array_flip(['post_id','scheduled_at'])));
        $v=Validator::make($args,[
            'approval_ref'=>['required','string','regex:/^[a-f0-9]{64}$/D'],
            'idempotency_key'=>['required','string','regex:/^[A-Za-z0-9_-]{16,128}$/D'],
        ])->validate();
        $referenceHash=hash('sha256',$v['approval_ref']);$keyHash=hash('sha256',$v['idempotency_key']);
        $requestHash=hash('sha256',json_encode([$change,$referenceHash],JSON_THROW_ON_ERROR));
        return DB::transaction(function()use($owner,$mayWrite,$change,$cancel,$referenceHash,$keyHash,$requestHash){
            $actor=User::query()->lockForUpdate()->find($owner->id);
            $this->authorize($actor,$mayWrite);
            $ledger=DB::table('mcp_social_schedule_operations');
            $prior=(clone $ledger)->where('actor_id',$actor->id)->where('key_hash',$keyHash)->first();
            if($prior){
                if(!hash_equals($prior->request_hash,$requestHash))$this->reject('idempotency_key','Key already used for a different request.');
                return json_decode($prior->receipt,true,512,JSON_THROW_ON_ERROR)+['replayed'=>true];
            }
            $approvals=DB::table('mcp_social_schedule_approvals');
            $approval=(clone $approvals)->where('actor_id',$actor->id)->where('reference_hash',$referenceHash)->lockForUpdate()->first();
            if(!$approval||$approval->operation!==$change['operation']||$approval->consumed_at!==null
                ||Carbon::parse($approval->expires_at,config('app.timezone'))->lte(now()))
                $this->reject('approval_ref','Approval unavailable, expired or already used.');
            $preview=$this->build($change,$actor,true,true);
            if(!hash_equals($approval->preview_digest,$preview['preview_digest']))
                $this->reject('approval_ref','The approved publication state changed. Review again.');
            $post=SocialMediaPost::findOrFail($change['post_id']);
            if(!$cancel)app(SocialMediaScheduleTools::class)->verifyMedia($post);
            // Recheck time after potentially long media reads; publication locks are held.
            $final=$this->build($change,$actor,true,true);
            if(!hash_equals($approval->preview_digest,$final['preview_digest']))$this->reject('approval_ref','Publication state changed.');
            if((clone $approvals)->where('id',$approval->id)->whereNull('consumed_at')->where('expires_at','>',now())->update(['consumed_at'=>now()])!==1)
                $this->reject('approval_ref','Approval expired or unavailable.');
            $request=Request::create('/internal/mcp-social-change','POST');$request->setUserResolver(fn()=>$actor);
            app(PublicationBatch::class)->change($request,$post,$cancel,$change['scheduled_at']??null);
            $receipt=['operation'=>$change['operation'],'post_id'=>$post->id,'status'=>$cancel?'cancelled':'scheduled',
                'scheduled_at_local'=>$change['scheduled_at']??null,'timezone'=>'Asia/Phnom_Penh','publication_count'=>$post->publications()->count()];
            $ledger->insert(['actor_id'=>$actor->id,'key_hash'=>$keyHash,'request_hash'=>$requestHash,
                'receipt'=>json_encode($receipt,JSON_THROW_ON_ERROR),'created_at'=>now()]);
            return $receipt+['replayed'=>false];
        },1);
    }
}
