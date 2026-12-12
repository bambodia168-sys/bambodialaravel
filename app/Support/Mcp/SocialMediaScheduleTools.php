<?php
namespace App\Support\Mcp;

use App\Models\{SocialMediaPost,User};
use App\Support\SocialMedia\PublicationBatch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage,Validator};
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Unregistered future-only scheduling adapter. The native worker is unchanged. */
final class SocialMediaScheduleTools
{
    public const TOOLS=['bambodia_social_schedule','bambodia_social_bulk_schedule'];

    private function reject(string $field,string $message): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }

    private function authorize(?User $actor,bool $mayWrite): void
    {
        if(!$actor||$actor->role!=='super_admin'||!$mayWrite||!app(PublicationBatch::class)->allowed($actor)
            ||config('mcp_social.schedule_enabled')!==true||config('mcp_social.preview_enabled')!==true
            ||config('mcp_social.approval_enabled')!==true||config('social_media.enabled')!==true
            ||config('social_media.live_publishing_enabled')!==true||config('social_media.scheduled_publishing_enabled')!==true)
            $this->reject('access','MCP scheduling is unavailable.');
    }

    public function call(string $name,array $args,User $owner,bool $mayWrite): array
    {
        $this->authorize($owner,$mayWrite);
        if(!in_array($name,self::TOOLS,true))$this->reject('name','Unsupported schedule tool.');
        $bulk=$name===self::TOOLS[1];
        $allowed=$bulk?['items','approval_ref','idempotency_key']:['post_id','version','scheduled_at','approval_ref','idempotency_key'];
        if(array_diff(array_keys($args),$allowed))$this->reject('arguments','Unsupported arguments.');
        $items=$bulk?($args['items']??null):[array_intersect_key($args,array_flip(['post_id','version','scheduled_at']))];
        $v=Validator::make(['items'=>$items,'approval_ref'=>$args['approval_ref']??null,'idempotency_key'=>$args['idempotency_key']??null],[
            'items'=>'required|array|list|min:'.($bulk?2:1).'|max:'.($bulk?30:1),
            'items.*'=>'required|array:post_id,version,scheduled_at',
            'items.*.post_id'=>'required|integer|min:1|distinct',
            'items.*.version'=>'required|integer|min:1',
            'items.*.scheduled_at'=>['required','string','regex:/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}$/D'],
            'approval_ref'=>['required','string','regex:/^[a-f0-9]{64}$/D'],
            'idempotency_key'=>['required','string','regex:/^[A-Za-z0-9_-]{16,128}$/D'],
        ])->validate();
        $items=array_map(fn($i)=>['post_id'=>(int)$i['post_id'],'version'=>(int)$i['version'],'scheduled_at'=>$i['scheduled_at']],$v['items']);
        usort($items,fn($a,$b)=>$a['post_id']<=>$b['post_id']);
        $referenceHash=hash('sha256',$v['approval_ref']);$keyHash=hash('sha256',$v['idempotency_key']);
        $operation=$bulk?'bulk_schedule':'schedule';
        $requestHash=hash('sha256',json_encode([$operation,$items,$referenceHash],JSON_THROW_ON_ERROR));
        return DB::transaction(function()use($owner,$mayWrite,$items,$referenceHash,$keyHash,$requestHash,$operation){
            $actor=User::query()->lockForUpdate()->find($owner->id);
            $this->authorize($actor,$mayWrite);
            $ledger=DB::table('mcp_social_schedule_operations');
            $prior=(clone $ledger)->where('actor_id',$actor->id)->where('key_hash',$keyHash)->first();
            if($prior){
                if(!hash_equals($prior->request_hash,$requestHash))$this->reject('idempotency_key','Key already used for a different schedule request.');
                return json_decode($prior->receipt,true,512,JSON_THROW_ON_ERROR)+['replayed'=>true];
            }
            $approvals=DB::table('mcp_social_schedule_approvals');
            $approval=(clone $approvals)->where('actor_id',$actor->id)->where('reference_hash',$referenceHash)->lockForUpdate()->first();
            if(!$approval||$approval->operation!==$operation||$approval->consumed_at!==null
                ||Carbon::parse($approval->expires_at,config('app.timezone'))->lte(now()))
                $this->reject('approval_ref','Approval unavailable, expired or already used.');
            $preview=app(SocialMediaSchedulePreview::class)->build(['items'=>$items],$actor,true,true);
            if(!hash_equals($approval->preview_digest,$preview['preview_digest'])||$preview['operation']!==$operation)
                $this->reject('approval_ref','The approved schedule changed. Review it again.');
            $batch=app(PublicationBatch::class);
            // Every draft is locked by preview. Validate all immutable snapshots before any writes.
            foreach($items as $item)$this->verifyMedia(SocialMediaPost::findOrFail($item['post_id']));
            if(Carbon::parse($approval->expires_at,config('app.timezone'))->lte(now()))
                $this->reject('approval_ref','Approval expired. Review it again.');
            $changed=(clone $approvals)->where('id',$approval->id)->whereNull('consumed_at')
                ->where('expires_at','>',now())->update(['consumed_at'=>now()]);
            if($changed!==1)$this->reject('approval_ref','Approval unavailable.');
            $results=[];
            // A synthetic request carries only the already password-approved actor.
            // Native confirm revalidates publication flags, destinations, fingerprint and time.
            // Its nested transactions share this outer transaction, including audit events.
            $request=Request::create('/internal/mcp-social-schedule','POST');
            $request->setUserResolver(fn()=>$actor);
            foreach($items as $item){
                $post=SocialMediaPost::findOrFail($item['post_id']);
                $batch->confirm($request,$post,[
                    'mode'=>'scheduled','scheduled_at'=>$item['scheduled_at'],'fingerprint'=>$batch->fingerprint($post),
                ]);
                $results[]=['post_id'=>$post->id,'status'=>'scheduled','scheduled_at_local'=>$item['scheduled_at'],
                    'publication_count'=>$post->publications()->count()];
            }
            $receipt=['operation'=>$operation,'timezone'=>'Asia/Phnom_Penh','items'=>$results,'scheduled'=>true];
            $ledger->insert(['actor_id'=>$actor->id,'key_hash'=>$keyHash,'request_hash'=>$requestHash,
                'receipt'=>json_encode($receipt,JSON_THROW_ON_ERROR),'created_at'=>now()]);
            return $receipt+['replayed'=>false];
        },1);
    }

    /** Shared internal integrity check for new scheduling and rescheduling. */
    public function verifyMedia(SocialMediaPost $post): void
    {
        foreach($post->attachments()->orderBy('position')->get() as $media){
            if($media->disk!=='local'||!preg_match('~^social-media/snapshots/[a-f0-9-]{36}$~D',$media->path))
                $this->reject('items','Invalid private media snapshot.');
            $disk=Storage::disk('local');
            if(!$disk->exists($media->path)||$disk->size($media->path)!==(int)$media->bytes)
                $this->reject('items','Private media snapshot is missing or changed.');
            $stream=$disk->readStream($media->path);
            if(!is_resource($stream))$this->reject('items','Private media snapshot is unreadable.');
            try{
                $hash=hash_init('sha256');$bytes=hash_update_stream($hash,$stream);
                if($bytes!==(int)$media->bytes||!hash_equals($media->sha256,hash_final($hash)))
                    $this->reject('items','Private media snapshot failed integrity verification.');
            }finally{fclose($stream);}
        }
    }
}
